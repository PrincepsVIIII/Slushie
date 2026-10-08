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
 * A goal's saved amount is the sum of its goal_contributions rows, so
 * "Saved This Month" is just the same rows filtered to the current month.
 */

require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/money.php';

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
    if (!$input || array_diff(array_keys($input), ['term', 'inputCurrency'])) {
        goals_error(400, 'Unknown or missing goal fields.');
    }

    $term = $input['term'] ?? null;
    if (!is_string($term) || !in_array($term, ['short', 'long'], true)) {
        goals_error(400, 'term must be short or long.');
    }
    return ['term' => $term];
}

/** Currency-aware input to integer cents, or null if invalid. */
function goals_parse_money(mixed $value, bool $allowZero, string $currency): ?int
{
    $amount = money_parse_amount($value, $currency, $allowZero);
    if ($amount === null) {
        return null;
    }
    $cents = goals_cents($amount);
    if ($cents < ($allowZero ? 0 : 1)) {
        return null;
    }
    return $cents;
}

/**
 * Validates a new goal. Returns name, cents, starting cents and the term.
 * The term is long when the target date is more than a year away, else short.
 */
function goals_new_fields(array $input, string $currency): array
{
    if (array_diff(array_keys($input), ['name', 'targetAmount', 'startingAmount', 'targetDate', 'inputCurrency'])) {
        goals_error(400, 'Unknown goal fields.');
    }

    money_check_input_currency($input, $currency);
    $name = $input['name'] ?? null;
    if (!is_string($name)) {
        goals_error(400, 'name is required.');
    }
    $name = trim(preg_replace('/\s+/', ' ', $name));
    if (!preg_match('/^[A-Za-z0-9 ]{1,100}$/', $name)) {
        goals_error(400, 'name must be 1 to 100 letters, numbers and spaces.');
    }

    $target = goals_parse_money($input['targetAmount'] ?? null, false, $currency);
    if ($target === null) {
        goals_error(400, 'targetAmount must be above 0, within the amount limit and currency precision.');
    }

    $starting = 0;
    if (array_key_exists('startingAmount', $input) && $input['startingAmount'] !== '') {
        $starting = goals_parse_money($input['startingAmount'], true, $currency);
        if ($starting === null || $starting > $target) {
            goals_error(400, 'startingAmount must respect currency precision and be from 0 up to the goal amount.');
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
    return (int) str_replace('.', '', money_round($amount, 2));
}

function goals_money_string(int $cents): string
{
    return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
}

function goals_row(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => $row['name'],
        'term' => $row['term'],
        'savedAmount' => (string) $row['saved_amount'],
        'targetAmount' => (string) $row['target_amount'],
        'currency' => $row['currency'],
        'displayCurrency' => $row['displayCurrency'],
        'displaySavedAmount' => $row['displaySavedAmount'],
        'displayTargetAmount' => $row['displayTargetAmount'],
        'isCompleted' => (bool) $row['isCompleted'],
        'progressPercent' => (int) $row['progressPercent'],
        'completedOn' => $row['completed_on'] === null ? null : (string) $row['completed_on'],
    ];
}

/** Contributions are summed in each goal's original currency and in display/USD units. */
function goals_select(PDO $connection, int $userId): string
{
    $currency = money_user_currency($connection, $userId);
    $saved = money_sql_sum('c.amount', 'c.currency', 'g.currency', true);
    $displaySaved = money_sql_sum('c.amount', 'c.currency', $currency);
    $displayTarget = money_sql_convert('g.target_amount', 'g.currency', $currency);
    $savedUsd = money_sql_sum('c.amount', 'c.currency', 'USD');
    $targetUsd = money_sql_convert('g.target_amount', 'g.currency', 'USD');
    return "SELECT g.id, g.name, g.term, g.target_amount, g.currency,
        '{$currency}' AS displayCurrency, {$saved} AS saved_amount,
        {$displaySaved} AS displaySavedAmount, {$displayTarget} AS displayTargetAmount,
        ({$savedUsd} >= {$targetUsd}) AS isCompleted,
        LEAST(100, FLOOR({$savedUsd} / NULLIF({$targetUsd}, 0) * 100)) AS progressPercent,
        CASE WHEN {$savedUsd} >= {$targetUsd} THEN COALESCE(g.completed_on, MAX(c.contributed_on))
             ELSE NULL END AS completed_on
        FROM goals g LEFT JOIN goal_contributions c ON c.goal_id = g.id ";
}
const GOALS_GROUP = ' GROUP BY g.id, g.name, g.term, g.target_amount, g.currency, g.completed_on';

/** Every goal the user owns, oldest first, in the API's JSON shape. */
function goals_fetch_all(PDO $connection, int $userId): array
{
    $query = $connection->prepare(goals_select($connection, $userId) . 'WHERE g.user_id = :user_id' . GOALS_GROUP . ' ORDER BY g.id ASC');
    $query->execute(['user_id' => $userId]);
    return array_map('goals_row', $query->fetchAll());
}

function goals_find(PDO $connection, int $userId, int $id): ?array
{
    $query = $connection->prepare(
        goals_select($connection, $userId) . 'WHERE g.user_id = :user_id AND g.id = :id' . GOALS_GROUP
    );
    $query->execute(['user_id' => $userId, 'id' => $id]);
    $row = $query->fetch();
    return is_array($row) ? goals_row($row) : null;
}

/** Total contributed across all of the user's goals in the current New York month, in cents. */
function goals_saved_this_month(PDO $connection, int $userId): int
{
    $first = new DateTimeImmutable('first day of this month', new DateTimeZone('America/New_York'));
    $total = money_sql_sum('c.amount', 'c.currency', 'USD');
    $query = $connection->prepare(
        "SELECT {$total} FROM goal_contributions c "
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
        $fieldsInput = goals_input();
        $fields = goals_fields($fieldsInput);
    }

    try {
        $connection = db();
        $currency = money_user_currency($connection, $userId);
        if ($method === 'PATCH') {
            money_check_input_currency($fieldsInput, $currency);
        }

        if ($method === 'GET') {
            goals_json(goals_fetch_all($connection, $userId));
            return;
        }

        if ($method === 'POST') {
            $new = goals_new_fields(goals_input(), $currency);
            $today = (new DateTimeImmutable('today', new DateTimeZone('America/New_York')))->format('Y-m-d');
            $connection->beginTransaction();
            $insert = $connection->prepare(
                'INSERT INTO goals (user_id, name, term, target_amount, currency, completed_on) '
                . 'VALUES (:user_id, :name, :term, :target, :currency, :completed_on)'
            );
            $insert->execute([
                'user_id' => $userId,
                'currency' => $currency,
                'name' => $new['name'],
                'term' => $new['term'],
                'target' => goals_money_string($new['target']),
                'completed_on' => $new['starting'] >= $new['target'] ? $today : null,
            ]);
            $goalId = (int) $connection->lastInsertId();
            if ($new['starting'] > 0) {
                $contribution = $connection->prepare(
                    'INSERT INTO goal_contributions (goal_id, amount, currency, contributed_on) VALUES (:goal_id, :amount, :currency, :day)'
                );
                $contribution->execute([
                    'goal_id' => $goalId,
                    'currency' => $currency,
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
    } catch (InvalidArgumentException $error) {
        goals_error($error->getCode() === 409 ? 409 : 400, $error->getMessage());
    } catch (Throwable $error) {
        if (isset($connection) && $connection->inTransaction()) {
            $connection->rollBack();
        }
        error_log('Slushie goals database error: ' . $error->getMessage());
        goals_error(503, 'Goals are temporarily unavailable.');
    }
}
