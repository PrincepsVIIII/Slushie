<?php
declare(strict_types=1);

/**
 * Slushie Seed Runner (db/seed-all.php)
 * Self-contained seed script that sets up schema and seeds all accounts and fixtures:
 * - overviewdev, edgesdev, emptydev, budgetdev, budgetdev2 (db/seed.sql)
 * - goalterm1, goalterm1u (db/seed-goals.sql)
 * - test5@slushie.com, other5@slushie.com, empty5@slushie.com (db/seed-subscriptions.sql)
 * - bob (condensed inline bob fixtures)
 */

require_once __DIR__ . '/../backend/db.php';
require_once __DIR__ . '/../backend/subscriptions.php';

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

function seed_remove_subscriptions(PDO $pdo): void
{
    subscriptions_ensure_table($pdo);

    // Ensure users table exists
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS users (' .
        'id INT AUTO_INCREMENT PRIMARY KEY, ' .
        'username VARCHAR(255) NOT NULL UNIQUE, ' .
        'password VARCHAR(255) NOT NULL, ' .
        'created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP' .
        ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );

    // 1. Ensure user other5@slushie.com exists with password 'OtherTeamSlushie!'
    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute(['other5@slushie.com']);
    $otherId = $stmt->fetchColumn();

    $otherHash = password_hash('OtherTeamSlushie!', PASSWORD_BCRYPT);
    if (!$otherId) {
        $stmt = $pdo->prepare('INSERT INTO users (username, password) VALUES (?, ?)');
        $stmt->execute(['other5@slushie.com', $otherHash]);
        $otherId = (int) $pdo->lastInsertId();
    } else {
        $otherId = (int) $otherId;
        $stmt = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
        $stmt->execute([$otherHash, $otherId]);
    }

    // Clean existing subscriptions for other5
    $stmt = $pdo->prepare('DELETE FROM subscriptions WHERE user_id = ?');
    $stmt->execute([$otherId]);

    // 2. Ensure user bob exists with password 'secretpassword'
    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute(['bob']);
    $bobId = $stmt->fetchColumn();

    $bobHash = password_hash('secretpassword', PASSWORD_BCRYPT);
    if (!$bobId) {
        $stmt = $pdo->prepare('INSERT INTO users (username, password) VALUES (?, ?)');
        $stmt->execute(['bob', $bobHash]);
        $bobId = (int) $pdo->lastInsertId();
    } else {
        $bobId = (int) $bobId;
        $stmt = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
        $stmt->execute([$bobHash, $bobId]);
    }

    // Clean existing subscriptions for bob
    $stmt = $pdo->prepare('DELETE FROM subscriptions WHERE user_id = ?');
    $stmt->execute([$bobId]);

    // Delete any conflicting subscriptions with IDs 1 to 5
    $stmt = $pdo->prepare('DELETE FROM subscriptions WHERE id IN (1, 2, 3, 4, 5)');
    $stmt->execute();

    // Insert User 2 (other5@slushie.com) subscription: Hulu (id: 1)
    $stmt = $pdo->prepare(
        'INSERT INTO subscriptions (id, user_id, name, amount, billing_period, start_date) ' .
        'VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([1, $otherId, 'Hulu', 7.99, 'Monthly', '2026-05-12']);

    // Insert User 1 (bob) subscriptions: Gym (id: 4), Spotify (id: 2), Amazon Prime (id: 3), Netflix (id: 5)
    $bobSubs = [
        [4, 'Gym', 25.00, 'weekly', '2026-09-01'],
        [2, 'Spotify', 9.99, 'monthly', '2026-01-12'],
        [3, 'Amazon Prime', 139.00, 'yearly', '2025-10-12'],
        [5, 'Netflix', 15.99, 'monthly', '2026-06-12'],
    ];

    foreach ($bobSubs as [$id, $name, $cost, $freq, $start]) {
        $stmt->execute([$id, $bobId, $name, $cost, $freq, $start]);
    }

    // 3. Ensure test5@slushie.com subscriptions remain intact with IDs 11, 12, 13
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
                'INSERT INTO subscriptions (id, user_id, name, amount, billing_period, start_date) ' .
                'VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$id, $test5Id, $name, $cost, $freq, $start]);
        }
    }
}

function seed_bob_inline(PDO $pdo): void
{
    seed_remove_subscriptions($pdo);
}

header('Content-Type: text/plain; charset=utf-8');

try {
    $pdo = db();
    echo "=== SLUSHIE SEED RUNNER ===\n\n";

    echo "1. Applying db/schema.sql...\n";
    run_sql_file($pdo, __DIR__ . '/schema.sql');
    echo "   -> Schema updated successfully.\n\n";

    echo "2. Applying db/seed.sql (overviewdev, edgesdev, emptydev, budgetdev)...\n";
    run_sql_file($pdo, __DIR__ . '/seed.sql');
    echo "   -> Overview and Budget fixtures seeded.\n\n";

    echo "3. Applying db/seed-goals.sql (goalterm1, goalterm1u)...\n";
    run_sql_file($pdo, __DIR__ . '/seed-goals.sql');
    echo "   -> Goals fixtures seeded.\n\n";

    echo "4. Applying db/seed-subscriptions.sql (test5, other5, empty5)...\n";
    run_sql_file($pdo, __DIR__ . '/seed-subscriptions.sql');
    echo "   -> Subscriptions fixtures seeded (with start_date).\n\n";

    echo "5. Seeding bob and subscriptions fixtures...\n";
    seed_remove_subscriptions($pdo);
    echo "   -> Subscriptions fixtures seeded successfully.\n\n";

    echo "====================================================\n";
    echo "ALL SEEDS COMPLETED SUCCESSFULLY!\n";
    echo "====================================================\n";

} catch (Throwable $e) {
    http_response_code(500);
    echo "Error running seeds: " . $e->getMessage() . "\n";
}
