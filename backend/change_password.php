<?php
/**
 * Slushie - Change password (Card #260, backend, story #112).
 *
 * Lets the logged-in user replace their password after proving they know the
 * current one. The user is taken from the session only, never from the
 * request, and every query is a prepared statement scoped to that user's id,
 * so one account can never change another's password.
 *
 * The new-password rules and messages match backend/auth/signup.php (8 chars
 * minimum, 72 bytes maximum since bcrypt ignores anything past that).
 *
 * Called by api/change_password.php (POST only). No routing: aptitude serves
 * the file directly.
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth/session.php';

// Same limits as signup.
const CHANGE_PASSWORD_MIN_LEN = 8;
const CHANGE_PASSWORD_MAX_BYTES = 72;

/**
 * Send one JSON body with the given status code.
 */
function change_password_respond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body);
}

/**
 * Handle one POST request. Body is JSON with current_password, new_password
 * and confirm_password. Always sets Content-Type and Cache-Control, and never
 * logs or echoes any password.
 */
function change_password_handle_request(): void
{
    // Start the session first: session_start() sends its own Cache-Control,
    // which would otherwise replace the no-store set below.
    auth_start_session();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    // Identity comes from the session only. This is an API, so no redirect.
    $userId = auth_user_id();
    if ($userId === null) {
        change_password_respond(401, ['error' => 'Not logged in.']);
        return;
    }

    // The body must be a JSON object with all three keys as strings.
    $data = json_decode((string) file_get_contents('php://input'), true);
    $current = is_array($data) ? ($data['current_password'] ?? null) : null;
    $new = is_array($data) ? ($data['new_password'] ?? null) : null;
    $confirm = is_array($data) ? ($data['confirm_password'] ?? null) : null;
    if (!is_string($current) || !is_string($new) || !is_string($confirm)) {
        change_password_respond(400, ['error' => 'Invalid request.']);
        return;
    }

    // Cheap checks first, in the order the card pins. Stop at the first failure.
    if ($current === '') {
        change_password_respond(400, ['error' => 'Please enter your current password.']);
        return;
    }
    if (strlen($new) < CHANGE_PASSWORD_MIN_LEN) {
        change_password_respond(400, ['error' => 'Password must be at least ' . CHANGE_PASSWORD_MIN_LEN . ' characters long.']);
        return;
    }
    if (strlen($new) > CHANGE_PASSWORD_MAX_BYTES) {
        change_password_respond(400, ['error' => 'Password must be 72 bytes or fewer.']);
        return;
    }
    if ($new !== $confirm) {
        change_password_respond(400, ['error' => 'Passwords do not match.']);
        return;
    }

    try {
        $stmt = db()->prepare('SELECT password FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $row = $stmt->fetch();
    } catch (Throwable $ex) {
        // Never leak the driver message; it carries the database name/user.
        error_log('Slushie change_password error: ' . $ex->getMessage());
        change_password_respond(500, ['error' => 'Something went wrong. Please try again.']);
        return;
    }

    // The session points at a user that no longer exists: treat as logged out.
    if (!is_array($row) || !is_string($row['password'] ?? null)) {
        change_password_respond(401, ['error' => 'Not logged in.']);
        return;
    }

    if (!password_verify($current, $row['password'])) {
        change_password_respond(403, ['error' => 'Current password is incorrect.']);
        return;
    }
    if ($new === $current) {
        change_password_respond(400, ['error' => 'New password must be different from your current password.']);
        return;
    }

    try {
        $stmt = db()->prepare('UPDATE users SET password = ? WHERE id = ?');
        $stmt->execute([password_hash($new, PASSWORD_BCRYPT), $userId]);
    } catch (Throwable $ex) {
        error_log('Slushie change_password error: ' . $ex->getMessage());
        change_password_respond(500, ['error' => 'Something went wrong. Please try again.']);
        return;
    }

    // Stay logged in, but under a fresh session id. The password is already
    // saved at this point, so a failure here is logged rather than reported.
    if (!session_regenerate_id(true)) {
        error_log('Slushie change_password: session_regenerate_id failed for user ' . $userId);
    }

    change_password_respond(200, ['message' => 'Password changed.']);
}
