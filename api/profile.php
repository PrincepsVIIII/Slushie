<?php
/**
 * Slushie - Profile Account Information API (backend endpoint).
 *
 * GET: Retrieves authenticated user's profile summary.
 * PATCH: Updates authenticated user's display username.
 */

declare(strict_types=1);

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'PATCH'], true)) {
    header('Allow: GET, PATCH');
    http_response_code(405);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}

require_once __DIR__ . '/../backend/profile.php';
profile_handle_request($method);
