<?php
declare(strict_types=1);

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/../db.php';

function auth_login_failed(): void
{
    $_SESSION['login_error'] = 'Invalid username or password.';
    header('Location: ' . (getenv('SLUSHIE_LOGIN_PATH') ?: '/login.php'), true, 303);
    exit;
}

function auth_handle_login(): void
{
    auth_start_session();

    $username = $_POST['username'] ?? null;
    $password = $_POST['password'] ?? null;
    if (!is_string($username) || !is_string($password)) {
        auth_login_failed();
    }

    $username = strtolower(trim($username));
    if ($username === '' || $password === '' || strlen($password) > 72) {
        auth_login_failed();
    }

    try {
        $query = db()->prepare('SELECT id, password FROM users WHERE LOWER(TRIM(username)) = :username LIMIT 1');
        $query->execute(['username' => $username]);
        $user = $query->fetch();
    } catch (Throwable $error) {
        error_log('Slushie login database error: ' . $error->getMessage());
        http_response_code(503);
        exit('Login is temporarily unavailable.');
    }

    // Do the same password check for unknown usernames to reduce timing differences.
    $storedHash = is_array($user) && is_string($user['password'] ?? null)
        ? $user['password']
        : '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi';
    $passwordMatches = password_verify($password, $storedHash);
    $userId = is_array($user) ? (int) ($user['id'] ?? 0) : 0;
    if (!$passwordMatches || $userId < 1) {
        auth_login_failed();
    }

    if (!session_regenerate_id(true)) {
        http_response_code(503);
        exit('Login is temporarily unavailable.');
    }
    $_SESSION = ['user_id' => $userId];
    header('Location: ' . (getenv('SLUSHIE_OVERVIEW_PATH') ?: '/overview.php'), true, 303);
    exit;
}

function auth_handle_signup(): void
{
    require __DIR__ . '/../signup.php';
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
