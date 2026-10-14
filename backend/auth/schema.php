<?php
declare(strict_types=1);

require_once __DIR__ . '/../currency-schema.php';

function auth_ensure_users_table(PDO $connection): void
{
    $connection->exec(
        'CREATE TABLE IF NOT EXISTS users (' .
        'id INT AUTO_INCREMENT PRIMARY KEY, ' .
        'username VARCHAR(255) NOT NULL UNIQUE, ' .
        'password VARCHAR(255) NOT NULL, ' .
        "currency VARCHAR(8) NOT NULL DEFAULT 'USD', " .
        'created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP' .
        ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    currency_ensure_column($connection, 'users');
}