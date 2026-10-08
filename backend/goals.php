<?php
declare(strict_types=1);

/**
 * Goals backend (card #194).
 *
 * goals_fetch_all() and goals_saved_this_month() are shared by the Goals page
 * (goals.php) and the API (api/goals.php). Every query is scoped to the
 * logged-in user's numeric id from the session, so one account can never read
 * or change another account's goals. Clients never send a user id.
 *
 * POST creates a goal (name, target amount, optional starting amount and date).
 * DELETE ?id=<id> removes one of the user's goals (its contributions go with it
 * through the ON DELETE CASCADE foreign key). The request body is ignored.
 * A goal's saved amount is the sum of its goal_contributions rows, so
 * "Saved This Month" is just the same rows filtered to the current month.
 */

require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/db.php';

function goals_json(mixed $data, int $status = 200): void
{
    http_response_code($status);
    if ($status !== 204) {
        echo json_encode($data, JSON_UNESCAPED_SLASHES);
    }
}

function goals_error(int $status, string $message): never
{
    goals_json(['error' => $message], $status);
    exit;
}

function goals_positive_int(mixed $value, string $field): int
{
    if (!is_string($value) || !preg_match('/^[1-9][0-9]*$/', $value)) {
        goals_error(400, "$field must be a positive integer.");
    }

    $number = filter_var($value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 2147483647],
    ]);
    if ($number === false) {
        goals_error(400, "$field must be a positive integer.");
    }
    return $number;
}

function goals_input(): array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (!is_string($contentType) || !preg_match('~^application/json(?:\s*;|$)~i', trim($contentType))) {
        goals_error(415, 'Content-Type must be application/json.');
    }

    try {
        $input = json_decode((string) file_get_contents('php://input'), false, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        goals_error(400, 'Request body must be a JSON object.');
    }
    if (!$input instanceof stdClass) {
        goals_error(400, 'Request body must be a JSON object.');
    }

    return get_object_vars($input);
}

/** Only a goal's term is editable for now. */
function goals_fields(array $input): array
{
    if (!$input || array_diff(array_keys($input), ['term'])) {
        goals_error(400, 'Unknown or missing goal fields.');
    }

    $term = $input['term'] ?? null;
    if (!is_string($term) || !in_array($term, ['short', 'long'], true)) {
        goals_error(400, 'term must be short or long.');
    }
    return ['term' => $term];
}

/** Dollar string such as "1200" or "1200.50" to integer cents, or null if invalid. */
function goals_parse_money(mixed $value, bool $allowZero): ?int
{
    if (!is_string($value) || !preg_match('/^[0-9]{1,8}(\.[0-9]{1,2})?$/', $value)) {
        return null;
    }
    $cents = goals_cents($value);
    if ($cents < ($allowZero ? 0 : 1)) {
        return null;
    }
    return $cents;
}

/**
 * Validates a new goal. Returns name, cents, starting cents and the term.
 * The term is long when the target date is more than a year away, else short.
 */
function goals_new_fields(array $input): array
{
    if (array_diff(array_keys($input), ['name', 'targetAmount', 'startingAmount', 'targetDate'])) {
        goals_error(400, 'Unknown goal fields.');
    }

    $name = $input['name'] ?? null;
    if (!is_string($name)) {
        goals_error(400, 'name is required.');
    }
    $name = trim(preg_replace('/\s+/', ' ', $name));
    if (!preg_match('/^[A-Za-z0-9 ]{1,100}$/', $name)) {
        goals_error(400, 'name must be 1 to 100 letters, numbers and spaces.');
    }

    $target = goals_parse_money($input['targetAmount'] ?? null, false);
    if ($target === null) {
        goals_error(400, 'targetAmount must be a dollar amount above 0.');
    }

    $starting = 0;
    if (array_key_exists('startingAmount', $input) && $input['startingAmount'] !== '') {
        $starting = goals_parse_money($input['startingAmount'], true);
        if ($starting === null || $starting > $target) {
            goals_error(400, 'startingAmount must be a dollar amount from 0 up to the goal amount.');
        }
    }

    $term = 'short';
    $date = $input['targetDate'] ?? null;
    if ($date !== null && $date !== '') {
        $parsed = is_string($date) ? DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('America/New_York')) : false;
        $today = new DateTimeImmutable('today', new DateTimeZone('America/New_York'));
        if ($parsed === false || $parsed->format('Y-m-d') !== $date || $parsed <= $today) {
            goals_error(400, 'targetDate must be a future date (YYYY-MM-DD).');
        }
        if ($parsed > $today->modify('+1 year')) {
            $term = 'long';
        }
    }

    return ['name' => $name, 'target' => $target, 'starting' => $starting, 'term' => $term];
}

/** Decimal string such as "1200.00" to integer cents. */
function goals_cents(string $amount): int
{
    return (int) round(((float) $amount) * 100);
}

function goals_money_string(int $cents): string
{
    return number_format($cents / 100, 2, '.', '');
}

function goals_row(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => $row['name'],
        'term' => $row['term'],
        'savedAmount' => goals_money_string(goals_cents((string) $row['saved_amount'])),
        'targetAmount' => goals_money_string(goals_cents((string) $row['target_amount'])),
        'completedOn' => $row['completed_on'] === null ? null : (string) $row['completed_on'],
    ];
}

