<?php
declare(strict_types=1);

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST', 'PATCH', 'DELETE'], true)) {
    header('Allow: GET, POST, PATCH, DELETE');
    http_response_code(405);
    exit;
}

// Parse username and id from REQUEST_URI if present
$requestUri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';
if (preg_match('#api/([^/]+)/subscriptions(?:/([0-9]+))?/?$#', $requestUri, $matches)) {
    if (!isset($_GET['username']) || $_GET['username'] === '') {
        $_GET['username'] = $matches[1];
    }
    if (isset($matches[2]) && (!isset($_GET['id']) || $_GET['id'] === '')) {
        $_GET['id'] = $matches[2];
    }
}

require_once __DIR__ . '/../backend/subscriptions.php';
subscriptions_handle_request($method);
