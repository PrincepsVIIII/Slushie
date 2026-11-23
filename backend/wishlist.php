<?php
declare(strict_types=1);

/**
 * Slushie - Wish list API (card #262, blocks user story #81).
 *
 * GET  api/wishlist.php   the logged-in user's wish list, newest first, with
 *                         every price shown in the user's currency and the total.
 * POST api/wishlist.php   add an item. JSON body (or form fields):
 *                         {"name": "Headphones", "price": "89.99"}
 *                         The date added is always today (America/New_York).
 * PATCH api/wishlist.php  edit one of the user's items (card #290, user story #287).
 *                         JSON body: {"id": 12, "name": "Headphones", "price": "79.99"}
 *                         The name and price are checked the same way as POST.
 *                         The date added never changes. The price is saved in the
 *                         user's current currency.
 *                         200 {"message": "Item updated.", "item": {...}}
 *                         400 bad name, price or id; 404 not the user's item.
 * DELETE api/wishlist.php remove one item (card #292). JSON body: {"id": 101}
 *                         200 {"message": "Item removed.", "id": 101}
 *                         400 when the id is missing or not a whole number above 0
 *                         404 when the item does not exist or is someone else's
 *
 * Each item stores the currency it was entered in, so changing currency in
 * Settings converts prices instead of relabeling them. Every query is a
 * prepared statement scoped to the logged-in user.
 */

require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/money.php';

const WISHLIST_NAME_MAX = 100;

