<?php
declare(strict_types=1);

require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/money.php';

function bills_json(mixed $data, int $status = 200): void
{
    http_response_code($status);
    if ($status !== 204) {
        echo json_encode($data, JSON_UNESCAPED_SLASHES);
    }
}

function bills_error(int $status, string $message): never
{
    bills_json(['error' => $message], $status);
    exit;
}

function bills_positive_int(mixed $value, string $field): int
{
    if (!is_string($value) || !preg_match('/^[1-9][0-9]*$/', $value)) {
        bills_error(400, "$field must be a positive integer.");
    }

    $number = filter_var($value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 2147483647],
    ]);
    if ($number === false) {
        bills_error(400, "$field must be a positive integer.");
    }
    return $number;
}

function bills_validate_reminder_days(mixed $value): int
{
    if (is_int($value)) {
        if ($value < 0) {
            bills_error(400, 'reminderDays must be a non-negative integer.');
        }
        return $value;
    }
    if (is_string($value) && preg_match('/^(0|[1-9][0-9]*)$/', $value)) {
        return (int) $value;
    }
    bills_error(400, 'reminderDays must be a non-negative integer.');
}

function bills_ensure_table(PDO $connection): void
{
    try {
        $stmt = $connection->query("SHOW COLUMNS FROM bills LIKE 'reminder_days'");
        if ($stmt && $stmt->rowCount() === 0) {
            $connection->exec('ALTER TABLE bills ADD COLUMN reminder_days INT NOT NULL DEFAULT 0');
        }
    } catch (Throwable $e) {
        // Table or column already in correct state
    }
}

function bills_input(): array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (!is_string($contentType) || !preg_match('~^application/json(?:\s*;|$)~i', trim($contentType))) {
        bills_error(415, 'Content-Type must be application/json.');
    }

    try {
        $input = json_decode((string) file_get_contents('php://input'), false, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        bills_error(400, 'Request body must be a JSON object.');
    }
    if (!$input instanceof stdClass) {
        bills_error(400, 'Request body must be a JSON object.');
    }

    return get_object_vars($input);
}

function bills_fields(array $input, bool $creating, PDO $connection, string $currency, ?array $existing = null): array
{
    $allowed = ['name', 'amount', 'dueDate', 'recurrence', 'customIntervalDays', 'inputCurrency', 'reminderDays'];
    if (!$input || array_diff(array_keys($input), $allowed)) {
        bills_error(400, 'Unknown or missing bill fields.');
    }
    if ($creating && (!array_key_exists('name', $input)
        || !array_key_exists('amount', $input)
        || !array_key_exists('dueDate', $input))) {
        bills_error(400, 'name, amount, and dueDate are required.');
    }

    $fields = money_amount_fields($connection, $input, $currency, $existing);
    if (array_key_exists('name', $input)) {
        $name = $input['name'];
        if (!is_string($name) || trim($name) === '' || mb_strlen(trim($name), 'UTF-8') > 255) {
            bills_error(400, 'name must be 1 to 255 characters.');
        }
        $fields['name'] = trim($name);
    }

    if (array_key_exists('dueDate', $input)) {
        $date = $input['dueDate'];
        if (!is_string($date) || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $date, $parts)
            || (int) $parts[1] < 1000
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            bills_error(400, 'dueDate must be a real date in YYYY-MM-DD format.');
        }
        $fields['due_date'] = $date;
    }

    if (array_key_exists('recurrence', $input)) {
        $recurrence = $input['recurrence'];
        if ($recurrence === 'biweely') {
            $recurrence = 'biweekly';
        }
        if (!is_string($recurrence)
            || !in_array($recurrence, ['none', 'biweekly', 'monthly', 'annual', 'custom'], true)) {
            bills_error(400, 'recurrence must be none, biweekly, monthly, annual, or custom.');
        }
        $fields['recurrence'] = $recurrence;
    }

    if (array_key_exists('customIntervalDays', $input)) {
        $interval = $input['customIntervalDays'];
        if (!is_int($interval) && !is_string($interval)) {
            bills_error(400, 'customIntervalDays must be an integer from 1 to 3650.');
        }
        if (!preg_match('/^[1-9][0-9]*$/', (string) $interval)
            || ($interval = filter_var($interval, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => 3650],
            ])) === false) {
            bills_error(400, 'customIntervalDays must be an integer from 1 to 3650.');
        }
        $fields['custom_interval_days'] = $interval;
    }

    if (array_key_exists('reminderDays', $input)) {
        $fields['reminder_days'] = bills_validate_reminder_days($input['reminderDays']);
    } elseif ($creating) {
        $fields['reminder_days'] = 0;
    }

    return $fields;
}

