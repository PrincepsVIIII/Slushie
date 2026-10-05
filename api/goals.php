<?php
declare(strict_types=1);

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST', 'PATCH'], true)) {
    header('Allow: GET, POST, PATCH');
    http_response_code(405);
    exit;
}

require_once __DIR__ . '/../backend/goals.php';
goals_handle_request($method);