function wishlist_json(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/** The request body as an array: JSON when sent as JSON, otherwise form fields. */
function wishlist_input(): array
{
    $type = strtolower($_SERVER['CONTENT_TYPE'] ?? '');
    if (str_contains($type, 'application/json')) {
        $data = json_decode((string) file_get_contents('php://input'), true);
        return is_array($data) ? $data : [];
    }
    return $_POST;
}

/** A trimmed item name, or the error message to show. */
function wishlist_validate_name(mixed $value): array
{
    $name = is_string($value) ? trim(preg_replace('/\s+/u', ' ', $value) ?? '') : '';
    if ($name === '') {
        return [null, 'Please enter an item name.'];
    }
    if (mb_strlen($name) > WISHLIST_NAME_MAX) {
        return [null, 'Item name must be ' . WISHLIST_NAME_MAX . ' characters or fewer.'];
    }
    return [$name, null];
}

/** The user's items, newest first, with prices converted to $currency. */
function wishlist_items(PDO $connection, int $userId, string $currency): array
{
    $precision = money_currency($currency)['precision'];
    $price = money_sql_convert('price', 'currency', $currency);
    $query = $connection->prepare(
        "SELECT id, name, {$price} AS price, added_at
         FROM wishlist_items WHERE user_id = ? ORDER BY added_at DESC, id DESC"
    );
    $query->execute([$userId]);

    $items = [];
    foreach ($query->fetchAll() as $row) {
        if ($row['price'] === null) {
            throw new RuntimeException('Could not convert a wish list price.');
        }
        $items[] = [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'price' => money_round((string) $row['price'], $precision),
            'added_at' => (string) $row['added_at'],
        ];
    }
    return $items;
}

function wishlist_get(PDO $connection, int $userId): never
{
    $currency = money_user_currency($connection, $userId);
    $items = wishlist_items($connection, $userId, $currency);
    $sum = money_sql_sum('price', 'currency', $currency);
    $query = $connection->prepare("SELECT {$sum} AS total FROM wishlist_items WHERE user_id = ?");
    $query->execute([$userId]);
    $total = $query->fetchColumn();
    if ($total === null || $total === false) {
        throw new RuntimeException('Could not total the wish list.');
    }
    wishlist_json([
        'currency' => $currency,
        'total' => money_round((string) $total, money_currency($currency)['precision']),
        'items' => $items,
    ]);
}

function wishlist_post(PDO $connection, int $userId): never
{
    $input = wishlist_input();
    [$name, $error] = wishlist_validate_name($input['name'] ?? null);
    if ($error !== null) {
        wishlist_json(['error' => $error], 400);
    }
    $currency = money_user_currency($connection, $userId);
    $price = money_parse_amount($input['price'] ?? null, $currency);
    if ($price === null) {
        wishlist_json(['error' => 'Please enter a valid price.'], 400);
    }
    $today = (new DateTimeImmutable('now', new DateTimeZone('America/New_York')))->format('Y-m-d');

    $query = $connection->prepare(
        'INSERT INTO wishlist_items (user_id, name, price, currency, added_at) VALUES (?, ?, ?, ?, ?)'
    );
    $query->execute([$userId, $name, $price, $currency, $today]);

    wishlist_json(['message' => 'Item added.'], 201);
}

/** The item id from the request, or null when it is missing or not a whole number above 0. */
function wishlist_item_id(mixed $value): ?int
{
    return is_int($value) && $value > 0 ? $value : null;
}

/** Removes one of the user's items. Someone else's item counts as not found. */
function wishlist_delete(PDO $connection, int $userId): never
{
    $input = wishlist_input();
    $id = wishlist_item_id($input['id'] ?? null);
    if ($id === null) {
        wishlist_json(['error' => 'Please choose a valid item.'], 400);
    }
    $query = $connection->prepare('DELETE FROM wishlist_items WHERE id = ? AND user_id = ?');
    $query->execute([$id, $userId]);
    if ($query->rowCount() === 0) {
        wishlist_json(['error' => 'Item not found.'], 404);
    }
    wishlist_json(['message' => 'Item removed.', 'id' => $id]);
}

/** Edits one of the user's items. Someone else's item counts as not found. */
function wishlist_patch(PDO $connection, int $userId): never
{
    $input = wishlist_input();
    $id = wishlist_item_id($input['id'] ?? null);
    if ($id === null) {
        wishlist_json(['error' => 'Please choose a valid item.'], 400);
    }
    [$name, $error] = wishlist_validate_name($input['name'] ?? null);
    if ($error !== null) {
        wishlist_json(['error' => $error], 400);
    }
    $currency = money_user_currency($connection, $userId);
    $price = money_parse_amount($input['price'] ?? null, $currency);
    if ($price === null) {
        wishlist_json(['error' => 'Please enter a valid price.'], 400);
    }

    $query = $connection->prepare('SELECT added_at FROM wishlist_items WHERE id = ? AND user_id = ?');
    $query->execute([$id, $userId]);
    $addedAt = $query->fetchColumn();
    if ($addedAt === false) {
        wishlist_json(['error' => 'Item not found.'], 404);
    }

    $query = $connection->prepare(
        'UPDATE wishlist_items SET name = ?, price = ?, currency = ? WHERE id = ? AND user_id = ?'
    );
    $query->execute([$name, $price, $currency, $id, $userId]);

    wishlist_json([
        'message' => 'Item updated.',
        'item' => [
            'id' => $id,
            'name' => $name,
            'price' => money_round($price, money_currency($currency)['precision']),
            'added_at' => (string) $addedAt,
        ],
    ]);
}

function wishlist_handle_request(string $method): void
{
    if (!in_array($method, ['GET', 'POST', 'PATCH', 'DELETE'], true)) {
        header('Allow: GET, POST, PATCH, DELETE');
        wishlist_json(['error' => 'Method not allowed.'], 405);
    }
    $userId = auth_user_id();
    if ($userId === null) {
        wishlist_json(['error' => 'Not logged in.'], 401);
    }
    try {
        $connection = db();
        match ($method) {
            'POST' => wishlist_post($connection, $userId),
            'PATCH' => wishlist_patch($connection, $userId),
            'DELETE' => wishlist_delete($connection, $userId),
            default => wishlist_get($connection, $userId),
        };
    } catch (Throwable $error) {
        error_log('Slushie wish list error: ' . $error->getMessage());
        wishlist_json(['error' => 'Your wish list is temporarily unavailable.'], 500);
    }
}
