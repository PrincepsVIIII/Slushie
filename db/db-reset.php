<?php
declare(strict_types=1);

if (php_sapi_name() !== 'cli' && !defined('SLUSHIE_INTERNAL_SUDO')) {
    http_response_code(403);
    exit('Access denied.');
}

require_once __DIR__ . '/../backend/db.php';
require_once __DIR__ . '/seed-data.php';

function db_reset_run(?PDO $pdo = null): array
{
    $pdo = $pdo ?? db();

    // Full database reset: drop all tables to start completely fresh
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $tables = ['wishlist_items', 'profile_pictures', 'accounts', 'subscriptions', 'goal_contributions', 'goals', 'budgets', 'transactions', 'bills', 'users'];
    foreach ($tables as $t) {
        $pdo->exec("DROP TABLE IF EXISTS `{$t}`");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

    // Re-apply base schema
    run_sql_file($pdo, __DIR__ . '/schema.sql');

    // Populate all seed fixtures from the shared pool
    seed_database_pool($pdo);

    return [
        'success' => true,
        'action'  => 'db-reset',
        'message' => 'Database reset completed successfully.',
    ];
}

if (php_sapi_name() === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    try {
        $res = db_reset_run();
        echo "=== SLUSHIE DB RESET ===\n";
        echo $res['message'] . "\n";
        exit(0);
    } catch (Throwable $e) {
        fwrite(STDERR, "Error resetting database: " . $e->getMessage() . "\n");
        exit(1);
    }
}