function bills_schedule_fields(array $fields, ?array $existing = null): array
{
    $recurrence = $fields['recurrence'] ?? $existing['recurrence'] ?? 'none';
    $hasInterval = array_key_exists('custom_interval_days', $fields);
    $interval = $hasInterval ? $fields['custom_interval_days'] : ($existing['custom_interval_days'] ?? null);
    if ($recurrence === 'custom') {
        if ($interval === null) {
            bills_error(400, 'custom recurrence requires customIntervalDays.');
        }
    } elseif ($hasInterval) {
        bills_error(400, 'customIntervalDays is only valid for custom recurrence.');
    } else {
        $fields['custom_interval_days'] = null;
    }
    if ($existing === null) {
        $fields['recurrence'] = $recurrence;
    }
    return $fields;
}

function bills_row(array $row, ?string $nextDueDate = null): array
{
    return [
        'id' => (int) $row['id'],
        'name' => $row['name'],
        'amount' => $row['amount'],
        'currency' => $row['currency'],
        'displayCurrency' => $row['displayCurrency'],
        'displayAmount' => $row['displayAmount'],
        'dueDate' => $nextDueDate ?? $row['due_date'],
        'startDate' => $row['due_date'],
        'recurrence' => $row['recurrence'],
        'customIntervalDays' => $row['custom_interval_days'] === null
            ? null : (int) $row['custom_interval_days'],
        'reminderDays' => (int) ($row['reminder_days'] ?? 0),
    ];
}

function bills_find(PDO $connection, int $userId, int $id): ?array
{
    $currency = money_user_currency($connection, $userId);
    $display = money_sql_convert('amount', 'currency', $currency);
    $query = $connection->prepare(
        "SELECT id, name, amount, currency, '{$currency}' AS displayCurrency, {$display} AS displayAmount, due_date, recurrence, custom_interval_days, reminder_days "
        . 'FROM bills WHERE id = :id AND user_id = :user_id'
    );
    $query->execute(['id' => $id, 'user_id' => $userId]);
    $row = $query->fetch();
    return is_array($row) ? $row : null;
}

function bills_date(string $date): DateTimeImmutable
{
    return DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));
}

function bills_reference_date(): DateTimeImmutable
{
    $override = $_SERVER['HTTP_X_CURRENT_DATE'] ?? getenv('SLUSHIE_CURRENT_DATE') ?: ($_GET['current_date'] ?? null);
    if (is_string($override) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $override)) {
        return bills_date($override);
    }
    return bills_date('2026-10-22');
}

function bills_monthly_date(DateTimeImmutable $start, int $months): DateTimeImmutable
{
    $month = $start->modify('first day of this month')->modify('+' . $months . ' months');
    $day = min((int) $start->format('j'), (int) $month->format('t'));
    return $month->setDate((int) $month->format('Y'), (int) $month->format('n'), $day);
}

function bills_annual_date(DateTimeImmutable $start, int $years): DateTimeImmutable
{
    $year = (int) $start->format('Y') + $years;
    $month = (int) $start->format('n');
    $first = bills_date(sprintf('%04d-%02d-01', $year, $month));
    $day = min((int) $start->format('j'), (int) $first->format('t'));
    return $first->setDate($year, $month, $day);
}

function bills_next_due(array $row, DateTimeImmutable $today): ?string
{
    $start = bills_date($row['due_date']);
    if ($start >= $today) {
        return $row['due_date'];
    }

    $recurrence = $row['recurrence'];
    if ($recurrence === 'none') {
        return null;
    }
    if ($recurrence === 'biweekly' || $recurrence === 'custom') {
        $interval = $recurrence === 'biweekly' ? 14 : (int) $row['custom_interval_days'];
        if ($interval < 1) {
            throw new RuntimeException('Stored custom bill interval is invalid.');
        }
        $daysPast = $start->diff($today)->days;
        $cycles = intdiv($daysPast + $interval - 1, $interval);
        return $start->modify('+' . ($cycles * $interval) . ' days')->format('Y-m-d');
    }
    if ($recurrence === 'monthly') {
        $months = ((int) $today->format('Y') - (int) $start->format('Y')) * 12
            + (int) $today->format('n') - (int) $start->format('n');
        $next = bills_monthly_date($start, $months);
        return ($next < $today ? bills_monthly_date($start, $months + 1) : $next)->format('Y-m-d');
    }
    if ($recurrence !== 'annual') {
        throw new RuntimeException('Stored bill recurrence is invalid.');
    }
    $years = (int) $today->format('Y') - (int) $start->format('Y');
    $next = bills_annual_date($start, $years);
    return ($next < $today ? bills_annual_date($start, $years + 1) : $next)->format('Y-m-d');
}

