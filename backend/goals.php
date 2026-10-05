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

    if ($method === 'PATCH') {
        $id = goals_positive_int($_GET['id'] ?? null, 'id');
        $fields = goals_fields(goals_input());
    }

    try {
        $connection = db();

        if ($method === 'GET') {
            goals_json(goals_fetch_all($connection, $userId));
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
        error_log('Slushie goals database error: ' . $error->getMessage());
        goals_error(503, 'Goals are temporarily unavailable.');
    }
}
