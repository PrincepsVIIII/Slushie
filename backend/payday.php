<?php
declare(strict_types=1);

/**
 * Slushie - Payday countdown backend logic (card #79).
 *
 * Implements the backend logic for payday countdown:
 * - GET /api/payday.php: Returns the calendar days remaining until the next paycheck
 *   for the authenticated user. If unconfigured, returns null days and an unconfigured message.
 * - POST /api/payday.php: Accepts a payday date (YYYY-MM-DD or single-digit month/day formats
 *   like 2026-11-1), persists it to the database for the user, and calculates days remaining.
 *
 * Payday countdown calculation:
 * - Midnight-to-midnight calendar day difference.
 * - Future date: Calendar days between today and target date.
 * - Current date: 0 days remaining.
 * - Past date (biweekly roll-forward): Paydays recur every 14 days. Advance forward in 14-day
 *   increments until reaching a date on or after today, and return days until that next occurrence.
 */

require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/db.php';

function payday_json(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

function payday_error(int $status, string $message): void
{
    payday_json(['error' => $message], $status);
}

function payday_ensure_schema(PDO $connection): void
{
    try {
        $stmt = $connection->query("SHOW COLUMNS FROM users LIKE 'payday'");
        if ($stmt && $stmt->rowCount() === 0) {
            $connection->exec('ALTER TABLE users ADD COLUMN payday DATE NULL DEFAULT NULL');
        }
    } catch (Throwable $e) {
        // Table or column already in correct state
    }
}

/**
 * Returns today's calendar date in America/New_York (or from test override header/env).
 */
function payday_reference_date(): DateTimeImmutable
{
    $override = $_SERVER['HTTP_X_CURRENT_DATE'] ?? getenv('SLUSHIE_CURRENT_DATE') ?: ($_GET['current_date'] ?? null);
    if (is_string($override) && preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', trim($override), $m)) {
        $year = (int) $m[1];
        $month = (int) $m[2];
        $day = (int) $m[3];
        if (checkdate($month, $day, $year)) {
            $norm = sprintf('%04d-%02d-%02d', $year, $month, $day);
            return DateTimeImmutable::createFromFormat('!Y-m-d', $norm, new DateTimeZone('America/New_York'));
        }
    }
    return new DateTimeImmutable('today', new DateTimeZone('America/New_York'));
}

/**
 * Gracefully parses standard YYYY-MM-DD as well as single-digit month/day formats (e.g. 2026-11-1).
 * Returns normalized 'YYYY-MM-DD' or null if invalid.
 */
function payday_parse_date(string $input): ?string
{
    $trimmed = trim($input);
    if (!preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $trimmed, $matches)) {
        return null;
    }

    $year = (int) $matches[1];
    $month = (int) $matches[2];
    $day = (int) $matches[3];

    if ($year < 1000 || $year > 9999 || !checkdate($month, $day, $year)) {
        return null;
    }

    return sprintf('%04d-%02d-%02d', $year, $month, $day);
}

/**
 * Extracts the date input from JSON body, form data, or raw request body.
 */
function payday_extract_input(): ?string
{
    // 1. Form data
    if (isset($_POST['payday']) && is_string($_POST['payday'])) {
        return trim($_POST['payday']);
    }
    if (isset($_POST['date']) && is_string($_POST['date'])) {
        return trim($_POST['date']);
    }
    if (isset($_POST['value']) && is_string($_POST['value'])) {
        return trim($_POST['value']);
    }

    // 2. php://input (JSON or raw body)
    $raw = file_get_contents('php://input');
    if ($raw !== false && trim($raw) !== '') {
        $trimmed = trim($raw);
        $data = json_decode($trimmed, true);
        if (is_array($data)) {
            foreach (['payday', 'date', 'payday_date', 'paydayDate', 'value'] as $k) {
                if (isset($data[$k]) && is_string($data[$k])) {
                    return trim($data[$k]);
                }
            }
        } elseif (is_string($data)) {
            return trim($data);
        }

        // Direct raw date string in body e.g. "2026-11-1" or "2026-10-27"
        if (preg_match('/^\d{4}-\d{1,2}-\d{1,2}$/', $trimmed)) {
            return $trimmed;
        }
    }

    // 3. Query string fallback
    if (isset($_GET['payday']) && is_string($_GET['payday'])) {
        return trim($_GET['payday']);
    }
    if (isset($_GET['date']) && is_string($_GET['date'])) {
        return trim($_GET['date']);
    }

    return null;
}

