<?php
declare(strict_types=1);

// Run against the database in config.php: php db/migrate-currency.php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Access denied.');
}

require_once __DIR__ . '/../backend/currency-schema.php';

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        require_once __DIR__ . '/../backend/db.php';
        echo json_encode(currency_migrate(db()), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
    } catch (Throwable $error) {
        fwrite(STDERR, 'Currency migration failed: ' . $error->getMessage() . PHP_EOL);
        exit(1);
    }
}
