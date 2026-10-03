<?php
declare(strict_types=1);

// Send /api/* requests to this file from the web server.
$routes = [
    '/api/login' => ['POST', 'auth_handle_login'],
    '/api/signup' => ['POST', static function (): void {
        require __DIR__ . '/../backend/auth/signup.php';
    }],
    '/api/session' => ['GET', 'auth_handle_session'],
    '/api/logout' => ['POST', 'auth_handle_logout'],
];

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
// The deployed app may live below a URL prefix (for example,
// /CSE442/2026-Fall/cse-442q). Match the API path within that prefix.
$apiPosition = is_string($path) ? strrpos($path, '/api/') : false;
$apiPath = $apiPosition !== false ? substr($path, $apiPosition) : null;
$route = $apiPath !== null ? ($routes[$apiPath] ?? null) : null;
if ($route === null) {
    http_response_code(404);
    exit;
}

[$allowedMethod, $handler] = $route;
if (($_SERVER['REQUEST_METHOD'] ?? '') !== $allowedMethod) {
    header('Allow: ' . $allowedMethod);
    http_response_code(405);
    exit;
}

require_once __DIR__ . '/../backend/auth/session.php';
require_once __DIR__ . '/../backend/auth/login.php';
require_once __DIR__ . '/../backend/auth/logout.php';
$handler();
