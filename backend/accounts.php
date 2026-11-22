<?php
declare(strict_types=1);

require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/db.php';

/**
 * Slushie - Accounts and Net Worth (card #217).
 * 
 *   GET    /api/{username}/networth        totals, asset and liability allocation
 *   GET    /api/{username}/accounts        list of the user's accounts
 *   POST   /api/{username}/accounts        create {name, type, balance} -> 201 {id, ...}
 *                                          (creditCard also needs creditLimit > 0)
 *   PATCH  /api/{username}/accounts/{id}   update {balance}, {name} and/or {creditLimit}
 *   DELETE /api/{username}/accounts/{id}   remove an account
 *
 * Account types: bank, investment, asset, creditLine (assets) and
 * creditCard, loan, informalLoan (liabilities). Balances are stored as
 * DECIMAL(14,2) and all sums are done in integer cents.
 */

const ACCOUNT_TYPES = [
    // type => [allocation key, kind]
    'bank'          => ['bankAccounts',  'asset'],
    'investment'    => ['investments',   'asset'],
    'asset'         => ['assets',        'asset'],
    'creditLine'    => ['creditLine',    'asset'],
    'creditCard'    => ['creditCards',   'liability'],
    'loan'          => ['loans',         'liability'],
    'informalLoan'  => ['informalLoans', 'liability'],
    'informal_loan' => ['informalLoans', 'liability'],
];

function accounts_json($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    exit;
}

function accounts_ensure_table(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS accounts (' .
        'id INT AUTO_INCREMENT PRIMARY KEY, ' .
        'user_id INT NOT NULL, ' .
        'name VARCHAR(255) NOT NULL, ' .
        'type VARCHAR(32) NOT NULL, ' .
        'balance DECIMAL(14, 2) NOT NULL DEFAULT 0, ' .
        'interest_rate DECIMAL(6, 2) NULL, ' .
        'due_date DATE NULL, ' .
        'credit_limit DECIMAL(14, 2) NULL, ' .
        'created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, ' .
        'KEY idx_accounts_user (user_id), ' .
        'CONSTRAINT fk_accounts_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE' .
        ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );

    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM accounts LIKE 'interest_rate'");
        if ($stmt && $stmt->rowCount() === 0) {
            $pdo->exec('ALTER TABLE accounts ADD COLUMN interest_rate DECIMAL(6, 2) NULL AFTER balance');
        }
    } catch (Throwable $e) {}

    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM accounts LIKE 'due_date'");
        if ($stmt && $stmt->rowCount() === 0) {
            $pdo->exec('ALTER TABLE accounts ADD COLUMN due_date DATE NULL AFTER interest_rate');
        }
    } catch (Throwable $e) {}

    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM accounts LIKE 'credit_limit'");
        if ($stmt && $stmt->rowCount() === 0) {
            $pdo->exec('ALTER TABLE accounts ADD COLUMN credit_limit DECIMAL(14, 2) NULL AFTER due_date');
        }
    } catch (Throwable $e) {}
}

/** "1234.5" or 1234.5 -> 123450 cents, or null when not a valid non-negative amount. */
function accounts_to_cents($value): ?int
{
    if (is_int($value)) {
        $text = (string) $value;
    } elseif (is_float($value)) {
        $text = number_format($value, 2, '.', '');
    } elseif (is_string($value)) {
        $text = trim($value);
    } else {
        return null;
    }
    if (!preg_match('/^(\d{1,12})(?:\.(\d{1,2}))?$/', $text, $m)) {
        return null;
    }
    return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
}

/** A credit limit in cents, or null unless it is a valid amount greater than 0. */
function accounts_credit_limit_to_cents($value): ?int
{
    $cents = accounts_to_cents($value);
    return ($cents === null || $cents <= 0) ? null : $cents;
}

function accounts_cents_to_amount(int $cents): float
{
    return $cents / 100;
}

function accounts_row_to_cents(string $decimal): int
{
    return (int) round(((float) $decimal) * 100);
}

