<?php
declare(strict_types=1);

function db(): PDO
{
    static $connection = null;

    if ($connection instanceof PDO) {
        return $connection;
    }

    $host = getenv('DB_HOST') ?: (getenv('SLUSHIE_DB_HOST') ?: 'localhost');
    $port = getenv('DB_PORT') ?: '3306';
    $name = getenv('DB_NAME') ?: (getenv('DB_DATABASE') ?: (getenv('SLUSHIE_DB_NAME') ?: ''));
    $user = getenv('DB_USER') ?: (getenv('DB_USERNAME') ?: (getenv('SLUSHIE_DB_USER') ?: ''));
    $password = getenv('DB_PASSWORD');
    if ($password === false) {
        $password = getenv('DB_PASS');
    }
    if ($password === false) {
        $password = getenv('SLUSHIE_DB_PASSWORD');
    }

    if ($name === '' || $user === '' || $password === false) {
        throw new RuntimeException('Database configuration is incomplete.');
    }

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name);
    $connection = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $connection;
}

function db_ensure_users_table(PDO $connection): void
{
    $connection->exec(
        'CREATE TABLE IF NOT EXISTS users (' .
        'id INT AUTO_INCREMENT PRIMARY KEY, ' .
        'username VARCHAR(255) NOT NULL UNIQUE, ' .
        'password VARCHAR(255) NOT NULL, ' .
        'created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP' .
        ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
}
