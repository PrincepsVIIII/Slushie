<?php
/**
 * Slushie - No-spend streak API (user story #77, backend).
 *
 * GET only. Thin entry point in the same style as the other api/*.php files:
 * it checks the method, then hands off to backend/no_spend_streak.php.
 */

declare(strict_types=1);

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}

require_once __DIR__ . '/../backend/no_spend_streak.php';
no_spend_streak_handle_request();
