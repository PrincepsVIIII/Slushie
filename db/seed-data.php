<?php
declare(strict_types=1);

if (php_sapi_name() !== 'cli' && !defined('SLUSHIE_INTERNAL_SUDO')) {
    http_response_code(403);
    exit('Access denied.');
}

require_once __DIR__ . '/../backend/db.php';
require_once __DIR__ . '/../backend/subscriptions.php';
require_once __DIR__ . '/../backend/accounts.php';
require_once __DIR__ . '/../backend/goals.php';
require_once __DIR__ . '/../backend/months_covered.php';
require_once __DIR__ . '/../backend/auth/schema.php';
require_once __DIR__ . '/../backend/profile.php';
require_once __DIR__ . '/../backend/hourly_wage.php';

function run_sql_file(PDO $pdo, string $filePath): void
{
    if (!file_exists($filePath)) {
        throw new RuntimeException("File not found: {$filePath}");
    }
    $sql = file_get_contents($filePath);
    if ($sql === false) {
        throw new RuntimeException("Could not read file: {$filePath}");
    }
    $pdo->exec($sql);
}

function seed_database_pool(PDO $pdo): void
{
    // 1. Overview and Budget test fixtures (overviewdev, edgesdev, emptydev, budgetdev, budgetdev2)
    run_sql_file($pdo, __DIR__ . '/seed.sql');

    // 2. Goals test fixtures (goalterm1, goalterm1u)
    run_sql_file($pdo, __DIR__ . '/seed-goals.sql');

    // 2a. Mark goal completed fixtures (goals121)
    run_sql_file($pdo, __DIR__ . '/seed-goals-complete.sql');

    // 2b. Transaction category fixtures (catdev, catdev2)
    run_sql_file($pdo, __DIR__ . '/seed-categories.sql');

    // 2c. Help / FAQ list and test account (helpCred)
    run_sql_file($pdo, __DIR__ . '/seed-faq.sql');

    // 2d. Change username test accounts (rename111, taken111)
    run_sql_file($pdo, __DIR__ . '/seed-change-username.sql');

    // 2e. Date range filter test accounts and fixtures (range117, taken111)
    run_sql_file($pdo, __DIR__ . '/seed-transactions-date-range.sql');

    // 3. Bills test fixtures (securedev)
    // Ensure securedev exists before running seed-bills.sql
    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute(['securedev']);
    $secureId = $stmt->fetchColumn();
    if (!$secureId) {
        $hash = password_hash('Slushie2026!', PASSWORD_BCRYPT);
        $pdo->prepare('INSERT INTO users (username, password, currency) VALUES (?, ?, \'USD\')')->execute(['securedev', $hash]);
    }
    run_sql_file($pdo, __DIR__ . '/seed-bills.sql');

    // 4. Subscriptions fixtures & bob/other5 fixtures
    subscriptions_ensure_table($pdo);

    // Reuse the authoritative users definition.
    auth_ensure_users_table($pdo);

    // 4a. test5@slushie.com, other5@slushie.com, empty5@slushie.com
    run_sql_file($pdo, __DIR__ . '/seed-subscriptions.sql');

    // 4b. Ensure user other5@slushie.com exists with password 'OtherTeamSlushie!' and Hulu subscription
    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute(['other5@slushie.com']);
    $otherId = $stmt->fetchColumn();

    $otherHash = password_hash('OtherTeamSlushie!', PASSWORD_BCRYPT);
    if (!$otherId) {
        $stmt = $pdo->prepare('INSERT INTO users (username, password, currency) VALUES (?, ?, \'USD\')');
        $stmt->execute(['other5@slushie.com', $otherHash]);
        $otherId = (int) $pdo->lastInsertId();
    } else {
        $otherId = (int) $otherId;
        $stmt = $pdo->prepare('UPDATE users SET password = ?, currency = \'USD\' WHERE id = ?');
        $stmt->execute([$otherHash, $otherId]);
    }

    $stmt = $pdo->prepare('DELETE FROM subscriptions WHERE user_id = ?');
    $stmt->execute([$otherId]);

    // Insert User 2 (other5@slushie.com) subscription: Hulu (id: 1)
    $stmt = $pdo->prepare(
        'INSERT IGNORE INTO subscriptions (id, user_id, name, amount, billing_period, start_date, currency) ' .
        "VALUES (?, ?, ?, ?, ?, ?, 'USD')"
    );
    $stmt->execute([1, $otherId, 'Hulu', 7.99, 'Monthly', '2026-05-12']);

    // 4c. Ensure user bob exists with password 'secretpassword' and subscriptions
    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute(['bob']);
    $bobId = $stmt->fetchColumn();

    $bobHash = password_hash('secretpassword', PASSWORD_BCRYPT);
    if (!$bobId) {
        $stmt = $pdo->prepare('INSERT INTO users (username, password, currency) VALUES (?, ?, \'USD\')');
        $stmt->execute(['bob', $bobHash]);
        $bobId = (int) $pdo->lastInsertId();
    } else {
        $bobId = (int) $bobId;
        $stmt = $pdo->prepare('UPDATE users SET password = ?, currency = \'USD\' WHERE id = ?');
        $stmt->execute([$bobHash, $bobId]);
    }

    // Clean only bob's own subscriptions (never rows by id, which could belong to someone else)
    $stmt = $pdo->prepare('DELETE FROM subscriptions WHERE user_id = ?');
    $stmt->execute([$bobId]);

    // Insert bob's subscriptions
    $bobSubs = [
        [4, 'Gym', 25.00, 'weekly', '2026-09-01'],
        [2, 'Spotify', 9.99, 'monthly', '2026-01-12'],
        [3, 'Amazon Prime', 139.00, 'yearly', '2025-10-12'],
        [5, 'Netflix', 15.99, 'monthly', '2026-06-12'],
    ];
    $stmt = $pdo->prepare(
        'INSERT IGNORE INTO subscriptions (id, user_id, name, amount, billing_period, start_date, currency) ' .
        "VALUES (?, ?, ?, ?, ?, ?, 'USD')"
    );
    foreach ($bobSubs as [$id, $name, $cost, $freq, $start]) {
        $stmt->execute([$id, $bobId, $name, $cost, $freq, $start]);
    }

    // 4d. Ensure test5@slushie.com subscriptions remain intact with IDs 11, 12, 13
    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute(['test5@slushie.com']);
    $test5Id = $stmt->fetchColumn();
    if ($test5Id) {
        $test5Id = (int) $test5Id;
        $stmt = $pdo->prepare('DELETE FROM subscriptions WHERE user_id = ?');
        $stmt->execute([$test5Id]);

        $test5Subs = [
            [11, 'Amazon Prime', 139.00, 'Yearly', '2025-10-12'],
            [12, 'Netflix', 15.49, 'Monthly', '2026-06-12'],
            [13, 'Spotify', 11.99, 'Monthly', '2026-01-12'],
        ];
        foreach ($test5Subs as [$id, $name, $cost, $freq, $start]) {
            $stmt = $pdo->prepare(
                'INSERT IGNORE INTO subscriptions (id, user_id, name, amount, billing_period, start_date, currency) ' .
                "VALUES (?, ?, ?, ?, ?, ?, 'USD')"
            );
            $stmt->execute([$id, $test5Id, $name, $cost, $freq, $start]);
        }
    }

    // 5. Net worth test fixtures (networthdev, card #217)
    accounts_seed_networthdev($pdo);

    // 6. Budget carryover test fixtures (card #87)
    require_once __DIR__ . '/../backend/budgets.php';
    budgets_seed_carryover($pdo);

    // 7. Income history test fixtures (card #207)
    run_sql_file($pdo, __DIR__ . '/seed-income.sql');

    // 8. Loan balance tracking fixtures (test12@slushie.com)
    accounts_seed_test12($pdo);

    // 9. Months covered fixtures (card #272)
    monthscovered_seed($pdo);

    // 10. Bill reminders test fixtures (parent42@slushie.com)
    require_once __DIR__ . '/../backend/bills.php';
    bills_ensure_table($pdo);

    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute(['parent42@slushie.com']);
    $parentId = $stmt->fetchColumn();

    $parentHash = password_hash('secretpassword', PASSWORD_BCRYPT);
    if (!$parentId) {
        $stmt = $pdo->prepare("INSERT INTO users (username, password, currency) VALUES (?, ?, 'USD')");
        $stmt->execute(['parent42@slushie.com', $parentHash]);
        $parentId = (int) $pdo->lastInsertId();
    } else {
        $parentId = (int) $parentId;
        $stmt = $pdo->prepare("UPDATE users SET password = ?, currency = 'USD' WHERE id = ?");
        $stmt->execute([$parentHash, $parentId]);
    }

    $stmt = $pdo->prepare('DELETE FROM bills WHERE user_id = ?');
    $stmt->execute([$parentId]);

    $parentBills = [
        [101, 'Daycare', '450.00', '2026-10-25', 3],
        [102, 'Preschool tuition', '250.00', '2026-10-23', 1],
        [103, 'Auto insurance', '120.00', '2026-11-15', 3],
        [104, 'Internet', '60.00', '2026-10-23', 0],
    ];
    $stmt = $pdo->prepare(
        'INSERT IGNORE INTO bills (id, user_id, name, amount, due_date, recurrence, custom_interval_days, currency, reminder_days) ' .
        "VALUES (?, ?, ?, ?, ?, 'none', NULL, 'USD', ?)"
    );
    foreach ($parentBills as [$bId, $bName, $bAmt, $bDueDate, $bRemDays]) {
        $stmt->execute([$bId, $parentId, $bName, $bAmt, $bDueDate, $bRemDays]);
    }

    // 11. Payday countdown fixtures (card #79)
    require_once __DIR__ . '/../backend/payday.php';
    payday_ensure_schema($pdo);

    $paydayHash = password_hash('Slushie2026!', PASSWORD_BCRYPT);

    // User 1: Username: payday1 | Password: Slushie2026!
    // Initial State: Must be seeded with a valid configured payday date so that
    // GET /api/payday.php immediately returns a nonnegative whole number of days remaining.
    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute(['payday1']);
    $payday1Id = $stmt->fetchColumn();
    if (!$payday1Id) {
        $stmt = $pdo->prepare("INSERT INTO users (username, password, currency, payday) VALUES (?, ?, 'USD', ?)");
        $stmt->execute(['payday1', $paydayHash, '2026-10-23']);
    } else {
        $stmt = $pdo->prepare("UPDATE users SET password = ?, currency = 'USD', payday = ? WHERE id = ?");
        $stmt->execute([$paydayHash, '2026-10-23', (int) $payday1Id]);
    }

    // User 2: Username: payday2 | Password: Slushie2026!
    // Initial State: Must be seeded with no configured payday (null) to support User Story Test 2 and Test 3.
    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute(['payday2']);
    $payday2Id = $stmt->fetchColumn();
    if (!$payday2Id) {
        $stmt = $pdo->prepare("INSERT INTO users (username, password, currency, payday) VALUES (?, ?, 'USD', NULL)");
        $stmt->execute(['payday2', $paydayHash]);
    } else {
        $stmt = $pdo->prepare("UPDATE users SET password = ?, currency = 'USD', payday = NULL WHERE id = ?");
        $stmt->execute([$paydayHash, (int) $payday2Id]);
    }

    // 12. Essential saving goals fixtures (card #145: test145@slushie.com and other145@slushie.com)
    require_once __DIR__ . '/../backend/goals.php';
    goals_ensure_columns($pdo);

    $userPassHash = password_hash('secretpassword', PASSWORD_BCRYPT);

    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute(['test145@slushie.com']);
    $test145Id = $stmt->fetchColumn();
    if (!$test145Id) {
        $stmt = $pdo->prepare("INSERT INTO users (username, password, currency) VALUES (?, ?, 'USD')");
        $stmt->execute(['test145@slushie.com', $userPassHash]);
        $test145Id = (int) $pdo->lastInsertId();
    } else {
        $test145Id = (int) $test145Id;
        $stmt = $pdo->prepare("UPDATE users SET password = ?, currency = 'USD' WHERE id = ?");
        $stmt->execute([$userPassHash, $test145Id]);
    }

    $stmt = $pdo->prepare('DELETE FROM goals WHERE user_id = ?');
    $stmt->execute([$test145Id]);

    $test145Goals = [
        ['Emergency Fund', 'long', '5000.00', 1],
        ['Medical Fund', 'short', '1500.00', 1],
        ['Vacation Trip', 'short', '2000.00', 0],
        ['New Laptop', 'short', '1200.00', 0],
    ];
    $stmt = $pdo->prepare(
        'INSERT INTO goals (user_id, name, term, target_amount, currency, is_essential) VALUES (?, ?, ?, ?, \'USD\', ?)'
    );
    foreach ($test145Goals as [$name, $term, $targetAmount, $isEssential]) {
        $stmt->execute([$test145Id, $name, $term, $targetAmount, $isEssential]);
    }

    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute(['other145@slushie.com']);
    $other145Id = $stmt->fetchColumn();
    if (!$other145Id) {
        $stmt = $pdo->prepare("INSERT INTO users (username, password, currency) VALUES (?, ?, 'USD')");
        $stmt->execute(['other145@slushie.com', $userPassHash]);
        $other145Id = (int) $pdo->lastInsertId();
    } else {
        $other145Id = (int) $other145Id;
        $stmt = $pdo->prepare("UPDATE users SET password = ?, currency = 'USD' WHERE id = ?");
        $stmt->execute([$userPassHash, $other145Id]);
    }

    $stmt = $pdo->prepare('DELETE FROM goals WHERE user_id = ?');
    $stmt->execute([$other145Id]);

    // 12. Essential saving goals fixtures (card #145: test145@slushie.com and other145@slushie.com)
    try {
        $cols = $pdo->query('SHOW COLUMNS FROM goals')->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('is_essential', array_map('strtolower', $cols), true)) {
            $pdo->exec('ALTER TABLE goals ADD COLUMN is_essential TINYINT(1) NOT NULL DEFAULT 0');
        }
    } catch (Throwable $e) {}

    $userPassHash = password_hash('secretpassword', PASSWORD_BCRYPT);

    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute(['test145@slushie.com']);
    $test145Id = $stmt->fetchColumn();
    if (!$test145Id) {
        $stmt = $pdo->prepare("INSERT INTO users (username, password, currency) VALUES (?, ?, 'USD')");
        $stmt->execute(['test145@slushie.com', $userPassHash]);
        $test145Id = (int) $pdo->lastInsertId();
    } else {
        $test145Id = (int) $test145Id;
        $stmt = $pdo->prepare("UPDATE users SET password = ?, currency = 'USD' WHERE id = ?");
        $stmt->execute([$userPassHash, $test145Id]);
    }

    $stmt = $pdo->prepare('DELETE FROM goals WHERE user_id = ?');
    $stmt->execute([$test145Id]);

    // 1. "Emergency Fund" — targetAmount: "10000.00", savedAmount: "5000.00", term: "long", isEssential: true
    // 2. "Medical Fund" — targetAmount: "1500.00", savedAmount: "300.00", term: "short", isEssential: true
    // 3. "Vacation Trip" — targetAmount: "2000.00", savedAmount: "400.00", term: "short", isEssential: false
    // 4. "New Laptop" — targetAmount: "1200.00", savedAmount: "300.00", term: "short", isEssential: false
    $test145Goals = [
        ['Emergency Fund', 'long', '10000.00', '5000.00', 1],
        ['Medical Fund', 'short', '1500.00', '300.00', 1],
        ['Vacation Trip', 'short', '2000.00', '400.00', 0],
        ['New Laptop', 'short', '1200.00', '300.00', 0],
    ];
    $today = date('Y-m-d');
    $goalInsertStmt = $pdo->prepare(
        'INSERT INTO goals (user_id, name, term, target_amount, currency, is_essential) VALUES (?, ?, ?, ?, \'USD\', ?)'
    );
    $contribInsertStmt = $pdo->prepare(
        'INSERT INTO goal_contributions (goal_id, amount, currency, contributed_on) VALUES (?, ?, \'USD\', ?)'
    );
    foreach ($test145Goals as [$name, $term, $targetAmount, $savedAmount, $isEssential]) {
        $goalInsertStmt->execute([$test145Id, $name, $term, $targetAmount, $isEssential]);
        $goalId = (int) $pdo->lastInsertId();
        if ((float) $savedAmount > 0) {
            $contribInsertStmt->execute([$goalId, $savedAmount, $today]);
        }
    }

    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute(['other145@slushie.com']);
    $other145Id = $stmt->fetchColumn();
    if (!$other145Id) {
        $stmt = $pdo->prepare("INSERT INTO users (username, password, currency) VALUES (?, ?, 'USD')");
        $stmt->execute(['other145@slushie.com', $userPassHash]);
        $other145Id = (int) $pdo->lastInsertId();
    } else {
        $other145Id = (int) $other145Id;
        $stmt = $pdo->prepare("UPDATE users SET password = ?, currency = 'USD' WHERE id = ?");
        $stmt->execute([$userPassHash, $other145Id]);
    }

    $stmt = $pdo->prepare('DELETE FROM goals WHERE user_id = ?');
    $stmt->execute([$other145Id]);

    // 13. Investment suggestions fixtures (test100@slushie.com, other100@slushie.com, new100@slushie.com)
    accounts_ensure_table($pdo);
    goals_ensure_columns($pdo);
    run_sql_file($pdo, __DIR__ . '/seed-investment-suggestions.sql');

    // 14. Future projections fixtures (projections10, card #215)
    run_sql_file($pdo, __DIR__ . '/seed-future-projections.sql');

    // 15. Profile account information fixtures (test341@slushie.com, other341, first.last+341@slushie.com, @edge341.com, new341@slushie.com)
    accounts_ensure_table($pdo);
    goals_ensure_columns($pdo);
    profile_ensure_schema($pdo);
    run_sql_file($pdo, __DIR__ . '/seed-profile.sql');

    // 16. Cost in hours fixtures (hours78): wage column exists, and the wage is reset to empty
    // (password for hours78 is Hours78Pass!)
    hourly_wage_ensure_column($pdo);
    $pdo->prepare(
        "INSERT INTO users (username, password, currency) VALUES ('hours78', ?, 'USD')
         ON DUPLICATE KEY UPDATE password = VALUES(password), currency = 'USD'"
    )->execute(['$2y$12$5THFa2YorfRGN0.7UvL.I.XW75WjRxgfydn4K4CUSIibhjuSqlQTS']);
    $pdo->exec("UPDATE users SET hourly_wage = NULL WHERE username = 'hours78'");

    // 17. Rent budget fixtures (#74): rent74, ess74, goal74, debt74, lowdebt74, over74, noinc74
    run_sql_file($pdo, __DIR__ . '/seed-rent-budget.sql');

    // 18. Account deletion fixtures (test348@slushie.com, other348@slushie.com, new348@slushie.com)
    accounts_ensure_table($pdo);
    goals_ensure_columns($pdo);
    profile_ensure_schema($pdo);
    run_sql_file($pdo, __DIR__ . '/seed-delete-account.sql');
}
