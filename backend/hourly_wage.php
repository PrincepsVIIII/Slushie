<?php
declare(strict_types=1);

/**
 * Slushie - Hourly wage API (powers the "Cost in hours" section on the Wish List).
 *
 * GET  api/hourly_wage.php  200 {"hourlyWage": "15.00"} or {"hourlyWage": null} when none is saved.
 * POST api/hourly_wage.php  JSON body {"hourlyWage": "15.00"}. Saves the wage, replacing any old one.
 *                           200 {"hourlyWage": "15.00", "message": "Hourly wage saved."}
 *                           400 when the wage is blank, not a number, $0 or negative,
 *                               or has more than 2 decimal places.
 * Any other method gets 405. A logged-out visitor gets 401. The wage always belongs
 * to the logged-in user (it comes from the session, never from the request).
 */

require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/db.php';

/** Sends a JSON reply and stops. */
function hourly_wage_json(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/** Adds the users.hourly_wage column if it is not there yet (safe to call many times). */
function hourly_wage_ensure_column(PDO $connection): void
{
    $query = $connection->prepare(
        "SELECT COLUMN_NAME FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'hourly_wage'"
    );
    $query->execute();
    if ($query->fetch() !== false) {
        return;
    }
    try {
        $connection->exec('ALTER TABLE users ADD COLUMN hourly_wage DECIMAL(10,2) NULL DEFAULT NULL');
    } catch (PDOException $error) {
        // 1060 means another request added the column first, which is fine.
        if ((int) ($error->errorInfo[1] ?? 0) !== 1060) {
            throw $error;
        }
    }
}

/** The request body as an array, or an empty array when it is not a JSON object. */
function hourly_wage_input(): array
{
    $data = json_decode((string) file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}

/** Returns [wage as "15.00", null] when valid, or [null, error message]. */
function hourly_wage_validate(mixed $value): array
{
    $tooLow = [null, 'Hourly wage must be greater than $0.00.'];
    if (is_int($value) || is_float($value)) {
        $value = rtrim(rtrim(number_format((float) $value, 10, '.', ''), '0'), '.');
    }
    if (!is_string($value) || !preg_match('/^(-?)(\d+)(?:\.(\d+))?$/D', trim($value), $parts)) {
        return $tooLow;
    }
    $whole = ltrim($parts[2], '0') ?: '0';
    $fraction = $parts[3] ?? '';
    if (strlen($fraction) > 2) {
        return [null, 'Hourly wage can have at most 2 decimal places.'];
    }
    $fraction = str_pad($fraction, 2, '0');
    if ($parts[1] === '-' || ($whole === '0' && $fraction === '00')) {
        return $tooLow;
    }
    if (strlen($whole) > 8) {
        return [null, 'Hourly wage is too large.'];
    }
    return [$whole . '.' . $fraction, null];
}

/** The user's saved wage as "15.00", or null when none is saved. */
function hourly_wage_get(PDO $connection, int $userId): ?string
{
    $query = $connection->prepare('SELECT hourly_wage FROM users WHERE id = ?');
    $query->execute([$userId]);
    $stored = $query->fetchColumn();
    if ($stored === false || $stored === null) {
        return null;
    }
    return number_format((float) $stored, 2, '.', '');
}

/** Saves the wage over any old one. */
function hourly_wage_save(PDO $connection, int $userId, string $wage): void
{
    $query = $connection->prepare('UPDATE users SET hourly_wage = ? WHERE id = ?');
    $query->execute([$wage, $userId]);
}

function hourly_wage_handle_request(string $method): void
{
    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        hourly_wage_json(['error' => 'Method not allowed.'], 405);
    }
    $userId = auth_user_id();
    if ($userId === null) {
        hourly_wage_json(['error' => 'Authentication required.'], 401);
    }

    $wage = null;
    if ($method === 'POST') {
        [$wage, $error] = hourly_wage_validate(hourly_wage_input()['hourlyWage'] ?? null);
        if ($error !== null) {
            hourly_wage_json(['error' => $error], 400);
        }
    }

    try {
        $connection = db();
        hourly_wage_ensure_column($connection);
        if ($method === 'POST') {
            hourly_wage_save($connection, $userId, $wage);
            hourly_wage_json(['hourlyWage' => $wage, 'message' => 'Hourly wage saved.']);
        }
        hourly_wage_json(['hourlyWage' => hourly_wage_get($connection, $userId)]);
    } catch (Throwable $error) {
        error_log('Slushie hourly wage error: ' . $error->getMessage());
        hourly_wage_json(['error' => 'Your hourly wage is temporarily unavailable.'], 500);
    }
}
