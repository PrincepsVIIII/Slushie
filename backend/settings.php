<?php
declare(strict_types=1);

require_once __DIR__ . '/auth/csrf.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/money.php';
require_once __DIR__ . '/benchmark.php';

function settings_reply(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$userId = auth_user_id();
if ($userId === null) {
    settings_reply(['error' => 'Authentication required.'], 401);
}
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'PATCH'], true)) {
    header('Allow: GET, PATCH');
    settings_reply(['error' => 'Method not allowed.'], 405);
}
try {
    $connection = db();
    money_user_currency($connection, $userId);
    if ($method === 'GET') {
        // Preserve the existing settings frontend contract with the shared token.
        settings_reply(money_context($connection, $userId) + [
            // #325: income range for the Peer Benchmark (null until the user picks one)
            'incomeRange' => benchmark_user_range($connection, $userId),
            'incomeRanges' => benchmark_income_ranges(),
            'csrfToken' => auth_csrf_token(),
        ]);
    }
    if (!auth_csrf_valid_request()) {
        settings_reply(['error' => 'Invalid settings CSRF token.'], 403);
    }
    if (!preg_match('~^application/json(?:\s*;|$)~i', trim($_SERVER['CONTENT_TYPE'] ?? ''))) {
        settings_reply(['error' => 'Content-Type must be application/json.'], 415);
    }
    $input = json_decode((string) file_get_contents('php://input'), false, 512, JSON_THROW_ON_ERROR);
    // #325: {"incomeRange": "..."} saves the Peer Benchmark income range
    if ($input instanceof stdClass && array_keys(get_object_vars($input)) === ['incomeRange']) {
        if (!benchmark_valid_range($input->incomeRange)) {
            settings_reply(['error' => 'Please choose a valid income range.'], 400);
        }
        benchmark_save_range($connection, $userId, $input->incomeRange);
        settings_reply(['incomeRange' => $input->incomeRange]);
    }
    if (!$input instanceof stdClass || array_keys(get_object_vars($input)) !== ['currency']
        || !is_string($input->currency)) {
        settings_reply(['error' => 'Request body must contain currency only.'], 400);
    }
    money_currency($input->currency);
    $query = $connection->prepare('UPDATE users SET currency = ? WHERE id = ?');
    $query->execute([$input->currency, $userId]);
    settings_reply(['currency' => $input->currency]);
} catch (JsonException | InvalidArgumentException $error) {
    settings_reply(['error' => $error instanceof JsonException ? 'Request body must be a JSON object.' : $error->getMessage()], 400);
} catch (Throwable $error) {
    error_log('Slushie settings error: ' . $error->getMessage());
    settings_reply(['error' => 'Settings are temporarily unavailable.'], 503);
}
