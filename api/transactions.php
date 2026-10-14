<?php
declare(strict_types=1);

// POST adds a manual purchase (#223/#234), GET lists and PATCH edits (#219), DELETE removes (#97)
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST', 'PATCH', 'DELETE'], true)) {
    header('Allow: GET, POST, PATCH, DELETE');
    http_response_code(405);
    exit;
}

// Local /api/{username}/transactions/{id} addresses fill these in through router.php
$path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
if (preg_match('#api/([^/]+)/transactions(?:/(\d+))?/?$#', $path, $matches)) {
    $_GET['username'] ??= $matches[1];
    if (($matches[2] ?? '') !== '') {
        $_GET['id'] ??= $matches[2];
    }
}

// hands the request to the backend code that checks and saves it
require_once __DIR__ . '/../backend/transactions.php';
if ($method === 'POST') {
    transactions_handle_create();
} else {
    transactions_handle_api($method);
}
