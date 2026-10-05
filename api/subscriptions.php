<?php
declare(strict_types=1);

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET'], true)) {
    header('Allow: GET');
    http_response_code(405);
    exit;
}

require_once __DIR__ . '/../backend/subscriptions.php';
subscriptions_handle_request($method);
