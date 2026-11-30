<?php
/**
 * ============================================================================
 * Slushie - Theme API Logic (backend/theme.php)
 * ============================================================================
 *
 * Backend business logic for user color themes.
 * Valid themes are strictly: 'slushie', 'cherry', 'orange', 'pineapple', 'hawaiian', 'berry', 'pink', and 'christmas'.
 * Saved values from before the rename ('mint', 'ocean') read as 'hawaiian' and 'slushie'.
 *
 * Endpoints:
 * - GET: Retrieves the authenticated user's active theme (default: 'slushie').
 * - POST: Validates and persists chosen theme for the authenticated user.
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth/session.php';

const VALID_THEMES = ['slushie', 'cherry', 'orange', 'pineapple', 'hawaiian', 'berry', 'pink', 'christmas'];
const LEGACY_THEMES = ['mint' => 'hawaiian', 'ocean' => 'slushie'];
const DEFAULT_THEME = 'slushie';

/**
 * Ensures the `theme` column exists on the `users` table with DEFAULT 'slushie'.
 */
function theme_ensure_column(PDO $connection): void
{
    static $ensured = null;
    $ensured ??= new WeakMap();
    if (isset($ensured[$connection])) {
        return;
    }

    try {
        $stmt = $connection->prepare(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS " .
            "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'theme'"
        );
        $stmt->execute();
        $column = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$column) {
            $connection->exec("ALTER TABLE users ADD COLUMN theme VARCHAR(20) NOT NULL DEFAULT 'slushie'");
        }
        $ensured[$connection] = true;
    } catch (PDOException $error) {
        // Error code 1060: Duplicate column name (tolerate concurrent alteration)
        if ((int) ($error->errorInfo[1] ?? 0) === 1060) {
            $ensured[$connection] = true;
            return;
        }
        throw $error;
    }
}

/**
 * Retrieves the theme for a given user ID, falling back to 'slushie'.
 */
function theme_get_user_theme(PDO $connection, int $userId): string
{
    $stmt = $connection->prepare('SELECT theme FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $theme = $stmt->fetchColumn();

    if (is_string($theme)) {
        $normalized = strtolower(trim($theme));
        $normalized = LEGACY_THEMES[$normalized] ?? $normalized;
        if (in_array($normalized, VALID_THEMES, true)) {
            return $normalized;
        }
    }

    return DEFAULT_THEME;
}

/**
 * Updates the theme for the specified user ID using a prepared statement.
 */
function theme_set_user_theme(PDO $connection, int $userId, string $theme): bool
{
    $stmt = $connection->prepare('UPDATE users SET theme = ? WHERE id = ?');
    return $stmt->execute([$theme, $userId]);
}

/**
 * Handles incoming theme API requests (GET and POST).
 */
function theme_handle_request(?string $method = null): void
{
    $method = $method ?? ($_SERVER['REQUEST_METHOD'] ?? 'GET');

    $userId = auth_user_id();

    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    if ($userId === null) {
        http_response_code(401);
        echo json_encode(['error' => 'Not logged in.']);
        return;
    }

    try {
        $pdo = db();
        theme_ensure_column($pdo);

        if ($method === 'GET') {
            $theme = theme_get_user_theme($pdo, $userId);
            http_response_code(200);
            echo json_encode(['theme' => $theme], JSON_UNESCAPED_SLASHES);
            return;
        }

        if ($method === 'POST') {
            $rawTheme = $_POST['theme'] ?? null;
            if ($rawTheme === null) {
                $rawInput = (string) file_get_contents('php://input');
                if (trim($rawInput) !== '') {
                    $jsonData = json_decode($rawInput, true);
                    if (is_array($jsonData) && isset($jsonData['theme'])) {
                        $rawTheme = $jsonData['theme'];
                    } else {
                        parse_str($rawInput, $parsed);
                        if (isset($parsed['theme'])) {
                            $rawTheme = $parsed['theme'];
                        }
                    }
                }
            }

            if (!is_string($rawTheme)) {
                http_response_code(400);
                echo json_encode(['error' => 'Please choose a valid theme.']);
                return;
            }

            $theme = strtolower(trim($rawTheme));
            if (!in_array($theme, VALID_THEMES, true)) {
                http_response_code(400);
                echo json_encode(['error' => 'Please choose a valid theme.']);
                return;
            }

            theme_set_user_theme($pdo, $userId, $theme);

            http_response_code(200);
            echo json_encode(['theme' => $theme], JSON_UNESCAPED_SLASHES);
            return;
        }

        header('Allow: GET, POST');
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed.']);
    } catch (Throwable $e) {
        error_log('Slushie theme error: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'Something went wrong. Please try again.']);
    }
}