function accounts_format(array $row): array
{
    $formatted = [
        'id'      => (int) $row['id'],
        'name'    => (string) $row['name'],
        'type'    => (string) $row['type'],
        'balance' => accounts_cents_to_amount(accounts_row_to_cents((string) $row['balance'])),
    ];
    if (isset($row['interest_rate']) && $row['interest_rate'] !== null) {
        $formatted['interestRate'] = (float) $row['interest_rate'];
    }
    if (isset($row['due_date']) && $row['due_date'] !== null) {
        $formatted['dueDate'] = (string) $row['due_date'];
    }
    if (isset($row['credit_limit']) && $row['credit_limit'] !== null) {
        $formatted['creditLimit'] = accounts_cents_to_amount(accounts_row_to_cents((string) $row['credit_limit']));
    }
    return $formatted;
}

function accounts_list(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare('SELECT id, name, type, balance, interest_rate, due_date, credit_limit FROM accounts WHERE user_id = ? ORDER BY id');
    $stmt->execute([$userId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function accounts_networth(array $rows): array
{
    $assetAlloc = ['bankAccounts' => 0, 'investments' => 0, 'assets' => 0, 'creditLine' => 0];
    $liabAlloc  = ['creditCards' => 0, 'loans' => 0, 'informalLoans' => 0];
    foreach ($rows as $row) {
        $info = ACCOUNT_TYPES[$row['type']] ?? null;
        if ($info === null) {
            continue;
        }
        $cents = accounts_row_to_cents((string) $row['balance']);
        if ($info[1] === 'asset') {
            $assetAlloc[$info[0]] += $cents;
        } else {
            $liabAlloc[$info[0]] += $cents;
        }
    }
    $totalAssets = array_sum($assetAlloc);
    $totalLiab   = array_sum($liabAlloc);
    $toAmounts = static fn(array $a): array => array_map('accounts_cents_to_amount', $a);

    return [
        'totalAssets'         => accounts_cents_to_amount($totalAssets),
        'totalLiabilities'    => accounts_cents_to_amount($totalLiab),
        'netWorth'            => accounts_cents_to_amount($totalAssets - $totalLiab),
        'assetAllocation'     => $toAmounts($assetAlloc),
        'liabilityAllocation' => $toAmounts($liabAlloc),
    ];
}

function accounts_read_body(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw === false ? '' : $raw, true);
    return is_array($data) ? $data : [];
}

function accounts_handle_request(string $method): void
{
    // Clean URLs (/api/{user}/networth) when the server rewrites them, otherwise the
    // query-string form (api/networth.php?username=..., api/accounts.php?username=...&id=...).
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';
    if (preg_match('#api/([^/]+)/(networth|accounts)(?:/([^/]+))?/?$#', $path, $m)) {
        $urlUser  = $m[1];
        $resource = $m[2];
        $rawId    = $m[3] ?? null;
    } else {
        $urlUser  = isset($_GET['username']) ? (string) $_GET['username'] : '';
        $resource = str_ends_with((string) ($_SERVER['SCRIPT_NAME'] ?? ''), 'networth.php') ? 'networth' : 'accounts';
        $rawId    = isset($_GET['id']) && $_GET['id'] !== '' ? (string) $_GET['id'] : null;
        if ($urlUser === '') {
            $authId = auth_user_id();
            if ($authId !== null) {
                $userStmt = db()->prepare('SELECT username FROM users WHERE id = ?');
                $userStmt->execute([$authId]);
                $uName = $userStmt->fetchColumn();
                if ($uName !== false) {
                    $urlUser = (string) $uName;
                }
            }
        }
        if ($urlUser === '') {
            accounts_json(['error' => 'Not found.'], 404);
        }
    }

    $authId = auth_user_id();
    if ($authId === null) {
        accounts_json(['error' => 'Authentication required.'], 401);
    }

    try {
        $pdo = db();
        accounts_ensure_table($pdo);

        $stmt = $pdo->prepare('SELECT id FROM users WHERE LOWER(TRIM(username)) = ?');
        $stmt->execute([strtolower(trim(rawurldecode($urlUser)))]);
        $targetId = $stmt->fetchColumn();
        if ($targetId === false) {
            accounts_json(['error' => 'User not found.'], 404);
        }
        if ((int) $targetId !== $authId) {
            accounts_json(['error' => 'Forbidden.'], 403);
        }

        if ($resource === 'networth') {
            if ($method !== 'GET') {
                header('Allow: GET');
                accounts_json(['error' => 'Method not allowed.'], 405);
            }
            accounts_json(accounts_networth(accounts_list($pdo, $authId)));
        }

        // ---- /accounts ----
        if ($rawId !== null && (!ctype_digit($rawId) || (int) $rawId <= 0)) {
            accounts_json(['error' => 'Invalid account id.'], 400);
        }
        $id = $rawId === null ? null : (int) $rawId;

        if ($method === 'GET' && $id === null) {
            accounts_json(['accounts' => array_map('accounts_format', accounts_list($pdo, $authId))]);
        }

        if ($method === 'POST' && $id === null) {
            $body = accounts_read_body();
            $name = isset($body['name']) && is_string($body['name']) ? trim($body['name']) : '';
            $type = $body['type'] ?? null;
            $cents = accounts_to_cents($body['balance'] ?? null);
            if ($name === '' || strlen($name) > 255) {
                accounts_json(['error' => 'Name is required (255 characters max).'], 400);
            }
            if (!is_string($type) || !isset(ACCOUNT_TYPES[$type])) {
                accounts_json(['error' => 'Invalid account type.'], 400);
            }
            if ($cents === null) {
                accounts_json(['error' => 'Balance must be a non-negative amount.'], 400);
            }

            $interestRate = null;
            $dueDate = null;
            $creditLimit = null;

            if ($type === 'creditCard') {
                $limitCents = accounts_credit_limit_to_cents($body['creditLimit'] ?? null);
                if ($limitCents === null) {
                    accounts_json(['error' => 'Please enter a credit limit greater than 0.'], 400);
                }
                $creditLimit = number_format($limitCents / 100, 2, '.', '');
            }

            if ($type === 'loan') {
                if (!array_key_exists('interestRate', $body) || $body['interestRate'] === null || $body['interestRate'] === '') {
                    accounts_json(['error' => 'Interest rate is required.'], 400);
                }
                $cleanRate = is_string($body['interestRate']) ? trim(rtrim(trim($body['interestRate']), '%')) : $body['interestRate'];
                if (!is_numeric($cleanRate)) {
                    accounts_json(['error' => 'Interest rate must be a valid number.'], 400);
                }
                if ((float) $cleanRate < 0) {
                    accounts_json(['error' => 'Interest rate cannot be negative.'], 400);
                }
                $interestRate = (float) $cleanRate;

                if (array_key_exists('dueDate', $body) && $body['dueDate'] !== null && $body['dueDate'] !== '') {
                    $d = trim((string) $body['dueDate']);
                    if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $d, $parts) || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
                        accounts_json(['error' => 'dueDate must be a real date in YYYY-MM-DD format.'], 400);
                    }
                    $dueDate = $d;
                }
            }

            $ins = $pdo->prepare('INSERT INTO accounts (user_id, name, type, balance, interest_rate, due_date, credit_limit) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $ins->execute([$authId, $name, $type, number_format($cents / 100, 2, '.', ''), $interestRate, $dueDate, $creditLimit]);
            $newId = (int) $pdo->lastInsertId();

            if ($type === 'loan' && $dueDate !== null) {
                $billStmt = $pdo->prepare('INSERT INTO bills (user_id, name, amount, currency, due_date, recurrence) VALUES (?, ?, ?, ?, ?, ?)');
                $billStmt->execute([$authId, $name, number_format($cents / 100, 2, '.', ''), 'USD', $dueDate, 'none']);
            }

            $res = [
                'id'      => $newId,
                'name'    => $name,
                'type'    => $type,
                'balance' => accounts_cents_to_amount($cents),
            ];
            if ($interestRate !== null) {
                $res['interestRate'] = (float) $interestRate;
            }
            if ($dueDate !== null) {
                $res['dueDate'] = (string) $dueDate;
            }
            if ($creditLimit !== null) {
                $res['creditLimit'] = (float) $creditLimit;
            }
            accounts_json($res, 201);
        }

        if ($id !== null && in_array($method, ['PATCH', 'DELETE'], true)) {
            $find = $pdo->prepare('SELECT id, name, type, balance, interest_rate, due_date, credit_limit FROM accounts WHERE id = ? AND user_id = ?');
            $find->execute([$id, $authId]);
            $row = $find->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                accounts_json(['error' => 'Account not found.'], 404);
            }

            if ($method === 'DELETE') {
                $pdo->prepare('DELETE FROM bills WHERE user_id = ? AND name = ?')->execute([$authId, $row['name']]);
                $pdo->prepare('DELETE FROM accounts WHERE id = ? AND user_id = ?')->execute([$id, $authId]);
                accounts_json(['message' => 'Account removed successfully.']);
            }

            $body = accounts_read_body();
            $name = $row['name'];
            $balance = $row['balance'];
            $interestRate = $row['interest_rate'];
            $dueDate = $row['due_date'];
            $creditLimit = $row['credit_limit'];
            $hasUpdate = false;

            if (array_key_exists('name', $body)) {
                $name = is_string($body['name']) ? trim($body['name']) : '';
                if ($name === '' || strlen($name) > 255) {
                    accounts_json(['error' => 'Name is required (255 characters max).'], 400);
                }
                $hasUpdate = true;
            }
            if (array_key_exists('balance', $body)) {
                $cents = accounts_to_cents($body['balance']);
                if ($cents === null) {
                    accounts_json(['error' => 'Balance must be a non-negative amount.'], 400);
                }
                $balance = number_format($cents / 100, 2, '.', '');
                $hasUpdate = true;
            }
            if (array_key_exists('interestRate', $body)) {
                if ($body['interestRate'] === null || $body['interestRate'] === '') {
                    $interestRate = null;
                } else {
                    $cleanRate = is_string($body['interestRate']) ? trim(rtrim(trim($body['interestRate']), '%')) : $body['interestRate'];
                    if (!is_numeric($cleanRate)) {
                        accounts_json(['error' => 'Interest rate must be a valid number.'], 400);
                    }
                    if ((float) $cleanRate < 0) {
                        accounts_json(['error' => 'Interest rate cannot be negative.'], 400);
                    }
                    $interestRate = (float) $cleanRate;
                }
                $hasUpdate = true;
            }
            if (array_key_exists('dueDate', $body)) {
                if ($body['dueDate'] === null || $body['dueDate'] === '') {
                    $dueDate = null;
                } else {
                    $d = trim((string) $body['dueDate']);
                    if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $d, $parts) || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
                        accounts_json(['error' => 'dueDate must be a real date in YYYY-MM-DD format.'], 400);
                    }
                    $dueDate = $d;
                }
                $hasUpdate = true;
            }

            if (array_key_exists('creditLimit', $body)) {
                if ($row['type'] !== 'creditCard') {
                    accounts_json(['error' => 'Only credit cards have a credit limit.'], 400);
                }
                $limitCents = accounts_credit_limit_to_cents($body['creditLimit']);
                if ($limitCents === null) {
                    accounts_json(['error' => 'Please enter a credit limit greater than 0.'], 400);
                }
                $creditLimit = number_format($limitCents / 100, 2, '.', '');
                $hasUpdate = true;
            }

            if (!$hasUpdate) {
                accounts_json(['error' => 'Nothing to update.'], 400);
            }

            $pdo->prepare('UPDATE accounts SET name = ?, balance = ?, interest_rate = ?, due_date = ?, credit_limit = ? WHERE id = ? AND user_id = ?')
                ->execute([$name, $balance, $interestRate, $dueDate, $creditLimit, $id, $authId]);

            if ($row['name'] !== $name || $row['due_date'] !== $dueDate) {
                $pdo->prepare('UPDATE bills SET name = ?, due_date = ? WHERE user_id = ? AND name = ?')
                    ->execute([$name, $dueDate ?? '2026-10-20', $authId, $row['name']]);
            }

            accounts_json(accounts_format([
                'id'            => $id,
                'name'          => $name,
                'type'          => $row['type'],
                'balance'       => $balance,
                'interest_rate' => $interestRate,
                'due_date'      => $dueDate,
                'credit_limit'  => $creditLimit,
            ]));
        }

        header('Allow: GET, POST, PATCH, DELETE');
        accounts_json(['error' => 'Method not allowed.'], 405);
    } catch (Throwable $e) {
        error_log('Accounts API error: ' . $e->getMessage());
        accounts_json(['error' => 'Database error.'], 500);
    }
}

