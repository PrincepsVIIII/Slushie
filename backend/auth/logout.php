<?php
declare(strict_types=1);

require_once __DIR__ . '/session.php';

function auth_handle_logout(): void
{
    auth_start_session();
    $_SESSION = [];
    $cookie = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 42000,
        'path' => $cookie['path'],
        'domain' => $cookie['domain'],
        'secure' => $cookie['secure'],
        'httponly' => $cookie['httponly'],
        'samesite' => $cookie['samesite'] ?? 'Lax',
    ]);
    session_destroy();
    header('Location: ' . (getenv('SLUSHIE_LOGIN_PATH') ?: '/login.php'), true, 303);
    exit;
}
