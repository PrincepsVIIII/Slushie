<?php
declare(strict_types=1);

require_once __DIR__ . '/auth/csrf.php';

/** Light/dark mode is independent of the accent color stored in users.theme. */
const MODE_DEFAULT = 'dark';
const MODE_VALUES = ['light', 'dark'];

/** Validate without normalizing or coercing a client's selection. */
function mode_validate(mixed $mode): string
{
    if (!is_string($mode) || !in_array($mode, MODE_VALUES, true)) {
        throw new InvalidArgumentException('Mode must be "light" or "dark".');
    }
    return $mode;
}

/** A missing row uses dark mode without saving a preference. */
function mode_get_user_mode(PDO $connection, int $userId): string
{
    if ($userId < 1) {
        throw new InvalidArgumentException('A valid user ID is required.');
    }

    $query = $connection->prepare('SELECT mode FROM user_mode_preferences WHERE user_id = ?');
    $query->execute([$userId]);
    $stored = $query->fetchColumn();
    if ($stored === false) {
        return MODE_DEFAULT;
    }
    if (!is_string($stored) || !in_array($stored, MODE_VALUES, true)) {
        throw new RuntimeException('Stored mode preference is invalid.');
    }
    return $stored;
}

/** Atomically insert or update one account's mode, leaving its accent color alone. */
function mode_set_user_mode(PDO $connection, int $userId, mixed $mode): string
{
    if ($userId < 1) {
        throw new InvalidArgumentException('A valid user ID is required.');
    }
    $mode = mode_validate($mode);

    $query = $connection->prepare(
        'INSERT INTO user_mode_preferences (user_id, mode) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE mode = ?'
    );
    $query->execute([$userId, $mode, $mode]);
    return $mode;
}

function mode_json(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}

/** Validate requests before opening storage; ownership comes only from the session. */
function mode_handle_request(string $method): never
{
    if (!in_array($method, ['GET', 'PATCH'], true)) {
        header('Allow: GET, PATCH');
        mode_json(['error' => 'Method not allowed.'], 405);
    }
    $userId = auth_user_id();
    if ($userId === null) {
        mode_json(['error' => 'Authentication required.'], 401);
    }

    $mode = null;
    if ($method === 'PATCH') {
        if (!auth_csrf_valid_request()) {
            mode_json(['error' => 'Invalid CSRF token.'], 403);
        }
        if (!preg_match('~^application/json(?:\s*;|$)~i', trim($_SERVER['CONTENT_TYPE'] ?? ''))) {
            mode_json(['error' => 'Content-Type must be application/json.'], 415);
        }
        try {
            $input = json_decode((string) file_get_contents('php://input'), false, 512, JSON_THROW_ON_ERROR);
            if (!$input instanceof stdClass) {
                throw new InvalidArgumentException('Request body must be a JSON object.');
            }
            if (array_keys(get_object_vars($input)) !== ['mode']) {
                throw new InvalidArgumentException('Request body must contain mode only.');
            }
            $mode = mode_validate($input->mode);
        } catch (JsonException $error) {
            mode_json(['error' => 'Request body must be a JSON object.'], 400);
        } catch (InvalidArgumentException $error) {
            mode_json(['error' => $error->getMessage()], 400);
        }
    }

    try {
        require_once __DIR__ . '/db.php';
        $connection = db();
        $mode = $method === 'PATCH'
            ? mode_set_user_mode($connection, $userId, $mode)
            : mode_get_user_mode($connection, $userId);
        mode_json(['mode' => $mode]);
    } catch (Throwable $error) {
        error_log('Slushie mode error: ' . $error->getMessage());
        mode_json(['error' => 'Mode is temporarily unavailable.'], 503);
    }
}
