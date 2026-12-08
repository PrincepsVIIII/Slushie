<?php
/**
 * Slushie - Profile Account Information API Logic (backend/profile.php)
 *
 * Provides backend logic for retrieving and updating user profile account information.
 * Supported operations:
 * - GET: Retrieves profile information for the authenticated user:
 *        username, email, memberSince, currency, theme, mode, incomeRange,
 *        accountCount, goalCount, hasProfilePicture.
 * - PATCH: Updates the display username for the authenticated user without altering
 *          their login identifier/email.
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/theme.php';
require_once __DIR__ . '/mode.php';
require_once __DIR__ . '/benchmark.php';
require_once __DIR__ . '/accounts.php';
require_once __DIR__ . '/goals.php';

const PROFILE_MAX_USERNAME_LEN = 255;

/**
 * Ensures the `display_username` column exists on the `users` table.
 */
function profile_ensure_schema(PDO $connection): void
{
    static $ensured = null;
    $ensured ??= new WeakMap();
    if (isset($ensured[$connection])) {
        return;
    }

    try {
        $stmt = $connection->prepare(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS " .
            "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'display_username'"
        );
        $stmt->execute();
        $column = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$column) {
            $connection->exec("ALTER TABLE users ADD COLUMN display_username VARCHAR(255) NULL DEFAULT NULL");
        }
        $ensured[$connection] = true;
    } catch (PDOException $error) {
        // Tolerate duplicate column error if altered concurrently
        if ((int) ($error->errorInfo[1] ?? 0) === 1060) {
            $ensured[$connection] = true;
            return;
        }
        throw $error;
    }
}

/**
 * Derives display username and email from the stored login identifier and optional custom display username.
 *
 * @return array{0: string, 1: ?string} [username, email]
 */
function profile_derive_username_and_email(string $storedUsername, ?string $displayUsername): array
{
    $hasAt = strpos($storedUsername, '@') !== false;
    $email = $hasAt ? $storedUsername : null;

    if ($displayUsername !== null && trim($displayUsername) !== '') {
        $username = trim($displayUsername);
    } elseif ($hasAt) {
        $beforeAt = strstr($storedUsername, '@', true);
        if ($beforeAt !== false && $beforeAt !== '') {
            $username = $beforeAt;
        } else {
            // Edge case: leading '@' (e.g. '@edge341.com') or empty before '@'
            $trimmed = ltrim($storedUsername, '@');
            $username = $trimmed !== '' ? $trimmed : $storedUsername;
        }
    } else {
        $username = $storedUsername;
    }

    if ($username === '') {
        $username = $storedUsername !== '' ? $storedUsername : 'user';
    }

    return [$username, $email];
}

/**
 * Fetches the complete profile summary for a given user ID.
 */
function profile_get_user_data(PDO $pdo, int $userId): array
{
    profile_ensure_schema($pdo);

    $stmt = $pdo->prepare('SELECT username, currency, created_at, display_username FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $userRow = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$userRow) {
        throw new RuntimeException('User not found.');
    }

    [$username, $email] = profile_derive_username_and_email(
        (string) ($userRow['username'] ?? ''),
        isset($userRow['display_username']) && is_string($userRow['display_username']) ? $userRow['display_username'] : null
    );

    $rawCreated = $userRow['created_at'] ?? null;
    $createdTime = (is_string($rawCreated) && trim($rawCreated) !== '') ? strtotime($rawCreated) : false;
    $memberSince = ($createdTime !== false && $createdTime > 0) ? date('Y-m-d', $createdTime) : date('Y-m-d');

    $currency = (isset($userRow['currency']) && is_string($userRow['currency']) && trim($userRow['currency']) !== '')
        ? trim($userRow['currency'])
        : 'USD';

    $theme = theme_get_user_theme($pdo, $userId);
    $mode = mode_get_user_mode($pdo, $userId);
    $incomeRange = benchmark_user_range($pdo, $userId);

    accounts_ensure_table($pdo);
    $stmtAcc = $pdo->prepare('SELECT COUNT(*) FROM accounts WHERE user_id = ?');
    $stmtAcc->execute([$userId]);
    $accountCount = (int) $stmtAcc->fetchColumn();

    goals_ensure_columns($pdo);
    $stmtGoal = $pdo->prepare('SELECT COUNT(*) FROM goals WHERE user_id = ?');
    $stmtGoal->execute([$userId]);
    $goalCount = (int) $stmtGoal->fetchColumn();

    $stmtPfp = $pdo->prepare('SELECT 1 FROM profile_pictures WHERE user_id = ? LIMIT 1');
    $stmtPfp->execute([$userId]);
    $hasProfilePicture = (bool) $stmtPfp->fetchColumn();

    return [
        'username' => $username,
        'email' => $email,
        'memberSince' => $memberSince,
        'currency' => $currency,
        'theme' => $theme,
        'mode' => $mode,
        'incomeRange' => $incomeRange,
        'accountCount' => $accountCount,
        'goalCount' => $goalCount,
        'hasProfilePicture' => $hasProfilePicture,
    ];
}

/**
 * Sends a JSON response with status code and exits.
 */
function profile_json(array $body, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Handles incoming profile API requests (GET and PATCH).
 */
function profile_handle_request(string $method): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    if (!in_array($method, ['GET', 'PATCH'], true)) {
        header('Allow: GET, PATCH');
        profile_json(['error' => 'Method not allowed.'], 405);
    }

    $userId = auth_user_id();
    if ($userId === null) {
        profile_json(['error' => 'Authentication required.'], 401);
    }

    try {
        $pdo = db();
        profile_ensure_schema($pdo);

        if ($method === 'GET') {
            $data = profile_get_user_data($pdo, $userId);
            profile_json($data, 200);
        }

        if ($method === 'PATCH') {
            $rawInput = file_get_contents('php://input');
            if ($rawInput === false || trim($rawInput) === '') {
                profile_json(['error' => 'Request body is required.'], 400);
            }

            try {
                $input = json_decode($rawInput, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                profile_json(['error' => 'Request body must be a JSON object.'], 400);
            }

            if (!is_array($input) || !array_key_exists('username', $input) || !is_string($input['username'])) {
                profile_json(['error' => 'Username is required.'], 400);
            }

            $trimmed = trim($input['username']);
            if ($trimmed === '') {
                profile_json(['error' => 'Username is required.'], 400);
            }

            $normalized = strtolower($trimmed);
            if (strlen($normalized) > PROFILE_MAX_USERNAME_LEN) {
                profile_json(['error' => 'Username must be ' . PROFILE_MAX_USERNAME_LEN . ' characters or fewer.'], 400);
            }

            $update = $pdo->prepare('UPDATE users SET display_username = ? WHERE id = ?');
            $update->execute([$normalized, $userId]);

            $updatedData = profile_get_user_data($pdo, $userId);
            profile_json($updatedData, 200);
        }
    } catch (RuntimeException $e) {
        if ($e->getMessage() === 'User not found.') {
            profile_json(['error' => 'Authentication required.'], 401);
        }
        error_log('Slushie profile error: ' . $e->getMessage());
        profile_json(['error' => 'Something went wrong. Please try again.'], 500);
    } catch (Throwable $e) {
        error_log('Slushie profile error: ' . $e->getMessage());
        profile_json(['error' => 'Something went wrong. Please try again.'], 500);
    }
}
