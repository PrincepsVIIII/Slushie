<?php
declare(strict_types=1);

if (php_sapi_name() !== 'cli' && !defined('SLUSHIE_INTERNAL_SUDO')) {
    http_response_code(403);
    exit('Access denied.');
}

require_once __DIR__ . '/../backend/db.php';
require_once __DIR__ . '/../backend/theme.php';
require_once __DIR__ . '/../backend/benchmark.php';
require_once __DIR__ . '/../backend/profile.php';
require_once __DIR__ . '/seed-data.php';

function db_seed_run(?PDO $pdo = null): array
{
    $pdo = $pdo ?? db();

    // Ensure schema tables exist without wiping non-seed user accounts
    run_sql_file($pdo, __DIR__ . '/schema.sql');
    currency_migrate($pdo);
    theme_ensure_column($pdo);
    benchmark_ensure_column($pdo);
    profile_ensure_schema($pdo);

    // Only reset (or add if they don't exist) seed accounts and data from the shared pool
    seed_database_pool($pdo);

    return [
        'success' => true,
        'action'  => 'db-seed',
        'message' => 'Database seeded successfully.',
    ];
}

if (php_sapi_name() === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    try {
        $res = db_seed_run();
        echo "=== SLUSHIE DB SEED ===\n";
        echo $res['message'] . "\n";
        exit(0);
    } catch (Throwable $e) {
        fwrite(STDERR, "Error seeding database: " . $e->getMessage() . "\n");
        exit(1);
    }
}
