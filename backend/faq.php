<?php
declare(strict_types=1);

/**
 * Slushie - Help / FAQ API (card #331, blocks the Help/FAQ user story).
 *
 * GET api/faq.php returns the list of frequently asked questions for the
 * logged-in user, as a JSON list in a fixed order (sort_order, then id):
 *   [{"id": 1, "question": "...", "answer": "..."}, ...]
 * An optional ?username=... must be the logged-in user's own username (the
 * same rule as api/months_covered.php), otherwise it answers 403.
 * Only GET is allowed: any other method answers 405 with "Allow: GET", and
 * nothing is ever written. A logged-out visitor gets 401.
 */

require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/db.php';

function faq_json(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/** Every FAQ entry, in the same order every time. */
function faq_items(PDO $connection): array
{
    $query = $connection->query('SELECT id, question, answer FROM faq_items ORDER BY sort_order, id');
    $items = [];
    foreach ($query->fetchAll() as $row) {
        $items[] = [
            'id' => (int) $row['id'],
            'question' => (string) $row['question'],
            'answer' => (string) $row['answer'],
        ];
    }
    return $items;
}

function faq_handle_request(string $method): void
{
    if ($method !== 'GET') {
        header('Allow: GET');
        faq_json(['error' => 'Method not allowed.'], 405);
    }

    $userId = auth_user_id();
    if ($userId === null) {
        faq_json(['error' => 'Authentication required.'], 401);
    }

    try {
        $connection = db();

        $asked = isset($_GET['username']) ? trim((string) $_GET['username']) : '';
        if ($asked !== '') {
            $query = $connection->prepare('SELECT username FROM users WHERE id = ?');
            $query->execute([$userId]);
            $own = (string) $query->fetchColumn();
            if (strtolower(trim($own)) !== strtolower($asked)) {
                faq_json(['error' => 'Forbidden.'], 403);
            }
        }

        faq_json(faq_items($connection));
    } catch (Throwable $error) {
        error_log('Slushie FAQ error: ' . $error->getMessage());
        faq_json(['error' => 'FAQ is temporarily unavailable.'], 500);
    }
}