/** Seed the networthdev test account (password Slushie2026!) with the Task_217 accounts. */
function accounts_seed_networthdev(PDO $pdo): void
{
    accounts_ensure_table($pdo);

    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute(['networthdev']);
    $userId = $stmt->fetchColumn();
    $hash = password_hash('Slushie2026!', PASSWORD_BCRYPT);
    if ($userId === false) {
        $pdo->prepare("INSERT INTO users (username, password, currency) VALUES (?, ?, 'USD')")
            ->execute(['networthdev', $hash]);
        $userId = (int) $pdo->lastInsertId();
    } else {
        $userId = (int) $userId;
        $pdo->prepare("UPDATE users SET password = ?, currency = 'USD' WHERE id = ?")->execute([$hash, $userId]);
    }

    $pdo->prepare('DELETE FROM accounts WHERE user_id = ?')->execute([$userId]);
    // Account id 1 must be Everyday checking (the collection edits /accounts/1).
    $pdo->prepare('DELETE FROM accounts WHERE id IN (1, 2, 3, 4, 25, 26, 27, 28, 29, 30, 31, 32, 33, 34)')->execute();

    $rows = [
        [1,  'Everyday checking',       'bank',         '4850.00'],
        [2,  'High-yield savings',      'bank',         '18400.00'],
        [3,  'Everyday rewards',        'creditCard',   '1240.00'],
        [4,  'Travel card',             'creditCard',   '680.00'],
        [25, 'Index fund portfolio',    'investment',   '32600.00'],
        [26, 'Retirement account',      'investment',   '48200.00'],
        [27, 'Car loan',                'loan',         '12500.00'],
        [28, 'Student loan',            'loan',         '8900.00'],
        [29, 'Car',                     'asset',        '21000.00'],
        [30, 'Home equity',             'asset',        '65000.00'],
        [31, 'Loan from Alex',          'informalLoan', '500.00'],
        [32, 'Loan from Family',        'informalLoan', '1200.00'],
        [33, 'HELOC',                   'creditLine',   '8000.00'],
        [34, 'Personal Line of Credit', 'creditLine',   '2000.00'],
    ];
    $ins = $pdo->prepare('INSERT INTO accounts (id, user_id, name, type, balance) VALUES (?, ?, ?, ?, ?)');
    foreach ($rows as $r) {
        $ins->execute([$r[0], $userId, $r[1], $r[2], $r[3]]);
    }
}

