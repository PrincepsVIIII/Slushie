<?php
/**
 * Slushie - Account deletion backend handler.
 *
 * Permanently deletes the authenticated user's account and all associated
 * financial/profile records inside a database transaction, after verifying
 * their current password, then destroys the active PHP session.
 *
 * Identity is strictly derived from the authenticated session (`auth_user_id()`).
 * Any user_id or username in query parameters or the request body is ignored.
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth/session.php';

/**
 * Send a JSON response with the given HTTP status code.
 */
function delete_account_respond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body);
}

/**
 * Check whether a table exists in the current database schema.
 */
function delete_account_table_exists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1 FROM information_schema.TABLES ' .
        'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1'
    );
    $stmt->execute([$table]);
    return (bool) $stmt->fetchColumn();
}

/**
 * Clear session state, expire the PHPSESSID cookie, and destroy the session.
 */
function delete_account_destroy_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $cookie = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $cookie['path'] ?? '/',
            'domain' => $cookie['domain'] ?? '',
            'secure' => (bool) ($cookie['secure'] ?? false),
            'httponly' => (bool) ($cookie['httponly'] ?? true),
            'samesite' => $cookie['samesite'] ?? 'Lax',
        ]);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

/**
 * Delete all user-owned records and the user row inside an atomic transaction.
 *
 * Returns true if the user row was deleted, or false if the user no longer existed.
 */
function delete_account_purge_user(PDO $pdo, int $userId): bool
{
    $pdo->beginTransaction();
    try {
        // Delete child records that reference goals before deleting goals.
        if (delete_account_table_exists($pdo, 'goal_contributions') && delete_account_table_exists($pdo, 'goals')) {
            $stmt = $pdo->prepare(
                'DELETE gc FROM goal_contributions gc ' .
                'INNER JOIN goals g ON gc.goal_id = g.id ' .
                'WHERE g.user_id = ?'
            );
            $stmt->execute([$userId]);
        }

        // Delete all direct user-owned tables explicitly so no orphaned rows remain.
        $userOwnedTables = [
            'goals',
            'transactions',
            'accounts',
            'budgets',
            'bills',
            'subscriptions',
            'wishlist_items',
            'profile_pictures',
            'user_mode_preferences',
            'spending_perspective_preferences',
        ];
        foreach ($userOwnedTables as $table) {
            if (delete_account_table_exists($pdo, $table)) {
                $stmt = $pdo->prepare("DELETE FROM `{$table}` WHERE user_id = ?");
                $stmt->execute([$userId]);
            }
        }

        $userStmt = $pdo->prepare('DELETE FROM users WHERE id = ?');
        $userStmt->execute([$userId]);
        $deleted = $userStmt->rowCount() > 0;

        if (!$deleted) {
            $pdo->rollBack();
            return false;
        }

        $pdo->commit();
        return true;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

/**
 * Handle one POST /api/delete_account.php request.
 */
function delete_account_handle_request(): void
{
    // Start session before setting Cache-Control so session_start() does not overwrite it.
    auth_start_session();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    $userId = auth_user_id();
    if ($userId === null) {
        delete_account_respond(401, ['error' => 'Authentication required.']);
        return;
    }

    try {
        $pdo = db();
        $stmt = $pdo->prepare('SELECT password FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $row = $stmt->fetch();
    } catch (Throwable $ex) {
        error_log('Slushie delete_account lookup error: ' . $ex->getMessage());
        delete_account_respond(500, ['error' => 'Something went wrong. Please try again.']);
        return;
    }

    if (!is_array($row) || !is_string($row['password'] ?? null)) {
        delete_account_destroy_session();
        delete_account_respond(401, ['error' => 'Authentication required.']);
        return;
    }

    $rawInput = file_get_contents('php://input');
    $data = is_string($rawInput) && trim($rawInput) !== '' ? json_decode($rawInput, true) : null;
    $currentPassword = is_array($data) ? ($data['current_password'] ?? null) : null;

    if (!is_string($currentPassword) || $currentPassword === '') {
        delete_account_respond(400, ['error' => 'Please enter your current password.']);
        return;
    }

    if (!password_verify($currentPassword, $row['password'])) {
        delete_account_respond(403, ['error' => 'Your current password is incorrect.']);
        return;
    }

    try {
        $deleted = delete_account_purge_user($pdo, $userId);
    } catch (Throwable $ex) {
        error_log('Slushie delete_account transaction error: ' . $ex->getMessage());
        delete_account_respond(500, ['error' => 'Something went wrong. Please try again.']);
        return;
    }

    delete_account_destroy_session();

    if (!$deleted) {
        delete_account_respond(401, ['error' => 'Authentication required.']);
        return;
    }

    delete_account_respond(200, [
        'success' => true,
        'message' => 'Your account has been deleted.',
    ]);
}
