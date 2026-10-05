<?php
declare(strict_types=1);

require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/db.php';

// Handles subscription backend

function subscriptions_ensure_table(PDO $connection): void
{
    $connection->exec(
        'CREATE TABLE IF NOT EXISTS subscriptions (' .
        'id INT AUTO_INCREMENT PRIMARY KEY, ' .
        'user_id INT NOT NULL, ' .
        'name VARCHAR(255) NOT NULL, ' .
        'amount DECIMAL(10, 2) NOT NULL, ' .
        'billing_period VARCHAR(50) NOT NULL, ' .
        'created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, ' .
        'KEY idx_subscriptions_user (user_id), ' .
        'CONSTRAINT fk_subscriptions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE' .
        ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
}

function subscriptions_fetch_all(PDO $connection, int $userId): array
{
    subscriptions_ensure_table($connection);

    $stmt = $connection->prepare(
        'SELECT id, name, amount, billing_period FROM subscriptions WHERE user_id = :userId ORDER BY name ASC'
    );
    $stmt->execute(['userId' => $userId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $results = [];
    foreach ($rows as $row) {
        $amount = (float) $row['amount'];
        $results[] = [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'amount' => number_format($amount, 2, '.', ''),
            'amount_formatted' => '$' . number_format($amount, 2, '.', ''),
            'billing_period' => (string) $row['billing_period'],
        ];
    }
    return $results;
}

function subscriptions_json(mixed $data, int $status = 200): void
{
    http_response_code($status);
    if ($status !== 204) {
        echo json_encode($data, JSON_UNESCAPED_SLASHES);
    }
}

function subscriptions_handle_request(string $method): void
{
    $userId = auth_user_id();
    if ($userId === null) {
        subscriptions_json(['error' => 'Authentication required.'], 401);
        exit;
    }

    if ($method === 'GET') {
        try {
            $pdo = db();
            $subscriptions = subscriptions_fetch_all($pdo, $userId);
            subscriptions_json($subscriptions, 200);
        } catch (Throwable $e) {
            error_log('Subscriptions API error: ' . $e->getMessage());
            subscriptions_json(['error' => 'Database error.'], 500);
        }
        exit;
    }

    subscriptions_json(['error' => 'Method not allowed.'], 405);
    exit;
}
