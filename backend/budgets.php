<?php
declare(strict_types=1);

require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/money.php';

function budgets_ensure_table(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS budgets (' .
        'id INT AUTO_INCREMENT PRIMARY KEY, ' .
        'user_id INT NOT NULL, ' .
        'category VARCHAR(50) NOT NULL, ' .
        'amount DECIMAL(10, 2) NOT NULL, ' .
        "currency VARCHAR(8) NOT NULL DEFAULT 'USD', " .
        'UNIQUE KEY uq_budget_user_category (user_id, category), ' .
        'CONSTRAINT fk_budget_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE' .
        ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
}

function budgets_current_date(PDO $pdo): DateTimeImmutable
{
    $override = $_SERVER['HTTP_X_CURRENT_DATE'] ?? getenv('SLUSHIE_CURRENT_DATE') ?: ($_GET['current_date'] ?? null);
    if (is_string($override) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $override)) {
        return new DateTimeImmutable($override, new DateTimeZone('America/New_York'));
    }
    try {
        $curdate = $pdo->query('SELECT CURDATE()')->fetchColumn();
        if ($curdate && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $curdate)) {
            return new DateTimeImmutable((string) $curdate, new DateTimeZone('America/New_York'));
        }
    } catch (Throwable $e) {
        // Fall back to system clock
    }
    return new DateTimeImmutable('now', new DateTimeZone('America/New_York'));
}

/**
 * Calculates budget amounts including carryover for a given category and user. 
 *
 * baseAmount: The standard budget limit set for the category.
 * carryover: Unused amount from the previous month.
 *            Calculation: max((Last Month Base + Last Month Carryover) - Last Month Spent, 0).
 * displayAmount: baseAmount + carryover.
 * note: "Includes $[amount] carried over from last month" if carryover > 0, else null.
 */

function budgets_calculate_category(
    PDO $pdo,
    int $userId,
    array $budgetRow,
    DateTimeImmutable $today,
    string $userCreatedMonth
): array {
    $category = (string) $budgetRow['category'];
    $baseCents = (int) round(((float) $budgetRow['amount']) * 100);

    $targetYear = (int) $today->format('Y');
    $targetMonth = (int) $today->format('m');
    $targetMonthStr = sprintf('%04d-%02d', $targetYear, $targetMonth);
    $currentMonthStart = $targetMonthStr . '-01';

    $nextMonthDate = $today->modify('first day of next month');
    $nextMonthStart = $nextMonthDate->format('Y-m-01');

    // Current month spending
    $stmtCurrent = $pdo->prepare(
        "SELECT SUM(amount) FROM transactions
         WHERE user_id = ?
           AND category = ?
           AND (bank_category IS NULL OR bank_category <> 'Payment/Credit')
           AND LOWER(TRIM(category)) <> 'income'
           AND transaction_date >= ?
           AND transaction_date < ?"
    );
    $stmtCurrent->execute([$userId, $category, $currentMonthStart, $nextMonthStart]);
    $currentSpentVal = $stmtCurrent->fetchColumn();
    $currentSpentCents = ($currentSpentVal !== null && $currentSpentVal !== false)
        ? (int) round(((float) $currentSpentVal) * 100)
        : 0;

    // Prior months spending grouped by YYYY-MM
    $stmtHistory = $pdo->prepare(
        "SELECT DATE_FORMAT(transaction_date, '%Y-%m') AS ym, SUM(amount) AS total_spent
         FROM transactions
         WHERE user_id = ?
           AND category = ?
           AND (bank_category IS NULL OR bank_category <> 'Payment/Credit')
           AND LOWER(TRIM(category)) <> 'income'
           AND transaction_date < ?
         GROUP BY ym
         ORDER BY ym ASC"
    );
    $stmtHistory->execute([$userId, $category, $currentMonthStart]);
    $historyRows = $stmtHistory->fetchAll(PDO::FETCH_ASSOC);

    $carryoverCents = 0;
    // Brand new users (created in current month) or users with no prior transaction history have 0 carryover
    if (!empty($historyRows) && $userCreatedMonth < $targetMonthStr) {
        $spendingByMonth = [];
        foreach ($historyRows as $h) {
            $spendingByMonth[$h['ym']] = (int) round(((float) $h['total_spent']) * 100);
        }

        $earliestYm = $historyRows[0]['ym'];
        $currentIter = DateTimeImmutable::createFromFormat('!Y-m', $earliestYm, new DateTimeZone('America/New_York'));
        $targetStart = DateTimeImmutable::createFromFormat('!Y-m', $targetMonthStr, new DateTimeZone('America/New_York'));

        while ($currentIter < $targetStart) {
            $iterYm = $currentIter->format('Y-m');
            $monthSpentCents = $spendingByMonth[$iterYm] ?? 0;
            $effectiveBudgetCents = $baseCents + $carryoverCents;
            $carryoverCents = max($effectiveBudgetCents - $monthSpentCents, 0);

            $currentIter = $currentIter->modify('+1 month');
        }
    }

    $displayCents = $baseCents + $carryoverCents;
    $baseAmount = round($baseCents / 100.0, 2);
    $carryover = round($carryoverCents / 100.0, 2);
    $displayAmount = round($displayCents / 100.0, 2);
    $spent = round($currentSpentCents / 100.0, 2);

    $note = ($carryoverCents > 0)
        ? sprintf('Includes $%.2f carried over from last month', $carryover)
        : null;

    return [
        'id'            => (int) $budgetRow['id'],
        'category'      => $category,
        'baseAmount'    => $baseAmount,
        'carryover'     => $carryover,
        'displayAmount' => $displayAmount,
        'note'          => $note,
        'spent'         => $spent,
        'amount'        => $baseAmount,
        'currency'      => (string) ($budgetRow['currency'] ?? 'USD'),
    ];
}

