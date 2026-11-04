<?php
/**
 * Slushie - Change password API (Card #260, story #112).
 *
 * POST only. Thin entry point in the same style as the other api/*.php files:
 * it validates the method, then hands off to the backend handler. Called as a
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

require_once __DIR__ . '/../backend/change_password.php';
change_password_handle_request();
