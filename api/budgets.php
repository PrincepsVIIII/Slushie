<?php
declare(strict_types=1);

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET'], true)) {
    header('Allow: GET');
    http_response_code(405);
    exit;
}

// Parse username from REQUEST_URI if present (e.g. /api/{username}/budgets)
$requestUri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';
if (preg_match('#api/([^/]+)/budgets/?$#', $requestUri, $matches)) {
    if (!isset($_GET['username']) || $_GET['username'] === '') {
        $_GET['username'] = $matches[1];
    }
}

require_once __DIR__ . '/../backend/budgets.php';
budgets_handle_request($method);

