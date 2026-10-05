<?php
declare(strict_types=1);

// only allows the form to send data here with POST
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if ($method !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}

// hands the request to the backend code that checks and saves it
require_once __DIR__ . '/../backend/transactions.php';
transactions_handle_create();
