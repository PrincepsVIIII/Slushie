<?php
/**
 * Slushie - Budget adjustment API (Card #281).
 *
 * GET only. Thin entry point in the same style as the other api/*.php files:
 * it validates the method, then hands off to the backend handler. Called as a
 * real file (no URL routing, since aptitude cannot route).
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

require_once __DIR__ . '/../backend/budget_adjustment.php';
budget_adjustment_handle_request();
