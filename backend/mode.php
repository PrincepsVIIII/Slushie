<?php
declare(strict_types=1);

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