function budgets_fetch_all(PDO $pdo, int $userId, ?DateTimeImmutable $today = null): array
{
    $today = $today ?? budgets_current_date($pdo);

    $stmt = $pdo->prepare('SELECT created_at FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $userCreatedAt = $stmt->fetchColumn();
    $userCreatedMonth = $userCreatedAt
        ? substr((string) $userCreatedAt, 0, 7)
        : $today->format('Y-m');

    $stmtBudgets = $pdo->prepare('SELECT id, category, amount, currency FROM budgets WHERE user_id = ? ORDER BY category ASC');
    $stmtBudgets->execute([$userId]);
    $budgetRows = $stmtBudgets->fetchAll(PDO::FETCH_ASSOC);

    $results = [];
    foreach ($budgetRows as $row) {
        $results[] = budgets_calculate_category($pdo, $userId, $row, $today, $userCreatedMonth);
    }
    return $results;
}

function budgets_handle_request(string $method): void
{
    if ($method !== 'GET') {
        header('Allow: GET');
        http_response_code(405);
        exit;
    }

    $authUserId = auth_user_id();
    if ($authUserId === null) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Authentication required.'], JSON_UNESCAPED_SLASHES);
        exit;
    }

    try {
        $pdo = db();
        budgets_ensure_table($pdo);

        $username = $_GET['username'] ?? null;
        if (is_string($username) && trim($username) !== '') {
            $stmt = $pdo->prepare('SELECT id FROM users WHERE LOWER(TRIM(username)) = ?');
            $stmt->execute([strtolower(trim($username))]);
            $targetUser = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$targetUser) {
                http_response_code(404);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'User not found.'], JSON_UNESCAPED_SLASHES);
                exit;
            }
            $targetUserId = (int) $targetUser['id'];
            if ($targetUserId !== $authUserId) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Forbidden.'], JSON_UNESCAPED_SLASHES);
                exit;
            }
            $userId = $targetUserId;
        } else {
            $userId = $authUserId;
        }

        $results = budgets_fetch_all($pdo, $userId);

        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($results, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        exit;
    } catch (Throwable $e) {
        error_log('Budgets API error: ' . $e->getMessage());
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Database error.'], JSON_UNESCAPED_SLASHES);
        exit;
    }
}

/**
 * Populates test seed accounts and historical spending records for budget carryover testing.
 * Compatible with SUDO-dbseed.
 */
