<?php
declare(strict_types=1);

function auth_base_path(): string
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (!is_string($path)) {
        return '';
    }

    foreach (['/api/', '/frontend/', '/overview.php'] as $marker) {
        $position = strrpos($path, $marker);
        if ($position !== false) {
            return substr($path, 0, $position);
        }
    }

    return '';
}

function auth_login_path(): string
{
    return getenv('SLUSHIE_LOGIN_PATH') ?: auth_base_path() . '/frontend/login.php';
}

function auth_overview_path(): string
{
    return getenv('SLUSHIE_OVERVIEW_PATH') ?: auth_base_path() . '/overview.php';
}

function auth_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    $isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function auth_user_id(): ?int
{
    auth_start_session();
    $userId = $_SESSION['user_id'] ?? null;
    return is_int($userId) && $userId > 0 ? $userId : null;
}

function auth_require_login(): int
{
    $userId = auth_user_id();
    if ($userId === null) {
        header('Location: ' . auth_login_path(), true, 303);
        exit;
    }
    header('Cache-Control: no-store');
    return $userId;
}

function auth_handle_session(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $authenticated = auth_user_id() !== null;
    if (!$authenticated) {
        http_response_code(401);
    }
    echo json_encode(['authenticated' => $authenticated]);
}
