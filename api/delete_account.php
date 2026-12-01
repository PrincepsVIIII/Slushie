<?php
/**
 * Slushie - Delete account API.
 *
 * POST only. Thin entry point matching api/change_password.php:
 * validates the HTTP method, then delegates to backend/delete_account.php.
 */

declare(strict_types=1);

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}

require_once __DIR__ . '/../backend/delete_account.php';
delete_account_handle_request();
