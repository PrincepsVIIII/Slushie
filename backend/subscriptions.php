<?php
declare(strict_types=1);

require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/currency-schema.php';
require_once __DIR__ . '/money.php';

// Handles subscription backend

function subscriptions_ensure_table(PDO $connection): void
{
    $connection->exec(
        'CREATE TABLE IF NOT EXISTS subscriptions (' .
        'id INT AUTO_INCREMENT PRIMARY KEY, ' .
        'user_id INT NOT NULL, ' .
        'name VARCHAR(255) NOT NULL, ' .
        'amount DECIMAL(10, 2) NOT NULL, ' .
        "currency VARCHAR(8) NOT NULL DEFAULT 'USD', " .
        'billing_period VARCHAR(50) NOT NULL, ' .
        'start_date DATE NULL, ' .
        'created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, ' .
        'KEY idx_subscriptions_user (user_id), ' .
        'CONSTRAINT fk_subscriptions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE' .
        ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    currency_ensure_column($connection, 'subscriptions');

    try {
        $stmt = $connection->query("SHOW COLUMNS FROM subscriptions LIKE 'start_date'");
        if ($stmt && $stmt->rowCount() === 0) {
            $connection->exec('ALTER TABLE subscriptions ADD COLUMN start_date DATE NULL AFTER billing_period');
        }
    } catch (Throwable $e) {
        // Table or column already in correct state
    }
}

function subscriptions_current_date(): DateTimeImmutable
{
    $override = $_SERVER['HTTP_X_CURRENT_DATE'] ?? getenv('SLUSHIE_CURRENT_DATE') ?: ($_GET['current_date'] ?? null);
    if (is_string($override) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $override)) {
        return new DateTimeImmutable($override, new DateTimeZone('America/New_York'));
    }
    return new DateTimeImmutable('2026-09-28', new DateTimeZone('America/New_York'));
}

function subscriptions_calculate_spend(
    string $startDateStr,
    string|float $cost,
    string $billingFrequency,
    ?DateTimeImmutable $currentDate = null
): array {
    $today = $currentDate ?? subscriptions_current_date();
    $start = new DateTimeImmutable($startDateStr, new DateTimeZone('America/New_York'));

    if ($today < $start) {
        return [
            'monthsActive' => 0,
            'totalSpent' => 0.0,
            'totalAmount' => '0.00',
            'billingCycles' => 0,
        ];
    }

    $diff = $start->diff($today);
    $monthsActive = ($diff->y * 12) + $diff->m;
    $days = (int) $diff->days;

    $freq = strtolower(trim($billingFrequency));
    if ($freq === 'monthly') {
        $cycles = max(1, $monthsActive);
    } elseif ($freq === 'yearly' || $freq === 'annually') {
        $cycles = 1 + (int) floor($monthsActive / 12);
    } elseif ($freq === 'weekly') {
        $cycles = 1 + (int) floor($days / 7);
    } elseif ($freq === 'daily') {
        $cycles = 1 + $days;
    } else {
        $cycles = max(1, $monthsActive);
    }

    $cents = (int) str_replace('.', '', money_round((string) $cost, 2)) * $cycles;
    $totalAmount = sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);

    return [
        'monthsActive' => $monthsActive,
        'totalSpent' => (float) $totalAmount,
        'totalAmount' => $totalAmount,
        'billingCycles' => $cycles,
    ];
}

function subscriptions_row(array $row, PDO $connection, ?DateTimeImmutable $currentDate = null): array
{
    $cost = (float) $row['amount'];
    $startDate = (string) ($row['start_date'] ?? $row['created_at'] ?? '2026-09-28');
    if (strlen($startDate) > 10) {
        $startDate = substr($startDate, 0, 10);
    }
    $freq = (string) $row['billing_period'];

    $calc = subscriptions_calculate_spend($startDate, (string) $row['amount'], $freq, $currentDate);

    return [
        'id' => (string) $row['id'],
        'name' => (string) $row['name'],
        'cost' => round($cost, 2),
        'billingFrequency' => $freq,
        'startDate' => $startDate,
        'monthsActive' => (int) $calc['monthsActive'],
        'totalSpent' => (float) round($calc['totalSpent'], 2),
        'amount' => (string) $row['amount'],
        'currency' => $row['currency'],
        'displayCurrency' => $row['displayCurrency'],
        'displayAmount' => $row['displayAmount'],
        'displayTotalSpent' => money_convert($connection, $calc['totalAmount'], $row['currency'], $row['displayCurrency']),
        'amount_formatted' => money_format($row['displayAmount'], $row['displayCurrency']),
        'billing_period' => $freq,
        'start_date' => $startDate,
    ];
}