/** Seed test12@slushie.com test account with specific loan accounts and bills for tracking. */
function accounts_seed_test12(PDO $pdo): void
{
    accounts_ensure_table($pdo);

    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute(['test12@slushie.com']);
    $userId = $stmt->fetchColumn();
    $hash = password_hash('secretpassword', PASSWORD_BCRYPT);
    if ($userId === false) {
        $pdo->prepare("INSERT INTO users (username, password, currency) VALUES (?, ?, 'USD')")
            ->execute(['test12@slushie.com', $hash]);
        $userId = (int) $pdo->lastInsertId();
    } else {
        $userId = (int) $userId;
        $pdo->prepare("UPDATE users SET password = ?, currency = 'USD' WHERE id = ?")->execute([$hash, $userId]);
    }

    $pdo->prepare('DELETE FROM accounts WHERE user_id = ?')->execute([$userId]);
    $pdo->prepare('DELETE FROM accounts WHERE id IN (5, 6, 7, 8)')->execute();

    $rows = [
        [5, 'Car loan',         'loan',         '12500.00', 6.5,  '2026-10-05'],
        [6, 'Student loan',     'loan',         '8900.00',  4.5,  '2026-10-15'],
        [7, 'Loan from Alex',   'informalLoan', '500.00',   null, null],
        [8, 'Loan from Family', 'informalLoan', '1200.00',  null, null],
    ];
    $ins = $pdo->prepare('INSERT INTO accounts (id, user_id, name, type, balance, interest_rate, due_date) VALUES (?, ?, ?, ?, ?, ?, ?)');
    foreach ($rows as $r) {
        $ins->execute([$r[0], $userId, $r[1], $r[2], $r[3], $r[4], $r[5]]);
    }

    // Bills for test12 upcoming bills test
    $pdo->prepare("DELETE FROM bills WHERE user_id = ? AND name IN ('Car loan', 'Student loan')")->execute([$userId]);
    $insBill = $pdo->prepare('INSERT INTO bills (user_id, name, amount, currency, due_date, recurrence) VALUES (?, ?, ?, ?, ?, ?)');
    $insBill->execute([$userId, 'Car loan', '350.00', 'USD', '2026-10-05', 'none']);
    $insBill->execute([$userId, 'Student loan', '150.00', 'USD', '2026-10-15', 'none']);
}