/**
 * Compares the configured payday date against the current calendar date (midnight-to-midnight).
 * Future date: Exact calendar days between today and target date.
 * Current date: 0 days remaining.
 * Past date: Biweekly (14-day) roll-forward until reaching on or after today.
 */
function payday_calculate_days_remaining(string $paydayStr, ?DateTimeImmutable $currentDate = null): array
{
    $refToday = $currentDate ?? payday_reference_date();
    $todayNorm = $refToday->format('Y-m-d');

    // Use UTC for calendar day midnight calculations to prevent daylight saving shifts
    $today = DateTimeImmutable::createFromFormat('!Y-m-d', $todayNorm, new DateTimeZone('UTC'));
    $payday = DateTimeImmutable::createFromFormat('!Y-m-d', $paydayStr, new DateTimeZone('UTC'));

    if ($payday == $today) {
        return [
            'days_remaining' => 0,
            'next_payday' => $today->format('Y-m-d'),
        ];
    }

    if ($payday > $today) {
        $diff = (int) $today->diff($payday)->days;
        return [
            'days_remaining' => $diff,
            'next_payday' => $payday->format('Y-m-d'),
        ];
    }

    // Past Date (Biweekly Roll-Forward):
    // Advance the payday forward in 14-day increments until it reaches a date on or after today.
    $target = $payday;
    $daysDiff = (int) $payday->diff($today)->days;
    $periods = (int) ceil($daysDiff / 14);
    if ($periods > 0) {
        $target = $target->modify('+' . ($periods * 14) . ' days');
    }
    while ($target < $today) {
        $target = $target->modify('+14 days');
    }

    $diff = (int) $today->diff($target)->days;
    return [
        'days_remaining' => $diff,
        'next_payday' => $target->format('Y-m-d'),
    ];
}

function payday_handle_request(string $method): void
{
    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        payday_error(405, 'Method not allowed.');
    }

    $userId = auth_user_id();
    if ($userId === null) {
        payday_error(401, 'Authentication required.');
    }

    try {
        $pdo = db();
        payday_ensure_schema($pdo);

        // Verify username if passed in query string matches authenticated user
        if (isset($_GET['username']) && trim((string) $_GET['username']) !== '') {
            $stmt = $pdo->prepare('SELECT id FROM users WHERE LOWER(TRIM(username)) = ?');
            $stmt->execute([strtolower(trim((string) $_GET['username']))]);
            $targetId = $stmt->fetchColumn();
            if ($targetId === false) {
                payday_error(404, 'User not found.');
            }
            if ((int) $targetId !== $userId) {
                payday_error(403, 'Forbidden.');
            }
        }

        if ($method === 'GET') {
            $stmt = $pdo->prepare('SELECT payday FROM users WHERE id = ?');
            $stmt->execute([$userId]);
            $paydayRow = $stmt->fetch(PDO::FETCH_ASSOC);
            $paydayDate = $paydayRow['payday'] ?? null;

            if ($paydayDate === null || $paydayDate === '') {
                payday_json([
                    'days_remaining' => null,
                    'daysRemaining' => null,
                    'payday' => null,
                    'next_payday' => null,
                    'nextPayday' => null,
                    'message' => 'No configured payday.',
                ], 200);
            }

            $calc = payday_calculate_days_remaining((string) $paydayDate);
            payday_json([
                'days_remaining' => $calc['days_remaining'],
                'daysRemaining' => $calc['days_remaining'],
                'payday' => $paydayDate,
                'next_payday' => $calc['next_payday'],
                'nextPayday' => $calc['next_payday'],
            ], 200);
        }

        if ($method === 'POST') {
            $rawInput = payday_extract_input();
            if ($rawInput === null || $rawInput === '') {
                payday_error(400, 'Payday date is required.');
            }

            $normalized = payday_parse_date($rawInput);
            if ($normalized === null) {
                payday_error(400, 'Invalid payday date.');
            }

            $stmt = $pdo->prepare('UPDATE users SET payday = ? WHERE id = ?');
            $stmt->execute([$normalized, $userId]);

            $calc = payday_calculate_days_remaining($normalized);
            payday_json([
                'days_remaining' => $calc['days_remaining'],
                'daysRemaining' => $calc['days_remaining'],
                'payday' => $normalized,
                'next_payday' => $calc['next_payday'],
                'nextPayday' => $calc['next_payday'],
            ], 200);
        }
    } catch (Throwable $e) {
        error_log('Slushie payday error: ' . $e->getMessage());
        payday_error(500, 'Payday is temporarily unavailable.');
    }
}

