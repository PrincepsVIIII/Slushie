<?php
declare(strict_types=1);

// Permanently configure these in PowerShell for your Windows user. Replace the
// values with the local test DB or dev server settings, then restart terminals
// and the PHP server. Add DB_PASSWORD the same way if your DB requires it.
// [Environment]::SetEnvironmentVariable('SLUSHIE_TEST_BASE_URL', 'http://127.0.0.1:8000', 'User')
// [Environment]::SetEnvironmentVariable('SLUSHIE_TEST_DB_NAME', 'slushie_test', 'User')
// [Environment]::SetEnvironmentVariable('DB_HOST', '127.0.0.1', 'User')
// [Environment]::SetEnvironmentVariable('DB_NAME', 'slushie_test', 'User')
// [Environment]::SetEnvironmentVariable('DB_USER', 'your_db_user', 'User')
// [Environment]::SetEnvironmentVariable('DB_PASSWORD', 'your_db_password', 'User')
// Linux Bash: append these exports to ~/.bashrc, then run `source ~/.bashrc`.
// export SLUSHIE_TEST_BASE_URL='http://127.0.0.1:8000'
// export SLUSHIE_TEST_DB_NAME='slushie_test'
// export DB_HOST='127.0.0.1'
// export DB_NAME='slushie_test'
// export DB_USER='your_db_user'
// export DB_PASSWORD='your_db_password'

require_once __DIR__ . '/../db.php';

$checks = 0;
$failures = [];
$connection = null;
$createdUserId = null;

function task_224_check(bool $condition, string $message): void
{
    global $checks, $failures;
    $checks++;
    echo ($condition ? 'PASS: ' : 'FAIL: ') . $message . "\n";
    if (!$condition) {
        $failures[] = $message;
    }
}

function task_224_header(array $headers, string $name): ?string
{
    foreach ($headers as $header) {
        if (stripos($header, $name . ':') === 0) {
            return trim(substr($header, strlen($name) + 1));
        }
    }
    return null;
}

function task_224_request(string $method, string $url, array $form = [], ?string $cookie = null): array
{
    $headers = ['Accept: application/json'];
    if ($method === 'POST') {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
    }
    if ($cookie !== null) {
        $headers[] = 'Cookie: PHPSESSID=' . $cookie;
    }

    $options = [
        'method' => $method,
        'header' => implode("\r\n", $headers),
        'ignore_errors' => true,
        'follow_location' => 0,
        'timeout' => 10,
    ];
    if ($method === 'POST') {
        $options['content'] = http_build_query($form);
    }

    $context = stream_context_create(['http' => $options]);
    $body = @file_get_contents($url, false, $context);
    $responseHeaders = $http_response_header ?? [];
    if ($body === false || !preg_match('/\s(\d{3})(?:\s|$)/', $responseHeaders[0] ?? '', $matches)) {
        throw new RuntimeException("No valid HTTP response from {$url}.");
    }

    $sessionCookie = null;
    foreach ($responseHeaders as $header) {
        if (
            stripos($header, 'Set-Cookie:') === 0
            && preg_match(
                '/^PHPSESSID=([^;]*)/i',
                trim(substr($header, strlen('Set-Cookie:'))),
                $cookieMatches
            )
        ) {
            $sessionCookie = rawurldecode($cookieMatches[1]);
            break;
        }
    }

    return [
        'method' => $method,
        'url' => $url,
        'status' => (int) $matches[1],
        'headers' => $responseHeaders,
        'location' => task_224_header($responseHeaders, 'Location'),
        'cookie' => $sessionCookie,
        'body' => $body,
    ];
}

function task_224_failed_login(array $response, string $loginPath): bool
{
    return $response['status'] === 303 && $response['location'] === $loginPath;
}

