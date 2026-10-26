<?php
/**
 * Slushie - Profile picture API (Card #279).
 *
 * GET returns the logged-in user's picture; POST (multipart/form-data, file
 * field "picture") saves or replaces it. Thin entry point in the same style as
 * the other api/*.php files: it validates the method, then hands off to the
 * backend handler. Called as a real file (no URL routing, since aptitude
 * cannot route).
 */

declare(strict_types=1);

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if ($method !== 'GET' && $method !== 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('Allow: GET, POST');
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}

require_once __DIR__ . '/../backend/profile_picture.php';
profile_picture_handle_request($method);
