<?php
declare(strict_types=1);

require_once __DIR__ . '/../db.php';

$checks = 0;
$failures = [];
$connection = null;
$testUsername = null;

function check_result(bool $condition, string $message): void
{
    global $checks, $failures;
    $checks++;
    if ($condition) {
        echo "PASS: {$message}\n";
    } else {
        $failures[] = $message;
        echo "FAIL: {$message}\n";
    }
}

function response_header(array $headers, string $name): ?string
{
    foreach ($headers as $header) {
        if (stripos($header, $name . ':') === 0) {
            return trim(substr($header, strlen($name) + 1));
        }
    }
    return null;
}

function request(string $method, string $url, array $form = [], ?string $cookie = null): array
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
    $headers = $http_response_header ?? [];
    if ($body === false) {
        throw new RuntimeException("No HTTP response from {$url}.");
    }
    if (!preg_match('/\s(\d{3})(?:\s|$)/', $headers[0] ?? '', $statusMatches)) {
        throw new RuntimeException("Could not read the HTTP status for {$url}.");
    }

    $sessionCookie = null;
    $setCookie = response_header($headers, 'Set-Cookie');
    if ($setCookie !== null && preg_match('/^PHPSESSID=([^;]*)/', $setCookie, $cookieMatches)) {
        $sessionCookie = rawurldecode($cookieMatches[1]);
    }

    return [
        'status' => (int) $statusMatches[1],
        'headers' => $headers,
        'location' => response_header($headers, 'Location'),
        'cookie' => $sessionCookie,
        'body' => $body,
    ];
}