function subscriptions_find(PDO $connection, int $userId, int $id): ?array
{
    subscriptions_ensure_table($connection);

    $currency = money_user_currency($connection, $userId);
    $display = money_sql_convert('amount', 'currency', $currency);
    $stmt = $connection->prepare(
        "SELECT id, name, amount, currency, '{$currency}' AS displayCurrency, {$display} AS displayAmount, billing_period, start_date, created_at " .
        'FROM subscriptions WHERE id = :id AND user_id = :userId'
    );
    $stmt->execute(['id' => $id, 'userId' => $userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : null;
}

function subscriptions_fetch_all(PDO $connection, int $userId, ?DateTimeImmutable $currentDate = null): array
{
    subscriptions_ensure_table($connection);

    $currency = money_user_currency($connection, $userId);
    $display = money_sql_convert('amount', 'currency', $currency);
    $stmt = $connection->prepare(
        "SELECT id, name, amount, currency, '{$currency}' AS displayCurrency, {$display} AS displayAmount, billing_period, start_date, created_at " .
        'FROM subscriptions WHERE user_id = :userId ORDER BY id ASC'
    );
    $stmt->execute(['userId' => $userId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $results = [];
    foreach ($rows as $row) {
        $results[] = subscriptions_row($row, $connection, $currentDate);
    }
    return $results;
}

function subscriptions_json($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    if ($status !== 204) {
        echo json_encode($data, JSON_UNESCAPED_SLASHES);
    }
}

function subscriptions_input(): array
{
    $raw = file_get_contents('php://input');
    if ($raw !== false && trim($raw) !== '') {
        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            if (is_array($decoded)) {
                return $decoded;
            }
        } catch (Throwable $e) {
            subscriptions_json(['error' => 'Request body must be a valid JSON object.'], 400);
            exit;
        }
    }
    if (!empty($_POST)) {
        return $_POST;
    }
    return [];
}

function subscriptions_handle_request(string $method): void
{
    $requestUri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';
    $urlUsername = null;
    $rawId = null;

    if (preg_match('#api/([^/]+)/subscriptions(?:/([^/]+))?/?$#', $requestUri, $matches)) {
        $urlUsername = $matches[1];
        if (isset($matches[2]) && $matches[2] !== '') {
            $rawId = $matches[2];
        }
    }

    $username = $urlUsername ?? ($_GET['username'] ?? null);
    if ($rawId === null && isset($_GET['id']) && $_GET['id'] !== '') {
        $rawId = (string) $_GET['id'];
    }

    if ($method === 'DELETE') {
        $authUserId = auth_user_id();
        if ($authUserId === null) {
            subscriptions_json(['error' => 'Authentication required.'], 401);
            exit;
        }

        if ($rawId === null) {
            subscriptions_json(['error' => 'Subscription ID is required.'], 400);
            exit;
        }

        if (!ctype_digit((string) $rawId) || (int) $rawId <= 0) {
            subscriptions_json(['error' => 'Invalid subscription id.'], 400);
            exit;
        }

        $id = (int) $rawId;

        try {
            $pdo = db();
            subscriptions_ensure_table($pdo);

            if ($username !== null && $username !== '') {
                $stmt = $pdo->prepare('SELECT id FROM users WHERE LOWER(TRIM(username)) = :username');
                $stmt->execute(['username' => strtolower(trim($username))]);
                $userRow = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$userRow) {
                    subscriptions_json(['error' => 'User not found.'], 404);
                    exit;
                }
                $targetUserId = (int) $userRow['id'];
                if ($targetUserId !== $authUserId) {
                    subscriptions_json(['error' => 'Forbidden.'], 403);
                    exit;
                }
            }

            $existing = subscriptions_find($pdo, $authUserId, $id);
            if ($existing === null) {
                subscriptions_json(['error' => 'Subscription not found.'], 404);
                exit;
            }

            $stmt = $pdo->prepare('DELETE FROM subscriptions WHERE id = :id AND user_id = :user_id');
            $stmt->execute(['id' => $id, 'user_id' => $authUserId]);

            subscriptions_json(['message' => 'Subscription removed successfully.'], 200);
            exit;
        } catch (Throwable $e) {
            error_log('Subscriptions API error: ' . $e->getMessage());
            subscriptions_json(['error' => 'Database error.'], 500);
            exit;
        }
    }

    $id = ($rawId !== null && ctype_digit((string) $rawId)) ? (int) $rawId : null;

    try {
        $pdo = db();
        subscriptions_ensure_table($pdo);

        $sessionUserId = auth_user_id();
        if ($sessionUserId === null) {
            subscriptions_json(['error' => 'Authentication required.'], 401);
            exit;
        }

        if ($username !== null && $username !== '') {
            $stmt = $pdo->prepare('SELECT id FROM users WHERE username = :username');
            $stmt->execute(['username' => $username]);
            $userRow = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$userRow) {
                subscriptions_json(['error' => 'User not found.'], 404);
                exit;
            }
            $userId = (int) $userRow['id'];
            if ($userId !== $sessionUserId) {
                subscriptions_json(['error' => 'Forbidden.'], 403);
                exit;
            }
        } else {
            $userId = $sessionUserId;
        }

        $currency = money_user_currency($pdo, $userId);
        if ($method === 'GET') {
            $subscriptions = subscriptions_fetch_all($pdo, $userId);
            subscriptions_json($subscriptions, 200);
            exit;
        }

        if ($method === 'POST') {
            $input = subscriptions_input();

            if (!array_key_exists('cost', $input) && !array_key_exists('amount', $input)) {
                subscriptions_json(['error' => 'cost is required.'], 400);
                exit;
            }

            $money = money_amount_fields($pdo, ['amount' => $input['cost'] ?? $input['amount']] + $input, $currency);

            if (!array_key_exists('name', $input) || trim((string) $input['name']) === '') {
                subscriptions_json(['error' => 'name is required.'], 400);
                exit;
            }
            $name = trim((string) $input['name']);

            $freq = trim((string) ($input['billingFrequency'] ?? $input['billing_period'] ?? 'monthly'));
            if ($freq === '') {
                $freq = 'monthly';
            }

            $startDate = trim((string) ($input['startDate'] ?? $input['start_date'] ?? ''));
            if ($startDate === '') {
                $startDate = subscriptions_current_date()->format('Y-m-d');
            } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
                subscriptions_json(['error' => 'startDate must be in YYYY-MM-DD format.'], 400);
                exit;
            }

            $stmt = $pdo->prepare(
                'INSERT INTO subscriptions (user_id, name, amount, currency, billing_period, start_date) ' .
                'VALUES (:user_id, :name, :amount, :currency, :billing_period, :start_date)'
            );
            $stmt->execute([
                'user_id' => $userId,
                'name' => $name,
                'amount' => $money['amount'],
                'currency' => $money['currency'],
                'billing_period' => $freq,
                'start_date' => $startDate,
            ]);

            $newId = (int) $pdo->lastInsertId();
            $created = subscriptions_find($pdo, $userId, $newId);
            subscriptions_json(subscriptions_row($created, $pdo), 201);
            exit;
        }

        if ($method === 'PATCH') {
            if ($id === null) {
                subscriptions_json(['error' => 'Subscription ID is required.'], 400);
                exit;
            }

            $existing = subscriptions_find($pdo, $userId, $id);
            if ($existing === null) {
                subscriptions_json(['error' => 'Subscription not found.'], 404);
                exit;
            }

            $input = subscriptions_input();
            $updates = [];
            $params = ['id' => $id, 'user_id' => $userId];

            money_check_input_currency($input, $currency);
            if (array_key_exists('cost', $input) || array_key_exists('amount', $input)) {
                $money = money_amount_fields($pdo, ['amount' => $input['cost'] ?? $input['amount']] + $input,
                    $currency, $existing);
                foreach ($money as $field => $value) {
                    $updates[] = "$field = :$field";
                    $params[$field] = $value;
                }
            }

            if (array_key_exists('name', $input)) {
                $nameVal = trim((string) $input['name']);
                if ($nameVal === '') {
                    subscriptions_json(['error' => 'name cannot be empty.'], 400);
                    exit;
                }
                $updates[] = 'name = :name';
                $params['name'] = $nameVal;
            }

            if (array_key_exists('billingFrequency', $input) || array_key_exists('billing_period', $input)) {
                $freqVal = trim((string) ($input['billingFrequency'] ?? $input['billing_period']));
                if ($freqVal === '') {
                    subscriptions_json(['error' => 'billingFrequency cannot be empty.'], 400);
                    exit;
                }
                $updates[] = 'billing_period = :billing_period';
                $params['billing_period'] = $freqVal;
            }

            if (array_key_exists('startDate', $input) || array_key_exists('start_date', $input)) {
                $dateVal = trim((string) ($input['startDate'] ?? $input['start_date']));
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateVal)) {
                    subscriptions_json(['error' => 'startDate must be in YYYY-MM-DD format.'], 400);
                    exit;
                }
                $updates[] = 'start_date = :start_date';
                $params['start_date'] = $dateVal;
            }

            if (empty($updates) && (array_key_exists('cost', $input) || array_key_exists('amount', $input))) {
                subscriptions_json(subscriptions_row($existing, $pdo));
                exit;
            }
            if (empty($updates)) {
                subscriptions_json(['error' => 'No valid fields provided to update.'], 400);
                exit;
            }

            $sql = 'UPDATE subscriptions SET ' . implode(', ', $updates) . ' WHERE id = :id AND user_id = :user_id';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);

            $updated = subscriptions_find($pdo, $userId, $id);
            subscriptions_json(subscriptions_row($updated, $pdo), 200);
            exit;
        }


        subscriptions_json(['error' => 'Method not allowed.'], 405);
        exit;
    } catch (InvalidArgumentException $e) {
        if ($e->getCode() === 409 && !empty($_POST)
            && !str_contains(strtolower($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
            $_SESSION['subscriptions_error'] = $e->getMessage();
            header('Location: ' . auth_base_path() . '/subscriptions.php', true, 303);
            exit;
        }
        subscriptions_json(['error' => $e->getMessage()], $e->getCode() === 409 ? 409 : 400);
        exit;
    } catch (Throwable $e) {
        error_log('Subscriptions API error: ' . $e->getMessage());
        subscriptions_json(['error' => 'Database error.'], 500);
        exit;
    }
}
