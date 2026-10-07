<?php
declare(strict_types=1);

require_once __DIR__ . '/../backend/db.php';
require_once __DIR__ . '/../backend/subscriptions.php';

function seed_bob_subscriptions(?PDO $pdo = null): void
{
    $pdo = $pdo ?? db();
    subscriptions_ensure_table($pdo);

    // Create user bob if not exists
    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute(['bob']);
    $bobId = $stmt->fetchColumn();

    if (!$bobId) {
        $stmt = $pdo->prepare('INSERT INTO users (username, password) VALUES (?, ?)');
        $stmt->execute(['bob', password_hash('secretpassword', PASSWORD_BCRYPT)]);
        $bobId = (int) $pdo->lastInsertId();
    } else {
        $bobId = (int) $bobId;
        $stmt = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
        $stmt->execute([password_hash('secretpassword', PASSWORD_BCRYPT), $bobId]);
    }

    // Delete existing subscriptions for bob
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

if (basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    seed_bob_subscriptions();
    echo "Seeded bob subscriptions successfully.\n";
}