function require_condition(bool $condition, string $message): void
{
    check_result($condition, $message);
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

try {
    if (getenv('SLUSHIE_TEST_ALLOW_DB_WRITES') !== '1') {
        throw new RuntimeException(
            'Set SLUSHIE_TEST_ALLOW_DB_WRITES=1 in the PHP CLI process environment to enable test account creation.'
        );
    }

    $baseUrl = rtrim((string) getenv('SLUSHIE_TEST_BASE_URL'), '/');
    $urlParts = parse_url($baseUrl);
    $allowedHosts = ['localhost', '127.0.0.1', '::1'];
    if (
        !is_array($urlParts)
        || !in_array($urlParts['scheme'] ?? '', ['http', 'https'], true)
        || !in_array($urlParts['host'] ?? '', $allowedHosts, true)
    ) {
        throw new RuntimeException('SLUSHIE_TEST_BASE_URL must use HTTP(S) and point to a loopback host.');
    }

    $expectedDatabase = (string) getenv('SLUSHIE_TEST_DB_NAME');
    if (!preg_match('/(?:^|_)test(?:_|$)/i', $expectedDatabase)) {
        throw new RuntimeException('SLUSHIE_TEST_DB_NAME must identify a dedicated test database.');
    }

    $connection = db();
    $actualDatabase = (string) $connection->query('SELECT DATABASE()')->fetchColumn();
    if ($actualDatabase !== $expectedDatabase) {
        throw new RuntimeException('SLUSHIE_TEST_DB_NAME must match the configured disposable database.');
    }

    $password = 'TestPassword2026!';
    $signupUrl = $baseUrl . '/api/signup';
    $loginUrl = $baseUrl . '/api/login';
    $sessionUrl = $baseUrl . '/api/session';

    $wrongMethod = request('GET', $signupUrl);
    check_result($wrongMethod['status'] === 405, 'signup rejects GET requests');

    $anonymousSession = request('GET', $sessionUrl);
    require_condition(
        $anonymousSession['status'] === 401,
        sprintf(
            'session endpoint rejects unauthenticated requests (got HTTP %d: %s)',
            $anonymousSession['status'],
            trim($anonymousSession['body'])
        )
    );
    require_condition(is_string($anonymousSession['cookie']) && $anonymousSession['cookie'] !== '', 'anonymous session receives a session cookie');

    $testUsername = 'backendtest_' . bin2hex(random_bytes(8));
    $invalidSignup = request('POST', $signupUrl, [
        'username' => $testUsername,
        'password' => $password,
        'confirm_password' => 'DifferentPassword2026!',
    ], $anonymousSession['cookie']);
    check_result($invalidSignup['status'] === 400, 'signup rejects mismatched password confirmation');
    $invalidSignupData = json_decode($invalidSignup['body'], true);
    check_result(is_array($invalidSignupData) && ($invalidSignupData['success'] ?? null) === false, 'invalid signup returns a structured failure');

    $signup = request('POST', $signupUrl, [
        'username' => '  ' . strtoupper($testUsername) . '  ',
        'password' => $password,
        'confirm_password' => $password,
    ], $anonymousSession['cookie']);
    require_condition(
        $signup['status'] === 200,
        sprintf('signup accepts valid credentials (got HTTP %d: %s)', $signup['status'], trim($signup['body']))
    );
    $signupData = json_decode($signup['body'], true);
    require_condition(
        is_array($signupData) && ($signupData['success'] ?? null) === true,
        sprintf('signup returns a successful result (got HTTP %d: %s)', $signup['status'], trim($signup['body']))
    );
    require_condition(($signupData['username'] ?? null) === $testUsername, 'signup trims and normalizes the username');
    require_condition(is_string($signup['cookie']) && $signup['cookie'] !== $anonymousSession['cookie'], 'signup regenerates the session ID');

    $userQuery = $connection->prepare('SELECT id, username, password FROM users WHERE username = :username');
    $userQuery->execute(['username' => $testUsername]);
    $user = $userQuery->fetch();
    require_condition(is_array($user), 'signup persists a user row');
    check_result(strlen($user['password']) >= 60 && str_starts_with($user['password'], '$2y$'), 'signup stores a bcrypt hash rather than plaintext');
    check_result(password_verify($password, $user['password']), 'stored password hash verifies against the submitted password');

    $duplicateSession = request('GET', $sessionUrl);
    require_condition($duplicateSession['status'] === 401 && is_string($duplicateSession['cookie']), 'duplicate signup test starts unauthenticated');
    $duplicateSignup = request('POST', $signupUrl, [
        'username' => strtoupper($testUsername),
        'password' => $password,
        'confirm_password' => $password,
    ], $duplicateSession['cookie']);
    check_result($duplicateSignup['status'] === 400, 'signup rejects a case-insensitive duplicate username');

    $loginSession = request('GET', $sessionUrl);
    require_condition($loginSession['status'] === 401 && is_string($loginSession['cookie']), 'login test starts with a fresh anonymous session');
    $login = request('POST', $loginUrl, [
        'username' => $testUsername,
        'password' => $password,
    ], $loginSession['cookie']);
    require_condition($login['status'] === 303 && $login['location'] === '/overview.php', 'login accepts the correct password and redirects to Overview');
    require_condition(is_string($login['cookie']) && $login['cookie'] !== $loginSession['cookie'], 'login regenerates the session ID');

    $authenticatedSession = request('GET', $sessionUrl, [], $login['cookie']);
    $sessionData = json_decode($authenticatedSession['body'], true);
    check_result($authenticatedSession['status'] === 200 && ($sessionData['authenticated'] ?? false) === true, 'successful login establishes an authenticated session');

    $wrongPassword = request('POST', $loginUrl, [
        'username' => $testUsername,
        'password' => $password . ' ',
    ]);
    $unknownUser = request('POST', $loginUrl, [
        'username' => 'nosuch_' . bin2hex(random_bytes(6)),
        'password' => $password,
    ]);
    check_result($wrongPassword['status'] === 303 && $unknownUser['status'] === 303, 'wrong password and unknown username have the same status');
    check_result($wrongPassword['location'] === '/login.php' && $unknownUser['location'] === '/login.php', 'wrong password and unknown username use the same redirect');

    $injection = request('POST', $loginUrl, [
        'username' => "' OR '1'='1",
        'password' => "' OR '1'='1",
    ]);
    check_result($injection['status'] === 303 && $injection['location'] === '/login.php', 'SQL injection-shaped login input is rejected normally');
} catch (Throwable $error) {
    $failures[] = 'Test stopped: ' . $error->getMessage();
    fwrite(STDERR, 'ERROR: ' . $error->getMessage() . "\n");
} finally {
    if ($connection instanceof PDO && is_string($testUsername)) {
        try {
            $tableExists = $connection->prepare(
                'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :table'
            );
            $tableExists->execute(['table' => 'users']);
            if ((int) $tableExists->fetchColumn() > 0) {
                $delete = $connection->prepare('DELETE FROM users WHERE username = :username');
                $delete->execute(['username' => $testUsername]);
            }
        } catch (Throwable $error) {
            $failures[] = 'Cleanup failed: ' . $error->getMessage();
            fwrite(STDERR, 'CLEANUP ERROR: ' . $error->getMessage() . "\n");
        }
    }
}

echo "{$checks} checks, " . count($failures) . " failure(s).\n";
exit($failures === [] ? 0 : 1);