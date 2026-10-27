<?php
declare(strict_types=1);

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit;
}

require_once __DIR__ . '/../backend/payday.php';
payday_handle_request($method);

