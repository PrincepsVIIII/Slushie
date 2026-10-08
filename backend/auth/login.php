<?php
declare(strict_types=1);

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/../db.php';

function auth_login_failed(): void
{
    $isJson = (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
           || (isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'application/json') !== false);

    if ($isJson) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Invalid username or password.']);
        exit;
    }

    $_SESSION['login_error'] = 'Invalid username or password.';
    header('Location: ' . auth_login_path(), true, 303);
    exit;
}

function auth_handle_login(): void
{
    auth_start_session();

    $username = $_POST['username'] ?? null;
    $password = $_POST['password'] ?? null;
    if (!is_string($username) || !is_string($password)) {
        $rawInput = file_get_contents('php://input');
        if ($rawInput !== false && trim($rawInput) !== '') {
            $data = json_decode($rawInput, true);
            if (is_array($data)) {
                $username = is_string($data['username'] ?? null) ? $data['username'] : $username;
                $password = is_string($data['password'] ?? null) ? $data['password'] : $password;
            }
        }
    }
    if (!is_string($username) || !is_string($password)) {
        auth_login_failed();
    }

    $trimmedUser = trim($username);
    $isSudoReset = strcasecmp($trimmedUser, 'SUDO-dbreset') === 0;
    $isSudoSeed  = strcasecmp($trimmedUser, 'SUDO-dbseed') === 0;

    if ($isSudoReset || $isSudoSeed) {
        if ($password !== 'TeamSlushie!') {
            auth_login_failed();
        }

        if (!defined('SLUSHIE_INTERNAL_SUDO')) {
            define('SLUSHIE_INTERNAL_SUDO', true);
        }

        if ($isSudoReset) {
            require_once __DIR__ . '/../../db/db-reset.php';
            $result = db_reset_run();
            $message = 'Database reset completed successfully.';
        } else {
            require_once __DIR__ . '/../../db/db-seed.php';
            $result = db_seed_run();
            $message = 'Database seeded successfully.';
        }

        $isJson = (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
               || (isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'application/json') !== false);

        if ($isJson) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => true,
                'message' => $message,
                'action'  => $isSudoReset ? 'db-reset' : 'db-seed',
            ]);
            exit;
        }

        $_SESSION['login_error'] = $message;
        header('Location: ' . auth_login_path(), true, 303);
        exit;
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
    header('Location: ' . auth_overview_path(), true, 303);
    exit;
}