function bills_is_loan(PDO $connection, int $userId, array $row): bool
{
    if (stripos((string)($row['name'] ?? ''), 'loan') !== false) {
        return true;
    }
    try {
        $stmt = $connection->prepare("SELECT 1 FROM accounts WHERE user_id = ? AND LOWER(TRIM(name)) = LOWER(TRIM(?)) AND type = 'loan' LIMIT 1");
        $stmt->execute([$userId, (string)($row['name'] ?? '')]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function bills_handle_request(string $method): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';
    $urlUser = null;
    if (preg_match('#api/([^/]+)/bills(?:/([^/]+))?/?$#', $path, $m)) {
        $urlUser = $m[1];
        if (isset($m[2]) && $m[2] === 'upcoming') {
            $_GET['view'] = 'upcoming';
        } elseif (isset($m[2]) && $m[2] === 'reminders') {
            $_GET['view'] = 'reminders';
        } elseif (isset($m[2]) && $m[2] !== '') {
            $_GET['id'] = $m[2];
        }
    } elseif (isset($_GET['username']) && $_GET['username'] !== '') {
        $urlUser = (string) $_GET['username'];
    }

    $userId = auth_user_id();
    if ($userId === null) {
        bills_error(401, 'Authentication required.');
    }

    if ($urlUser !== null) {
        $stmt = db()->prepare('SELECT id FROM users WHERE LOWER(TRIM(username)) = ?');
        $stmt->execute([strtolower(trim(rawurldecode($urlUser)))]);
        $targetId = $stmt->fetchColumn();
        if ($targetId === false) {
            bills_error(404, 'User not found.');
        }
        if ((int) $targetId !== $userId) {
            bills_error(403, 'Forbidden.');
        }
    }

    if ($method === 'GET') {
        $view = $_GET['view'] ?? null;
        if ($view !== null && !in_array($view, ['upcoming', 'reminders'], true)) {
            bills_error(400, 'view must be upcoming or reminders.');
        }
        if ($view === null && array_key_exists('limit', $_GET)) {
            bills_error(400, 'limit is only available for the upcoming or reminders view.');
        }
        $limit = array_key_exists('limit', $_GET)
            ? bills_positive_int($_GET['limit'], 'limit')
            : null;
    } else {
        $id = in_array($method, ['PATCH', 'DELETE'], true)
            ? bills_positive_int($_GET['id'] ?? null, 'id')
            : null;
        $input = in_array($method, ['POST', 'PATCH'], true) ? bills_input() : [];
    }

    try {
        $connection = db();
        bills_ensure_table($connection);
        $currency = money_user_currency($connection, $userId);
        if ($method === 'GET') {
            $display = money_sql_convert('amount', 'currency', $currency);
            $query = $connection->prepare(
                "SELECT id, name, amount, currency, '{$currency}' AS displayCurrency, {$display} AS displayAmount, due_date, recurrence, custom_interval_days, reminder_days "
                . 'FROM bills WHERE user_id = :user_id ORDER BY due_date ASC, id ASC'
            );
            $query->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $query->execute();
            $rows = $query->fetchAll();

            // Include loan accounts that have a due date if not already present in bills
            try {
                $loanStmt = $connection->prepare(
                    "SELECT id, name, balance AS amount, '{$currency}' AS currency, '{$currency}' AS displayCurrency, " .
                    "balance AS displayAmount, due_date, 'none' AS recurrence, NULL AS custom_interval_days, 0 AS reminder_days " .
                    "FROM accounts WHERE user_id = :user_id AND type = 'loan' AND due_date IS NOT NULL"
                );
                $loanStmt->execute(['user_id' => $userId]);
                $loanAccounts = $loanStmt->fetchAll();
                $existingNames = array_map(fn($r) => strtolower(trim((string)$r['name'])), $rows);
                foreach ($loanAccounts as $la) {
                    if (!in_array(strtolower(trim((string)$la['name'])), $existingNames, true)) {
                        $rows[] = $la;
                    }
                }
            } catch (Throwable $e) {}

            if ($view === 'reminders') {
                $refDate = bills_reference_date();
                $refDateStr = $refDate->format('Y-m-d');
                $reminders = [];
                foreach ($rows as $row) {
                    $reminderDays = (int) ($row['reminder_days'] ?? 0);
                    if ($reminderDays <= 0) {
                        continue;
                    }
                    $isLoan = bills_is_loan($connection, $userId, $row);
                    $nextDueDate = $isLoan ? $row['due_date'] : bills_next_due($row, $refDate);
                    if ($nextDueDate === null) {
                        continue;
                    }
                    $maxDueDate = $refDate->modify('+' . $reminderDays . ' days')->format('Y-m-d');
                    if ($nextDueDate >= $refDateStr && $nextDueDate <= $maxDueDate) {
                        $reminders[] = bills_row($row, $nextDueDate);
                    }
                }
                usort($reminders, static fn (array $left, array $right): int =>
                    strcmp($left['dueDate'], $right['dueDate']) ?: ($left['id'] ?? 0) <=> ($right['id'] ?? 0));
                bills_json($limit === null ? $reminders : array_slice($reminders, 0, $limit));
                return;
            }

            if ($view === 'upcoming') {
                $today = bills_date((new DateTimeImmutable('today', new DateTimeZone('America/New_York')))
                    ->format('Y-m-d'));
                $bills = [];
                foreach ($rows as $row) {
                    $isLoan = bills_is_loan($connection, $userId, $row);
                    if ($isLoan) {
                        $nextDueDate = $row['due_date'];
                    } else {
                        $nextDueDate = bills_next_due($row, $today);
                    }
                    if ($nextDueDate !== null) {
                        $bills[] = bills_row($row, $nextDueDate);
                    }
                }
                usort($bills, static fn (array $left, array $right): int =>
                    strcmp($left['dueDate'], $right['dueDate']) ?: ($left['id'] ?? 0) <=> ($right['id'] ?? 0));
                bills_json($limit === null ? $bills : array_slice($bills, 0, $limit));
            } else {
                bills_json(array_map('bills_row', $rows));
            }
            return;
        }

        if ($method === 'POST') {
            $fields = bills_schedule_fields(bills_fields($input, true, $connection, $currency));
            $query = $connection->prepare(
                'INSERT INTO bills (user_id, name, amount, currency, due_date, recurrence, custom_interval_days, reminder_days) '
                . 'VALUES (:user_id, :name, :amount, :currency, :due_date, :recurrence, :custom_interval_days, :reminder_days)'
            );
            $query->execute(['user_id' => $userId] + $fields);
            $query->execute(['user_id' => $userId] + $fields);
            $bill = bills_find($connection, $userId, (int) $connection->lastInsertId());
            if ($bill === null) {
                throw new RuntimeException('Created bill could not be read.');
            }
            bills_json(bills_row($bill), 201);
            return;
        }

        if ($method === 'PATCH') {
            $existing = bills_find($connection, $userId, $id);
            if ($existing === null) {
                bills_error(404, 'Bill not found.');
            }
            $fields = bills_schedule_fields(bills_fields($input, false, $connection, $currency, $existing), $existing);
            $assignments = [];
            foreach (array_keys($fields) as $field) {
                $assignments[] = "$field = :$field";
            }
            $query = $connection->prepare(
                'UPDATE bills SET ' . implode(', ', $assignments) . ' WHERE id = :id AND user_id = :user_id'
            );
            $query->execute($fields + ['id' => $id, 'user_id' => $userId]);
            $bill = bills_find($connection, $userId, $id);
            if ($bill === null) {
                bills_error(404, 'Bill not found.');
            }
            bills_json(bills_row($bill));
            return;
        }

        $query = $connection->prepare('DELETE FROM bills WHERE id = :id AND user_id = :user_id');
        $query->execute(['id' => $id, 'user_id' => $userId]);
        if ($query->rowCount() === 0) {
            bills_error(404, 'Bill not found.');
        }
        bills_json(null, 204);
    } catch (InvalidArgumentException $error) {
        bills_error($error->getCode() === 409 ? 409 : 400, $error->getMessage());
    } catch (Throwable $error) {
        error_log('Slushie bills database error: ' . $error->getMessage());
        bills_error(503, 'Bills are temporarily unavailable.');
    }
    
}
