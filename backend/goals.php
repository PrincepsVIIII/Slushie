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
 * PATCH ?id=<id> edits a goal. Every field is optional but at least one is
 * required: name, targetAmount, savedAmount (the total saved so far),
 * targetDate and monthlyContribution (null clears either), and term. Changing
 * savedAmount adds contribution adjustments (they can be negative), so the
 * saved amount stays the sum of the contributions without rewriting history.
 * PATCH also accepts "completed": true (card #312), alone or with other fields,
 * to mark a goal completed at its current total. Anything other than JSON true
 * is a 400. It sets completed_manually = 1 and keeps an existing completed_on
 * (else today in New York). A goal is completed when completed_manually = 1 or
 * its saved amount reaches the target; a manual completion sticks through later
 * edits, while an automatic one still ends if the saved amount drops below the
 * target.
 * DELETE ?id=<id> removes one of the user's goals (its contributions go with it
 * through the ON DELETE CASCADE foreign key). The request body is ignored.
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

/**
 * Validates an edit. Every field is optional but at least one is required.
 * Returns only the fields that were sent. Money is validated in the selected
 * input currency; original pairs are preserved later for unchanged prefills.
 */
function goals_fields(array $input, string $currency): array
{
    $allowed = ['name', 'targetAmount', 'savedAmount', 'targetDate', 'monthlyContribution', 'term', 'inputCurrency', 'isEssential', 'completed'];
    if (!$input || array_diff(array_keys($input), $allowed)) {
        goals_error(400, 'Unknown or missing goal fields.');
    }
    money_check_input_currency($input, $currency);

    $fields = [];

    if (array_key_exists('name', $input)) {
        $name = $input['name'];
        if (!is_string($name)) {
            goals_error(400, 'name must be a string.');
        }
        $name = trim(preg_replace('/\s+/', ' ', $name));
        if (!preg_match('/^[A-Za-z0-9 ]{1,100}$/', $name)) {
            goals_error(400, 'name must be 1 to 100 letters, numbers and spaces.');
        }
        $fields['name'] = $name;
    }

    if (array_key_exists('targetAmount', $input)) {
        $target = money_parse_amount($input['targetAmount'], $currency, true);
        if ($target === null) {
            goals_error(400, 'targetAmount must respect the amount limit and currency precision.');
        }
        $fields['target'] = $target;
    }

    if (array_key_exists('savedAmount', $input)) {
        $saved = money_parse_amount($input['savedAmount'], $currency, true);
        if ($saved === null) {
            goals_error(400, 'savedAmount must be nonnegative and respect currency precision.');
        }
        $fields['saved'] = $saved;
    }

    if (array_key_exists('targetDate', $input)) {
        $date = $input['targetDate'];
        if ($date === null || $date === '') {
            $fields['date'] = null;
        } else {
            $zone = new DateTimeZone('America/New_York');
            $parsed = is_string($date) ? DateTimeImmutable::createFromFormat('!Y-m-d', $date, $zone) : false;
            $today = new DateTimeImmutable('today', $zone);
            if ($parsed === false || $parsed->format('Y-m-d') !== $date || $parsed <= $today) {
                goals_error(400, 'targetDate must be a future date (YYYY-MM-DD).');
            }
            $fields['date'] = $date;
        }
    }

    if (array_key_exists('monthlyContribution', $input)) {
        $monthly = $input['monthlyContribution'];
        if ($monthly === null || $monthly === '') {
            $fields['monthly'] = null;
        } else {
            $amount = money_parse_amount($monthly, $currency, true);
            if ($amount === null) {
                goals_error(400, 'monthlyContribution must respect the amount limit and currency precision.');
            }
            $fields['monthly'] = $amount;
        }
    }

    if (array_key_exists('term', $input)) {
        $term = $input['term'];
        if (!is_string($term) || !in_array($term, ['short', 'long'], true)) {
            goals_error(400, 'term must be short or long.');
        }
        $fields['term'] = $term;
    }

    if (array_key_exists('isEssential', $input)) {
        if (!is_bool($input['isEssential'])) {
            goals_error(400, 'isEssential must be a boolean.');
        }
        $fields['isEssential'] = $input['isEssential'];
    }

    if (array_key_exists('completed', $input)) {
        if ($input['completed'] !== true) {
            goals_error(400, 'completed must be true.');
        }
        $fields['completed'] = true;
    }

    if (!$fields) {
        goals_error(400, 'Unknown or missing goal fields.');
    }
    return $fields;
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
    if (array_diff(array_keys($input), ['name', 'targetAmount', 'startingAmount', 'targetDate', 'inputCurrency', 'isEssential'])) {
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

    $isEssential = false;
    if (array_key_exists('isEssential', $input)) {
        if (!is_bool($input['isEssential'])) {
            goals_error(400, 'isEssential must be a boolean.');
        }
        $isEssential = $input['isEssential'];
    }

    return [
        'name' => $name,
        'target' => $target,
        'starting' => $starting,
        'term' => $term,
        'date' => ($date !== null && $date !== '') ? $date : null,
        'isEssential' => $isEssential,
    ];
}

/** Decimal string such as "1200.00" to integer cents. */
function goals_cents(string $amount): int
{
    return (int) str_replace('.', '', money_round($amount, 2));
}

function goals_money_string(int $cents): string
{
    return ($cents < 0 ? '-' : '') . sprintf('%d.%02d', intdiv(abs($cents), 100), abs($cents) % 100);
}

function goals_row(array $row): array
{
    foreach (['saved_amount', 'displaySavedAmount', 'displayTargetAmount', 'isCompleted', 'progressPercent'] as $field) {
        if ($row[$field] === null) {
            throw new RuntimeException('Could not convert the goal amounts.');
        }
    }
    if ($row['monthly_contribution'] !== null && $row['displayMonthlyContribution'] === null) {
        throw new RuntimeException('Could not convert the monthly contribution.');
    }
    return [
        'id' => (int) $row['id'],
        'name' => $row['name'],
        'term' => $row['term'],
        'savedAmount' => money_round((string) $row['saved_amount'], 2),
        'targetAmount' => (string) $row['target_amount'],
        'currency' => $row['currency'],
        'displayCurrency' => $row['displayCurrency'],
        'displaySavedAmount' => $row['displaySavedAmount'],
        'displayTargetAmount' => $row['displayTargetAmount'],
        'isCompleted' => (bool) $row['isCompleted'],
        'progressPercent' => (int) $row['progressPercent'],
        'completedOn' => $row['completed_on'] === null ? null : (string) $row['completed_on'],
        'targetDate' => $row['target_date'] === null ? null : (string) $row['target_date'],
        'monthlyContribution' => $row['monthly_contribution'],
        'monthlyContributionCurrency' => $row['monthly_currency'],
        'displayMonthlyContribution' => $row['displayMonthlyContribution'],
        'isEssential' => (bool) $row['is_essential'],
    ];
}

// Aggregate original units first so reversing a currency's contributions cancels
// exactly instead of leaving tiny residuals from per-row conversion rounding.
const GOALS_CONTRIBUTIONS = '(SELECT goal_id, currency, SUM(amount) AS amount, MAX(contributed_on) AS contributed_on '
    . 'FROM goal_contributions GROUP BY goal_id, currency)';

/** Contributions are summed in each goal's original currency and in display/USD units. */
function goals_select(PDO $connection, int $userId): string
{
    $currency = money_user_currency($connection, $userId);
    $saved = money_sql_sum('c.amount', 'c.currency', 'g.currency', true);
    $displaySaved = money_sql_sum('c.amount', 'c.currency', $currency);
    $displayTarget = money_sql_convert('g.target_amount', 'g.currency', $currency);
    $displayMonthly = money_sql_convert('g.monthly_contribution', 'g.monthly_currency', $currency);
    $savedUsd = money_sql_sum('c.amount', 'c.currency', 'USD');
    $targetUsd = money_sql_convert('g.target_amount', 'g.currency', 'USD');
    $contributions = GOALS_CONTRIBUTIONS;
    return "SELECT g.id, g.name, g.term, g.target_amount, g.currency,
        g.target_date, g.monthly_contribution, g.monthly_currency, g.is_essential,
        {$displayMonthly} AS displayMonthlyContribution,
        '{$currency}' AS displayCurrency, {$saved} AS saved_amount,
        {$displaySaved} AS displaySavedAmount, {$displayTarget} AS displayTargetAmount,
        (g.completed_manually = 1 OR {$savedUsd} >= {$targetUsd}) AS isCompleted,
        LEAST(100, FLOOR({$savedUsd} / NULLIF({$targetUsd}, 0) * 100)) AS progressPercent,
        CASE WHEN g.completed_manually = 1 THEN g.completed_on
             WHEN {$savedUsd} >= {$targetUsd} THEN COALESCE(g.completed_on, MAX(c.contributed_on))
             ELSE NULL END AS completed_on
        FROM goals g LEFT JOIN {$contributions} c ON c.goal_id = g.id ";
}
const GOALS_GROUP = ' GROUP BY g.id, g.name, g.term, g.target_amount, g.currency, g.completed_on, '
    . 'g.target_date, g.monthly_contribution, g.monthly_currency, g.is_essential, g.completed_manually';

/**
 * Add missing edit fields once per connection. Older monthly values were USD;
 * their currency stays independent when the goal's target currency changes.
 */
function goals_ensure_columns(PDO $connection): void
{
    static $done = null;
    $done ??= new WeakMap();
    if (isset($done[$connection])) {
        return;
    }
    $query = $connection->query(
        "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'goals'"
    );
    $have = array_map('strtolower', $query->fetchAll(PDO::FETCH_COLUMN));
    foreach (['target_date' => 'DATE NULL', 'monthly_contribution' => 'DECIMAL(10, 2) NULL',
        'monthly_currency' => "VARCHAR(8) NOT NULL DEFAULT 'USD'",
        'is_essential' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'completed_manually' => 'TINYINT(1) NOT NULL DEFAULT 0'] as $column => $definition) {
        if (!in_array($column, $have, true)) {
            try {
                $connection->exec("ALTER TABLE goals ADD COLUMN {$column} {$definition}");
            } catch (PDOException $error) {
                if ((int) ($error->errorInfo[1] ?? 0) !== 1060) {
                    throw $error;
                }
            }
        }
    }
    $done[$connection] = true;
}

/** Every goal the user owns, oldest first, in the API's JSON shape. */
function goals_fetch_all(PDO $connection, int $userId): array
{
    goals_ensure_columns($connection);
    $query = $connection->prepare(goals_select($connection, $userId) . 'WHERE g.user_id = :user_id' . GOALS_GROUP . ' ORDER BY g.id ASC');
    $query->execute(['user_id' => $userId]);
    return array_map('goals_row', $query->fetchAll());
}

function goals_find(PDO $connection, int $userId, int $id): ?array
{
    goals_ensure_columns($connection);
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

    if ($method === 'DELETE') {
        $id = goals_positive_int($_GET['id'] ?? null, 'id');
    } elseif ($method === 'PATCH') {
        $id = goals_positive_int($_GET['id'] ?? null, 'id');
        $fieldsInput = goals_input();
    }

    try {
        $connection = db();
        goals_ensure_columns($connection);
        $currency = money_user_currency($connection, $userId);
        if ($method === 'PATCH') {
            $fields = goals_fields($fieldsInput, $currency);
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
                'INSERT INTO goals (user_id, name, term, target_amount, currency, completed_on, target_date, is_essential) '
                . 'VALUES (:user_id, :name, :term, :target, :currency, :completed_on, :target_date, :is_essential)'
            );
            $insert->execute([
                'user_id' => $userId,
                'currency' => $currency,
                'name' => $new['name'],
                'term' => $new['term'],
                'target' => goals_money_string($new['target']),
                'completed_on' => $new['starting'] >= $new['target'] ? $today : null,
                'target_date' => $new['date'],
                'is_essential' => $new['isEssential'] ? 1 : 0,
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

        $connection->beginTransaction();
        $lock = $connection->prepare('SELECT id FROM goals WHERE id = :id AND user_id = :user_id FOR UPDATE');
        $lock->execute(['id' => $id, 'user_id' => $userId]);
        if ($lock->fetchColumn() === false) {
            $connection->rollBack();
            goals_error(404, 'Goal not found.');
        }
        $current = goals_find($connection, $userId, $id);
        if ($current === null) {
            goals_error(404, 'Goal not found.');
        }

        $targetFields = array_key_exists('target', $fields)
            ? money_amount_fields($connection, ['amount' => $fields['target']], $currency,
                ['amount' => $current['targetAmount'], 'currency' => $current['currency']])
            : [];
        $monthlyFields = [];
        if (isset($fields['monthly'])) {
            $existingMonthly = $current['monthlyContribution'] === null ? null
                : ['amount' => $current['monthlyContribution'], 'currency' => $current['monthlyContributionCurrency']];
            $monthlyFields = money_amount_fields($connection, ['amount' => $fields['monthly']], $currency, $existingMonthly);
        }
        $savedChanged = array_key_exists('saved', $fields)
            && $fields['saved'] !== money_parse_amount(money_round($current['displaySavedAmount'],
                money_currency($currency)['precision']), $currency, true);
        if ($targetFields || $savedChanged) {
            $targetUsd = money_convert($connection, $targetFields['amount'] ?? $current['targetAmount'],
                $targetFields['currency'] ?? $current['currency'], 'USD');
            $savedUsd = $savedChanged
                ? money_convert($connection, $fields['saved'], $currency, 'USD')
                : money_convert($connection, $current['displaySavedAmount'], $currency, 'USD');
            $compare = $connection->prepare('SELECT CAST(? AS DECIMAL(38,12)) > CAST(? AS DECIMAL(38,12))');
            $compare->execute([$savedUsd, $targetUsd]);
            if ((bool) $compare->fetchColumn()) {
                $connection->rollBack();
                goals_error(400, 'savedAmount cannot be more than targetAmount.');
            }
        }

        $today = (new DateTimeImmutable('today', new DateTimeZone('America/New_York')))->format('Y-m-d');
        $set = [];
        $params = ['id' => $id, 'user_id' => $userId];
        if (array_key_exists('name', $fields)) {
            $set[] = 'name = :name';
            $params['name'] = $fields['name'];
        }
        if (array_key_exists('term', $fields)) {
            $set[] = 'term = :term';
            $params['term'] = $fields['term'];
        }
        if ($targetFields) {
            $set[] = 'target_amount = :target, currency = :currency';
            $params['target'] = $targetFields['amount'];
            $params['currency'] = $targetFields['currency'];
        }
        if (array_key_exists('date', $fields)) {
            $set[] = 'target_date = :target_date';
            $params['target_date'] = $fields['date'];
        }
        if (array_key_exists('monthly', $fields) && $fields['monthly'] === null) {
            $set[] = 'monthly_contribution = :monthly';
            $params['monthly'] = null;
        } elseif ($monthlyFields) {
            $set[] = 'monthly_contribution = :monthly, monthly_currency = :monthly_currency';
            $params['monthly'] = $monthlyFields['amount'];
            $params['monthly_currency'] = $monthlyFields['currency'];
        }
        if (array_key_exists('isEssential', $fields)) {
            $set[] = 'is_essential = :is_essential';
            $params['is_essential'] = $fields['isEssential'] ? 1 : 0;
        }
        if (array_key_exists('completed', $fields)) {
            // Completes the goal at its current total. A goal that is already
            // completed keeps the date it shows now; otherwise it is today.
            $set[] = 'completed_manually = 1, completed_on = COALESCE(completed_on, :completed_on)';
            $params['completed_on'] = $current['completedOn'] ?? $today;
        }

        if ($set) {
            $update = $connection->prepare('UPDATE goals SET ' . implode(', ', $set) . ' WHERE id = :id AND user_id = :user_id');
            $update->execute($params);
        }
        if ($savedChanged) {
            // Offset each currency in its original units, then apply the entered
            // total. A rounded cross-currency delta could otherwise leave the
            // total just below its target even when the user entered that target.
            $totals = $connection->prepare('SELECT currency, SUM(amount) AS amount FROM goal_contributions WHERE goal_id = ? GROUP BY currency');
            $totals->execute([$id]);
            $adjustments = [$currency => goals_cents($fields['saved'])];
            foreach ($totals->fetchAll() as $total) {
                $code = $total['currency'];
                money_currency($code);
                $adjustments[$code] = ($adjustments[$code] ?? 0) - goals_cents((string) $total['amount']);
            }
            $contribution = $connection->prepare(
                'INSERT INTO goal_contributions (goal_id, amount, currency, contributed_on) VALUES (:goal_id, :amount, :currency, :day)'
            );
            foreach ($adjustments as $code => $cents) {
                if ($cents === 0) {
                    continue;
                }
                if (abs($cents) > 9999999999) {
                    throw new InvalidArgumentException('The saved amount adjustment exceeds the amount limit.', 400);
                }
                $contribution->execute([
                    'goal_id' => $id,
                    'amount' => goals_money_string($cents),
                    'currency' => $code,
                    'day' => $today,
                ]);
            }
        }
        if ($targetFields || $savedChanged) {
            $savedUsd = money_sql_sum('c.amount', 'c.currency', 'USD');
            $targetUsd = money_sql_convert('g.target_amount', 'g.currency', 'USD');
            $contributions = GOALS_CONTRIBUTIONS;
            // A manual completion keeps its date whatever the saved amount does.
            $completion = $connection->prepare("UPDATE goals g SET completed_on = CASE
                WHEN g.completed_manually = 1 THEN g.completed_on
                WHEN (SELECT {$savedUsd} FROM {$contributions} c WHERE c.goal_id = g.id) >= {$targetUsd}
                THEN COALESCE(g.completed_on, :today) ELSE NULL END WHERE g.id = :id AND g.user_id = :user_id");
            $completion->execute(['today' => $today, 'id' => $id, 'user_id' => $userId]);
        }

        $goal = goals_find($connection, $userId, $id);
        $connection->commit();
        if ($goal === null) {
            goals_error(404, 'Goal not found.');
        }
        goals_json($goal);
    } catch (InvalidArgumentException $error) {
        if (isset($connection) && $connection->inTransaction()) {
            $connection->rollBack();
        }
        goals_error($error->getCode() === 409 ? 409 : 400, $error->getMessage());
    } catch (Throwable $error) {
        if (isset($connection) && $connection->inTransaction()) {
            $connection->rollBack();
        }
        error_log('Slushie goals database error: ' . $error->getMessage());
        goals_error(503, 'Goals are temporarily unavailable.');
    }
}
