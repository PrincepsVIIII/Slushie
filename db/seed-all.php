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

function seed_bob_inline(PDO $pdo): void
{
    subscriptions_ensure_table($pdo);

    // Create or update user bob with password 'secretpassword'
    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute(['bob']);
    $bobId = $stmt->fetchColumn();

    $hash = password_hash('secretpassword', PASSWORD_BCRYPT);
    if (!$bobId) {
        $stmt = $pdo->prepare('INSERT INTO users (username, password) VALUES (?, ?)');
        $stmt->execute(['bob', $hash]);
        $bobId = (int) $pdo->lastInsertId();
    } else {
        $bobId = (int) $bobId;
        $stmt = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
        $stmt->execute([$hash, $bobId]);
    }

    // Clean existing subscriptions for bob
    $stmt = $pdo->prepare('DELETE FROM subscriptions WHERE user_id = ?');
    $stmt->execute([$bobId]);

    // Insert subscriptions with IDs 1 to 4
    $subs = [
        [1, 'Netflix', 15.99, 'monthly', '2026-06-12'],
        [2, 'Spotify', 9.99, 'monthly', '2026-01-12'],
        [3, 'Amazon Prime', 139.00, 'yearly', '2025-10-12'],
        [4, 'Gym', 25.00, 'weekly', '2026-09-01'],
    ];

    foreach ($subs as [$id, $name, $cost, $freq, $start]) {
        $stmt = $pdo->prepare(
            'INSERT INTO subscriptions (id, user_id, name, amount, billing_period, start_date) ' .
            'VALUES (?, ?, ?, ?, ?, ?) ' .
            'ON DUPLICATE KEY UPDATE user_id=VALUES(user_id), name=VALUES(name), amount=VALUES(amount), billing_period=VALUES(billing_period), start_date=VALUES(start_date)'
        );
        $stmt->execute([$id, $bobId, $name, $cost, $freq, $start]);
    }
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

    echo "5. Seeding bob account (bob / secretpassword)...\n";
    seed_bob_inline($pdo);
    echo "   -> Bob fixtures seeded successfully.\n\n";

    echo "====================================================\n";
    echo "ALL SEEDS COMPLETED SUCCESSFULLY!\n";
    echo "====================================================\n\n";
    echo "Available Accounts & Passwords:\n";
    echo "- bob               : secretpassword\n";
    echo "- test5@slushie.com : TeamSlushie!\n";
    echo "- other5@slushie.com: OtherTeamSlushie!\n";
    echo "- empty5@slushie.com: EmptyTeamSlushie!\n";
    echo "- overviewdev       : Slushie2026!\n";
    echo "- edgesdev          : Slushie2026!\n";
    echo "- emptydev          : Slushie2026!\n";
    echo "- budgetdev         : Slushie2026!\n";
    echo "- budgetdev2        : Slushie2026!\n";
    echo "- goalterm1         : tester\n";
    echo "- goalterm1u        : tester\n";

} catch (Throwable $e) {
    http_response_code(500);
    echo "Error running seeds: " . $e->getMessage() . "\n";
}