function budgets_seed_carryover(PDO $pdo): void
{
    $users = [
        [
            'username'          => 'over87@slushie.com',
            'password'          => 'Over87Budget!',
            'created_at_offset' => 3,
            'budgets'           => [
                ['category' => 'Groceries', 'amount' => 200.00],
            ],
            'transactions'      => [
                ['category' => 'Groceries', 'amount' => 230.00, 'months_ago' => 1, 'merchant' => 'Wegmans #0342', 'bank_category' => 'Grocery'],
            ],
        ],
        [
            'username'          => 'exact87@slushie.com',
            'password'          => 'Exact87Budget!',
            'created_at_offset' => 3,
            'budgets'           => [
                ['category' => 'Bills', 'amount' => 100.00],
            ],
            'transactions'      => [
                ['category' => 'Bills', 'amount' => 100.00, 'months_ago' => 1, 'merchant' => 'National Fuel Gas', 'bank_category' => 'Utilities'],
            ],
        ],
        [
            'username'          => 'chain87@slushie.com',
            'password'          => 'Chain87Budget!',
            'created_at_offset' => 3,
            'budgets'           => [
                ['category' => 'Groceries', 'amount' => 200.00],
            ],
            'transactions'      => [
                ['category' => 'Groceries', 'amount' => 150.00, 'months_ago' => 2, 'merchant' => 'Wegmans #0342', 'bank_category' => 'Grocery'],
                ['category' => 'Groceries', 'amount' => 200.00, 'months_ago' => 1, 'merchant' => 'Wegmans #0342', 'bank_category' => 'Grocery'],
            ],
        ],
        [
            'username'          => 'cents87@slushie.com',
            'password'          => 'Cents87Budget!',
            'created_at_offset' => 3,
            'budgets'           => [
                ['category' => 'Dining', 'amount' => 100.00],
            ],
            'transactions'      => [
                ['category' => 'Dining', 'amount' => 66.67, 'months_ago' => 1, 'merchant' => 'Zettis Pizza', 'bank_category' => 'Dining'],
            ],
        ],
        [
            'username'          => 'carry87@slushie.com',
            'password'          => 'Carry87Budget!',
            'created_at_offset' => 3,
            'budgets'           => [
                ['category' => 'Groceries', 'amount' => 200.00],
                ['category' => 'Dining', 'amount' => 100.00],
            ],
            'transactions'      => [
                ['category' => 'Groceries', 'amount' => 150.00, 'months_ago' => 1, 'merchant' => 'Wegmans #0342', 'bank_category' => 'Grocery'],
                ['category' => 'Dining', 'amount' => 70.00, 'months_ago' => 1, 'merchant' => 'Zettis Pizza', 'bank_category' => 'Dining'],
            ],
        ],
        [
            'username'          => 'new87@slushie.com',
            'password'          => 'New87Budget!',
            'created_at_offset' => 0, // brand new user created now
            'budgets'           => [
                ['category' => 'Groceries', 'amount' => 200.00],
            ],
            'transactions'      => [],
        ],
    ];

    foreach ($users as $cfg) {
        $username = $cfg['username'];
        $hash = password_hash($cfg['password'], PASSWORD_BCRYPT);

        $stmt = $pdo->prepare('SELECT id FROM users WHERE LOWER(TRIM(username)) = ?');
        $stmt->execute([strtolower(trim($username))]);
        $uid = $stmt->fetchColumn();

        if ($cfg['created_at_offset'] > 0) {
            $createdSql = "DATE_SUB(NOW(), INTERVAL {$cfg['created_at_offset']} MONTH)";
        } else {
            $createdSql = 'NOW()';
        }

        if (!$uid) {
            $pdo->exec(
                'INSERT INTO users (username, password, currency, created_at) VALUES (' .
                $pdo->quote($username) . ', ' .
                $pdo->quote($hash) . ", 'USD', " .
                $createdSql . ')'
            );
            $uid = (int) $pdo->lastInsertId();
        } else {
            $uid = (int) $uid;
            $pdo->exec(
                'UPDATE users SET password = ' . $pdo->quote($hash) .
                ", currency = 'USD', created_at = " . $createdSql .
                ' WHERE id = ' . $uid
            );
        }

        // Reset budgets and transactions for this seeded user
        $pdo->prepare('DELETE FROM budgets WHERE user_id = ?')->execute([$uid]);
        $pdo->prepare('DELETE FROM transactions WHERE user_id = ?')->execute([$uid]);

        // Insert budgets
        $insB = $pdo->prepare('INSERT INTO budgets (user_id, category, amount, currency) VALUES (?, ?, ?, ?)');
        foreach ($cfg['budgets'] as $b) {
            $insB->execute([$uid, $b['category'], sprintf('%.2f', $b['amount']), 'USD']);
        }

        // Insert transactions
        $insT = $pdo->prepare(
            'INSERT INTO transactions (user_id, transaction_date, merchant, description, bank_category, category, amount, currency, source) ' .
            "VALUES (?, DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL ? MONTH), '%Y-%m-15'), ?, ?, ?, ?, ?, 'USD', 'manual')"
        );
        foreach ($cfg['transactions'] as $t) {
            $insT->execute([
                $uid,
                $t['months_ago'],
                $t['merchant'],
                $t['merchant'],
                $t['bank_category'],
                $t['category'],
                sprintf('%.2f', $t['amount']),
            ]);
        }
    }
}