const GOALS_SELECT = 'SELECT g.id, g.name, g.term, g.target_amount, g.completed_on, '
    . 'COALESCE(SUM(c.amount), 0) AS saved_amount '
    . 'FROM goals g LEFT JOIN goal_contributions c ON c.goal_id = g.id ';
const GOALS_GROUP = ' GROUP BY g.id, g.name, g.term, g.target_amount, g.completed_on';

/** Every goal the user owns, oldest first, in the API's JSON shape. */
function goals_fetch_all(PDO $connection, int $userId): array
{
    $query = $connection->prepare(GOALS_SELECT . 'WHERE g.user_id = :user_id' . GOALS_GROUP . ' ORDER BY g.id ASC');
    $query->execute(['user_id' => $userId]);
    return array_map('goals_row', $query->fetchAll());
}

function goals_find(PDO $connection, int $userId, int $id): ?array
{
    $query = $connection->prepare(
        GOALS_SELECT . 'WHERE g.user_id = :user_id AND g.id = :id' . GOALS_GROUP
    );
    $query->execute(['user_id' => $userId, 'id' => $id]);
    $row = $query->fetch();
    return is_array($row) ? goals_row($row) : null;
}

/** Total contributed across all of the user's goals in the current New York month, in cents. */
function goals_saved_this_month(PDO $connection, int $userId): int
{
    $first = new DateTimeImmutable('first day of this month', new DateTimeZone('America/New_York'));
    $query = $connection->prepare(
        'SELECT COALESCE(SUM(c.amount), 0) FROM goal_contributions c '
        . 'JOIN goals g ON g.id = c.goal_id '
        . 'WHERE g.user_id = :user_id AND c.contributed_on >= :start AND c.contributed_on < :end'
    );
    $query->execute([
        'user_id' => $userId,
        'start' => $first->format('Y-m-d'),
        'end' => $first->modify('+1 month')->format('Y-m-d'),
    ]);
    return goals_cents((string) $query->fetchColumn());
}

function goals_handle_request(string $method): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    $userId = auth_user_id();
    if ($userId === null) {
        goals_error(401, 'Authentication required.');
    }

    if ($method === 'DELETE') {
        $id = goals_positive_int($_GET['id'] ?? null, 'id');
    } elseif ($method === 'PATCH') {
        $id = goals_positive_int($_GET['id'] ?? null, 'id');
        $fields = goals_fields(goals_input());
    } elseif ($method === 'POST') {
        $new = goals_new_fields(goals_input());
    }

    try {
        $connection = db();

        if ($method === 'GET') {
            goals_json(goals_fetch_all($connection, $userId));
            return;
        }

        if ($method === 'POST') {
            $today = (new DateTimeImmutable('today', new DateTimeZone('America/New_York')))->format('Y-m-d');
            $connection->beginTransaction();
            $insert = $connection->prepare(
                'INSERT INTO goals (user_id, name, term, target_amount, completed_on) '
                . 'VALUES (:user_id, :name, :term, :target, :completed_on)'
            );
            $insert->execute([
                'user_id' => $userId,
                'name' => $new['name'],
                'term' => $new['term'],
                'target' => goals_money_string($new['target']),
                'completed_on' => $new['starting'] >= $new['target'] ? $today : null,
            ]);
            $goalId = (int) $connection->lastInsertId();
            if ($new['starting'] > 0) {
                $contribution = $connection->prepare(
                    'INSERT INTO goal_contributions (goal_id, amount, contributed_on) VALUES (:goal_id, :amount, :day)'
                );
                $contribution->execute([
                    'goal_id' => $goalId,
                    'amount' => goals_money_string($new['starting']),
                    'day' => $today,
                ]);
            }
            $connection->commit();

            $goal = goals_find($connection, $userId, $goalId);
            if ($goal === null) {
                goals_error(503, 'Goals are temporarily unavailable.');
            }
            goals_json($goal, 201);
            return;
        }

        if ($method === 'DELETE') {
            // Scoped to the session user, so another user's goal id is just "not found".
            $query = $connection->prepare('DELETE FROM goals WHERE id = :id AND user_id = :user_id');
            $query->execute(['id' => $id, 'user_id' => $userId]);
            if ($query->rowCount() === 0) {
                goals_error(404, 'Goal not found.');
            }
            goals_json(['deleted' => true, 'id' => $id]);
            return;
        }

        if (goals_find($connection, $userId, $id) === null) {
            goals_error(404, 'Goal not found.');
        }
        $query = $connection->prepare('UPDATE goals SET term = :term WHERE id = :id AND user_id = :user_id');
        $query->execute($fields + ['id' => $id, 'user_id' => $userId]);

        $goal = goals_find($connection, $userId, $id);
        if ($goal === null) {
            goals_error(404, 'Goal not found.');
        }
        goals_json($goal);
    } catch (Throwable $error) {
        if (isset($connection) && $connection->inTransaction()) {
            $connection->rollBack();
        }
        error_log('Slushie goals database error: ' . $error->getMessage());
        goals_error(503, 'Goals are temporarily unavailable.');
    }
}
