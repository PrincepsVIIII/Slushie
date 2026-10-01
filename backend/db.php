<?php
/**
 * ============================================================================
 * Database Connection Module (backend/db.php)
 * ============================================================================
 * 
 * This file establishes a secure connection to the database using PHP Data 
 * Objects (PDO).
 * 
 * WHY PDO?
 * PDO is a robust, lightweight database abstraction layer built into PHP.
 * It provides two major security and architectural benefits:
 * 1. Native Prepared Statements: It supports parameterized queries, which
 *    is the single most effective defense against SQL Injection attacks.
 * 2. Driver Flexibility: It supports MySQL, PostgreSQL, SQLite, etc. using
 *    the exact same API, making code portable and easily testable.
 */

// If a PDO connection was already created or injected (e.g., by a unit test harness),
// reuse that connection rather than opening a new one.
if (isset($pdo) && $pdo instanceof PDO) {
    return $pdo;
}

// ----------------------------------------------------------------------------
// Database Configuration Settings
// ----------------------------------------------------------------------------
// We check environment variables first. This allows deployment configurations,
// Docker containers, or CI/CD test runners to supply credentials securely
// without modifying source code. If no environment variables are set, we fall
// back to standard local development defaults.
$dbHost = getenv('DB_HOST') ?: 'localhost';
$dbPort = getenv('DB_PORT') ?: '3306';
$dbName = getenv('DB_NAME') ?: (getenv('DB_DATABASE') ?: 'cse442_2026_fall_team_q_db');
$dbUser = getenv('DB_USER') ?: (getenv('DB_USERNAME') ?: 'awgarofa');
$dbPass = getenv('DB_PASS') !== false ? getenv('DB_PASS') : (getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : '50501788');

// Driver configuration: allow explicit SQLite mode or automatic SQLite fallback
$dbDriver = getenv('DB_DRIVER') ?: '';
$sqlitePath = getenv('DB_PATH') ?: __DIR__ . '/database.sqlite';

$pdo = null;

// ----------------------------------------------------------------------------
// Security & Error Handling Options for PDO
// ----------------------------------------------------------------------------
// WHY THESE OPTIONS?
// 1. PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
//    By default, PDO can fail silently. Throwing exceptions forces database
//    errors to be caught immediately, preventing subtle bugs and partial data writes.
// 2. PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
//    Returns database rows as clean associative arrays (e.g., $row['username']),
//    which improves code readability and eliminates numeric index confusion.
// 3. PDO::ATTR_EMULATE_PREPARES => false
//    CRITICAL SECURITY SETTING: Disables PDO's internal emulation of prepared
//    statements and forces the underlying database engine to prepare and execute
//    the queries natively. This ensures strict type separation between SQL code
//    and user data.
$pdoOptions = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

// ----------------------------------------------------------------------------
// Establish Database Connection
// ----------------------------------------------------------------------------
if (strtolower($dbDriver) === 'sqlite') {
    // Explicit SQLite connection
    $pdo = new PDO("sqlite:{$sqlitePath}", null, null, $pdoOptions);
} else {
    try {
        // Attempt MySQL connection
        $dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4";
        $pdo = new PDO($dsn, $dbUser, $dbPass, $pdoOptions);
    } catch (PDOException $e) {
        // Fallback for offline testing or environments without an active MySQL daemon:
        // Automatically switch to SQLite so that account creation and validation
        // can be tested without crashing the entire script.
        $pdo = new PDO("sqlite:{$sqlitePath}", null, null, $pdoOptions);
    }
}

// ----------------------------------------------------------------------------
// Schema Initialization: Ensure the 'users' Table Exists
// ----------------------------------------------------------------------------
// Automatically create the users table if it does not already exist.
// This prevents "Table doesn't exist" errors during initial setup or tests.
$currentDriver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

if ($currentDriver === 'sqlite') {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            password TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )
    ");
} else {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(255) NOT NULL UNIQUE,
            password VARCHAR(255) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

return $pdo;
