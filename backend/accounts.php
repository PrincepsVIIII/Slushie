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
 *   PATCH  /api/{username}/accounts/{id}   update {balance} and/or {name}
 *   DELETE /api/{username}/accounts/{id}   remove an account
 *
 * Account types: bank, investment, asset, creditLine (assets) and
 * creditCard, loan, informalLoan (liabilities). Balances are stored as
 * DECIMAL(14,2) and all sums are done in integer cents.
 */

const ACCOUNT_TYPES = [
    // type => [allocation key, kind]
    'bank'         => ['bankAccounts',  'asset'],
    'investment'   => ['investments',   'asset'],
    'asset'        => ['assets',        'asset'],
    'creditLine'   => ['creditLine',    'asset'],
    'creditCard'   => ['creditCards',   'liability'],
    'loan'         => ['loans',         'liability'],
    'informalLoan' => ['informalLoans', 'liability'],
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
        'created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, ' .
        'KEY idx_accounts_user (user_id), ' .
        'CONSTRAINT fk_accounts_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE' .
        ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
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
    return [
        'id'      => (int) $row['id'],
        'name'    => (string) $row['name'],
        'type'    => (string) $row['type'],
        'balance' => accounts_cents_to_amount(accounts_row_to_cents((string) $row['balance'])),
    ];
}

function accounts_list(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare('SELECT id, name, type, balance FROM accounts WHERE user_id = ? ORDER BY id');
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
            $ins = $pdo->prepare('INSERT INTO accounts (user_id, name, type, balance) VALUES (?, ?, ?, ?)');
            $ins->execute([$authId, $name, $type, number_format($cents / 100, 2, '.', '')]);
            accounts_json([
                'id' => (int) $pdo->lastInsertId(), 'name' => $name, 'type' => $type,
                'balance' => accounts_cents_to_amount($cents),
            ], 201);
        }

        if ($id !== null && in_array($method, ['PATCH', 'DELETE'], true)) {
            $find = $pdo->prepare('SELECT id, name, type, balance FROM accounts WHERE id = ? AND user_id = ?');
            $find->execute([$id, $authId]);
            $row = $find->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                accounts_json(['error' => 'Account not found.'], 404);
            }

            if ($method === 'DELETE') {
                $pdo->prepare('DELETE FROM accounts WHERE id = ? AND user_id = ?')->execute([$id, $authId]);
                accounts_json(['message' => 'Account removed successfully.']);
            }

            $body = accounts_read_body();
            $name = $row['name'];
            $balance = $row['balance'];
            if (array_key_exists('name', $body)) {
                $name = is_string($body['name']) ? trim($body['name']) : '';
                if ($name === '' || strlen($name) > 255) {
                    accounts_json(['error' => 'Name is required (255 characters max).'], 400);
                }
            }
            if (array_key_exists('balance', $body)) {
                $cents = accounts_to_cents($body['balance']);
                if ($cents === null) {
                    accounts_json(['error' => 'Balance must be a non-negative amount.'], 400);
                }
                $balance = number_format($cents / 100, 2, '.', '');
            }
            if (!array_key_exists('name', $body) && !array_key_exists('balance', $body)) {
                accounts_json(['error' => 'Nothing to update.'], 400);
            }
            $pdo->prepare('UPDATE accounts SET name = ?, balance = ? WHERE id = ? AND user_id = ?')
                ->execute([$name, $balance, $id, $authId]);
            accounts_json(accounts_format(['id' => $id, 'name' => $name, 'type' => $row['type'], 'balance' => $balance]));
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
    $pdo->prepare('DELETE FROM accounts WHERE id BETWEEN 1 AND 14')->execute();

    $rows = [
        [1,  'Everyday checking',      'bank',         '4850.00'],
        [2,  'High-yield savings',     'bank',         '18400.00'],
        [3,  'Everyday rewards',       'creditCard',   '1240.00'],
        [4,  'Travel card',            'creditCard',   '680.00'],
        [5,  'Index fund portfolio',   'investment',   '32600.00'],
        [6,  'Retirement account',     'investment',   '48200.00'],
        [7,  'Car loan',               'loan',         '12500.00'],
        [8,  'Student loan',           'loan',         '8900.00'],
        [9,  'Car',                    'asset',        '21000.00'],
        [10, 'Home equity',            'asset',        '65000.00'],
        [11, 'Loan from Alex',         'informalLoan', '500.00'],
        [12, 'Loan from Family',       'informalLoan', '1200.00'],
        [13, 'HELOC',                  'creditLine',   '8000.00'],
        [14, 'Personal Line of Credit', 'creditLine',  '2000.00'],
    ];
    $ins = $pdo->prepare('INSERT INTO accounts (id, user_id, name, type, balance) VALUES (?, ?, ?, ?, ?)');
    foreach ($rows as $r) {
        $ins->execute([$r[0], $userId, $r[1], $r[2], $r[3]]);
    }
}
