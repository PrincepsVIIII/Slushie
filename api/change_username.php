<?php
/**
 * Slushie - Change username API (story: change username).
 *
 * POST only. Thin entry point in the same style as api/change_password.php:
 * it checks the method, then hands off to the backend handler. Called as a
 * real file (no URL routing, since aptitude cannot route).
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

require_once __DIR__ . '/../backend/change_username.php';
change_username_handle_request();
