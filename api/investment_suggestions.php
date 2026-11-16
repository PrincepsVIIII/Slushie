<?php
/**
 * Slushie - Investment Suggestions API.
 *
 * GET /api/investment_suggestions.php
 * Thin entry point delegating to backend/investment_suggestions.php.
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

require_once __DIR__ . '/../backend/investment_suggestions.php';
investment_suggestions_handle_request();
