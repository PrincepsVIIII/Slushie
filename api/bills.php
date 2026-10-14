<?php
declare(strict_types=1);

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST', 'PATCH', 'DELETE'], true)) {
    header('Allow: GET, POST, PATCH, DELETE');
    http_response_code(405);
    exit;
}

require_once __DIR__ . '/../backend/bills.php';
bills_handle_request($method);