try {
    $baseUrl = rtrim((string) getenv('SLUSHIE_TEST_BASE_URL'), '/');
    $urlParts = parse_url($baseUrl);
    if (
        !is_array($urlParts)
        || !in_array($urlParts['scheme'] ?? '', ['http', 'https'], true)
        || !isset($urlParts['host'])
        || isset($urlParts['user'])
        || isset($urlParts['pass'])
        || isset($urlParts['query'])
        || isset($urlParts['fragment'])
    ) {
        throw new RuntimeException('Set SLUSHIE_TEST_BASE_URL to the backend origin without credentials, query, or fragment.');
    }

    $expectedDatabase = (string) getenv('SLUSHIE_TEST_DB_NAME');
    if ($expectedDatabase === '') {
        throw new RuntimeException('Set SLUSHIE_TEST_DB_NAME to the database used by the backend.');
    }

    $connection = db();
    $actualDatabase = (string) $connection->query('SELECT DATABASE()')->fetchColumn();
    if ($actualDatabase !== $expectedDatabase) {
        throw new RuntimeException(
            "Configured database '{$actualDatabase}' does not match SLUSHIE_TEST_DB_NAME '{$expectedDatabase}'."
        );
    }

    $username = 'securedev';
    $password = 'Slushie2026!';
    $loginPath = getenv('SLUSHIE_LOGIN_PATH') ?: '/login.php';
    $overviewPath = getenv('SLUSHIE_OVERVIEW_PATH') ?: '/overview.php';
    $signupUrl = $baseUrl . '/api/signup';
    $loginUrl = $baseUrl . '/api/login';
    $sessionUrl = $baseUrl . '/api/session';
    $logoutUrl = $baseUrl . '/api/logout';

    // Create securedev through signup only when it does not already exist.
    $userQuery = $connection->prepare('SELECT id, username, password FROM users WHERE username = :username');
    $userQuery->execute(['username' => $username]);
    $user = $userQuery->fetch();
    if (!is_array($user)) {
        $signup = task_224_request('POST', $signupUrl, [
            'username' => $username,
            'password' => $password,
            'confirm_password' => $password,
        ]);
        $signupData = json_decode($signup['body'], true);
        if ($signup['status'] === 200 && is_array($signupData) && ($signupData['success'] ?? false) === true) {
            $userQuery->execute(['username' => $username]);
            $user = $userQuery->fetch();
            if (
                is_array($user)
                && (int) ($user['id'] ?? 0) === (int) ($signupData['user_id'] ?? 0)
                && (int) ($user['id'] ?? 0) > 0
            ) {
                $createdUserId = (int) $user['id'];
            }
        } else {
            $userQuery->execute(['username' => $username]);
            $user = $userQuery->fetch();
        }
    }

    task_224_check(is_array($user), 'securedev exists after signup or was already present');



    // ===========================================================================
    // TESTS
    // ===========================================================================


    
    // Test 1, step 1: read securedev's stored hash and check its format.
    if (!is_array($user) || !is_string($user['password'] ?? null)) {
        throw new RuntimeException('Cannot continue without the securedev password hash.');
    }

    $storedHash = $user['password'];
    task_224_check(
        $storedHash !== $password
            && strlen($storedHash) >= 60
            && str_starts_with($storedHash, '$2y$')
            && password_verify($password, $storedHash),
        'securedev password is a valid bcrypt hash of at least 60 characters for the test password'
    );

    // Test 1, step 2: confirm the plaintext password is absent from the users table.
    $plaintextCount = $connection->prepare('SELECT COUNT(*) FROM users WHERE password = :password');
    $plaintextCount->execute(['password' => $password]);
    task_224_check((int) $plaintextCount->fetchColumn() === 0, 'no user password is stored as the plaintext password');

    // Test 1, steps 3-5: reject the hash and password with a trailing space; accept the correct password.
    $hashLogin = task_224_request('POST', $loginUrl, [
        'username' => $username,
        'password' => $storedHash,
    ]);
    $spaceLogin = task_224_request('POST', $loginUrl, [
        'username' => $username,
        'password' => $password . ' ',
    ]);
    $validLogin = task_224_request('POST', $loginUrl, [
        'username' => $username,
        'password' => $password,
    ]);
    task_224_check(
        task_224_failed_login($hashLogin, $loginPath),
        'login rejects the stored hash submitted as a password'
    );
    task_224_check(
        task_224_failed_login($spaceLogin, $loginPath),
        'login rejects a password with a trailing space'
    );
    task_224_check(
        $validLogin['status'] === 303 && $validLogin['location'] === $overviewPath,
        'login accepts the correct password submitted in a POST body'
    );

    // Test 2, steps 1-2: reject injection inputs, including without an HTTP 500.
    $commentInjection = task_224_request('POST', $loginUrl, [
        'username' => "securedev' --",
        'password' => 'anything',
    ]);
    $orInjection = task_224_request('POST', $loginUrl, [
        'username' => "' OR '1'='1",
        'password' => "' OR '1'='1",
    ]);
    task_224_check(
        $commentInjection['status'] !== 500 && task_224_failed_login($commentInjection, $loginPath),
        "SQL-comment login input is rejected without an HTTP 500"
    );
    task_224_check(
        task_224_failed_login($orInjection, $loginPath),
        'OR-based SQL injection in both credentials is rejected'
    );

    // Test 2, steps 3-4: identical failure status and body prevent username enumeration.
    $wrongPassword = task_224_request('POST', $loginUrl, [
        'username' => $username,
        'password' => 'wrongpassword',
    ]);
    $unknownUser = task_224_request('POST', $loginUrl, [
        'username' => 'nosuchperson',
        'password' => 'wrongpassword',
    ]);
    task_224_check(
        $wrongPassword['status'] === $unknownUser['status']
            && $wrongPassword['body'] === $unknownUser['body'],
        'wrong-password and unknown-user responses have the same status and body'
    );

    // Test 3, step 6: GET is not accepted for login, so credentials must use POST.
    $loginMethodProbe = task_224_request('GET', $loginUrl);
    task_224_check(
        $loginMethodProbe['status'] === 405
            && $loginMethodProbe['method'] === 'GET'
            && parse_url($loginMethodProbe['url'], PHP_URL_QUERY) === null,
        'login endpoint rejects GET requests and requires POST'
    );

    // Test 3, step 1: request an anonymous session and record its PHPSESSID.
    $anonymous = task_224_request('GET', $sessionUrl);
    task_224_check($anonymous['status'] === 401, 'unauthenticated session request is rejected');
    $anonymousSessionId = $anonymous['cookie'];
    task_224_check(
        is_string($anonymousSessionId) && $anonymousSessionId !== '',
        'unauthenticated request records the PHPSESSID cookie'
    );

    // Test 3, steps 2-3: log in with the original session and record the rotated ID.
    $sessionLogin = task_224_request('POST', $loginUrl, [
        'username' => $username,
        'password' => $password,
    ], $anonymousSessionId);
    task_224_check(
        $sessionLogin['status'] === 303 && $sessionLogin['location'] === $overviewPath,
        'session-handling login succeeds'
    );
    task_224_check(
        $sessionLogin['method'] === 'POST'
            && parse_url($sessionLogin['url'], PHP_URL_QUERY) === null
            && !str_contains($sessionLogin['url'], $password),
        'login uses POST and does not put the password in the URL'
    );
    $authenticatedSessionId = $sessionLogin['cookie'];
    task_224_check(
        is_string($anonymousSessionId)
            && is_string($authenticatedSessionId)
            && $authenticatedSessionId !== ''
            && $authenticatedSessionId !== $anonymousSessionId,
        'login changes the session ID'
    );

    // Test 3, step 4: log out using the authenticated session ID.
    $logout = task_224_request('POST', $logoutUrl, [], $authenticatedSessionId);
    task_224_check(
        $logout['status'] === 303 && $logout['location'] === $loginPath,
        'logout succeeds for the authenticated session'
    );

    // Test 3, step 5: replay the old authenticated ID; /api/session must reject it.
    $replayedSession = task_224_request('GET', $sessionUrl, [], $authenticatedSessionId);
    task_224_check(
        $replayedSession['status'] === 401,
        'the session endpoint rejects a replay of the logged-out authenticated session'
    );
} catch (Throwable $error) {
    $failures[] = 'Test stopped: ' . $error->getMessage();
    fwrite(STDERR, 'ERROR: ' . $error->getMessage() . "\n");
} finally {
    if ($connection instanceof PDO && is_int($createdUserId)) {
        try {
            $delete = $connection->prepare(
                'DELETE FROM users WHERE id = :id AND username = :username'
            );
            $delete->execute(['id' => $createdUserId, 'username' => 'securedev']);
        } catch (Throwable $error) {
            $failures[] = 'Cleanup failed: ' . $error->getMessage();
            fwrite(STDERR, 'CLEANUP ERROR: ' . $error->getMessage() . "\n");
        }
    }
}

echo "{$checks} checks, " . count($failures) . " failure(s).\n";
exit($failures === [] ? 0 : 1);
