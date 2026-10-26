<?php
declare(strict_types=1);

require_once __DIR__ . '/session.php';

/** One application-wide token for the session. Login/logout clear session data. */
function auth_csrf_token(): string
{
    auth_start_session();
    $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}

function auth_csrf_is_cross_site(): bool
{
    return ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site';
}

/** Check without issuing a token; clients without Fetch Metadata still need one. */
function auth_csrf_valid_request(): bool
{
    auth_start_session();
    $expected = $_SESSION['csrf_token'] ?? null;
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    return !auth_csrf_is_cross_site()
        && is_string($expected) && $expected !== ''
        && is_string($token) && hash_equals($expected, $token);
}

function auth_csrf_json(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_THROW_ON_ERROR);
    exit;
}

/** Authenticated token bootstrap; no database connection is needed. */
function auth_handle_csrf(string $method): never
{
    if ($method !== 'GET') {
        header('Allow: GET');
        auth_csrf_json(['error' => 'Method not allowed.'], 405);
    }
    if (auth_user_id() === null) {
        auth_csrf_json(['error' => 'Authentication required.'], 401);
    }
    if (auth_csrf_is_cross_site()) {
        auth_csrf_json(['error' => 'Invalid CSRF token.'], 403);
    }
    try {
        auth_csrf_json(['csrfToken' => auth_csrf_token()]);
    } catch (Throwable $error) {
        error_log('Slushie CSRF token error (' . get_class($error) . ').');
        auth_csrf_json(['error' => 'CSRF token is temporarily unavailable.'], 503);
    }
}
