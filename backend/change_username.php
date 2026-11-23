<?php
/**
 * Slushie - Change username (backend, story: change username).
 *
 * Lets the logged-in user pick a new username after proving they know their
 * current password. The user is taken from the session only, never from the
 * request, and every query is a prepared statement, so one account can never
 * rename another.
 *
 * The new name is trimmed and lowercased, the same way signup and login treat
 * usernames, so the name that is saved is the name that logs in. A name is
 * taken if any other account already has it, ignoring capital letters and
 * extra spaces.
 *
 * Called by api/change_username.php (POST only). No routing: aptitude serves
 * the file directly.
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth/session.php';

// Same limit as signup (the users.username column is VARCHAR(255)).
const CHANGE_USERNAME_MAX_LEN = 255;

/**
 * Send one JSON body with the given status code.
 */
function change_username_respond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body);
}

/**
 * Handle one POST request. Body is JSON with new_username and
 * current_password. Always sets Content-Type and Cache-Control, and never
 * logs or echoes the password.
 */
function change_username_handle_request(): void
{
    // Start the session first: session_start() sends its own Cache-Control,
    // which would otherwise replace the no-store set below.
    auth_start_session();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    // Identity comes from the session only. This is an API, so no redirect.
    $userId = auth_user_id();
    if ($userId === null) {
        change_username_respond(401, ['error' => 'Not logged in.']);
        return;
    }

    // The body must be a JSON object with both keys as strings.
    $data = json_decode((string) file_get_contents('php://input'), true);
    $rawName = is_array($data) ? ($data['new_username'] ?? null) : null;
    $current = is_array($data) ? ($data['current_password'] ?? null) : null;
    if (!is_string($rawName) || !is_string($current)) {
        change_username_respond(400, ['error' => 'Invalid request.']);
        return;
    }

    // Same cleanup as signup and login: trim, then lowercase.
    $newName = strtolower(trim($rawName));
    if ($newName === '') {
        change_username_respond(400, ['error' => 'Username is required.']);
        return;
    }
    if (strlen($newName) > CHANGE_USERNAME_MAX_LEN) {
        change_username_respond(400, ['error' => 'Username must be ' . CHANGE_USERNAME_MAX_LEN . ' characters or fewer.']);
        return;
    }

    try {
        $stmt = db()->prepare('SELECT password FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $row = $stmt->fetch();
    } catch (Throwable $ex) {
        // Never leak the driver message; it carries the database name/user.
        error_log('Slushie change_username error: ' . $ex->getMessage());
        change_username_respond(500, ['error' => 'Something went wrong. Please try again.']);
        return;
    }

    // The session points at a user that no longer exists: treat as logged out.
    if (!is_array($row) || !is_string($row['password'] ?? null)) {
        change_username_respond(401, ['error' => 'Not logged in.']);
        return;
    }

    // bcrypt only reads 72 bytes; refuse longer input like login does.
    if ($current === '' || strlen($current) > 72 || !password_verify($current, $row['password'])) {
        change_username_respond(403, ['error' => 'Your current password is incorrect.']);
        return;
    }

    try {
        // Taken means someone else has it, ignoring capitals and spaces.
        $stmt = db()->prepare('SELECT id FROM users WHERE LOWER(TRIM(username)) = ? AND id <> ? LIMIT 1');
        $stmt->execute([$newName, $userId]);
        if ($stmt->fetch()) {
            change_username_respond(409, ['error' => 'That username is already taken.']);
            return;
        }

        $stmt = db()->prepare('UPDATE users SET username = ? WHERE id = ?');
        $stmt->execute([$newName, $userId]);
    } catch (PDOException $ex) {
        // Two people picking the same name at once: the UNIQUE key catches it.
        if ($ex->getCode() === '23000') {
            change_username_respond(409, ['error' => 'That username is already taken.']);
            return;
        }
        error_log('Slushie change_username error: ' . $ex->getMessage());
        change_username_respond(500, ['error' => 'Something went wrong. Please try again.']);
        return;
    } catch (Throwable $ex) {
        error_log('Slushie change_username error: ' . $ex->getMessage());
        change_username_respond(500, ['error' => 'Something went wrong. Please try again.']);
        return;
    }

    change_username_respond(200, [
        'success' => true,
        'username' => $newName,
        'message' => 'Your username was changed.',
    ]);
}
