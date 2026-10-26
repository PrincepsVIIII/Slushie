<?php
/**
 * Slushie - Profile picture (Card #279, backend).
 *
 * Each user has at most one profile picture, stored in the profile_pictures
 * table (user_id is the primary key). GET sends the stored image bytes back;
 * POST validates an uploaded JPG or PNG and saves it, replacing any old one.
 *
 * Whether a file is really a JPG or PNG is decided from its contents only
 * (finfo and getimagesize must both agree), never from its name or the type
 * the browser sent.
 *
 * The user is taken from the session only, and every query is a prepared
 * statement scoped to that user. Called by api/profile_picture.php, which has
 * already rejected methods other than GET and POST.
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth/session.php';

/** Largest picture accepted, in bytes (2 MB). */
const PROFILE_PICTURE_MAX_BYTES = 2 * 1024 * 1024;

/** Send a JSON body with the given status code. Headers are already set. */
function profile_picture_json(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body);
}

/**
 * Turn a php.ini size ("8M", "512K", "1G", "1048576") into bytes. 0 means no
 * limit. Written by hand because ini_parse_quantity() needs PHP 8.2.
 */
function profile_picture_ini_bytes(string $value): int
{
    $value = trim($value);
    if (!preg_match('/^(\d+)\s*([kmg]?)$/iD', $value, $parts)) {
        return 0;
    }
    $bytes = (int) $parts[1];
    switch (strtolower($parts[2])) {
        case 'g':
            $bytes *= 1024;
            // no break
        case 'm':
            $bytes *= 1024;
            // no break
        case 'k':
            $bytes *= 1024;
    }
    return $bytes;
}

/**
 * Check the uploaded "picture" field. Returns [mime, bytes] for a valid JPG
 * or PNG, or the error message to send back. The checks run in a fixed order
 * and stop at the first failure.
 *
 * @return array{0: string, 1: string}|string
 */
function profile_picture_validate_upload()
{
    $tooBig = 'Picture must be 2 MB or smaller.';

    // 1a. A request over post_max_size arrives with $_FILES empty, so the only
    // sign of it is the Content-Length header.
    $postMax = profile_picture_ini_bytes((string) ini_get('post_max_size'));
    $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($postMax > 0 && $contentLength > $postMax) {
        return $tooBig;
    }

    $file = $_FILES['picture'] ?? null;
    // "picture[]" (several files) is not a single upload.
    $error = is_array($file) && is_int($file['error'] ?? null) ? $file['error'] : null;

    // 1b. Over upload_max_filesize, over the form's MAX_FILE_SIZE, or over 2 MB.
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        return $tooBig;
    }
    if ($error === UPLOAD_ERR_OK && (int) $file['size'] > PROFILE_PICTURE_MAX_BYTES) {
        return $tooBig;
    }

    // 2. No file chosen.
    if ($file === null || $error === UPLOAD_ERR_NO_FILE) {
        return 'Please choose a picture.';
    }

    // 3. Any other upload problem (partial upload, no temp dir, ...).
    $tmp = $error === UPLOAD_ERR_OK ? (string) ($file['tmp_name'] ?? '') : '';
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return 'Upload failed. Please try again.';
    }
    $bytes = file_get_contents($tmp);
    if ($bytes === false) {
        return 'Upload failed. Please try again.';
    }
    // The real size on disk, in case the reported size was wrong.
    if (strlen($bytes) > PROFILE_PICTURE_MAX_BYTES) {
        return $tooBig;
    }

    // 4. Really a JPG or PNG, judged by the contents. finfo and getimagesize
    // must both recognise it, and must agree on which of the two it is.
    $notImage = 'Please choose a JPG or PNG image.';
    $finfoMime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $size = @getimagesize($tmp);
    if ($size === false) {
        return $notImage;
    }
    if ($finfoMime === 'image/jpeg' && $size[2] === IMAGETYPE_JPEG) {
        return ['image/jpeg', $bytes];
    }
    if ($finfoMime === 'image/png' && $size[2] === IMAGETYPE_PNG) {
        return ['image/png', $bytes];
    }
    return $notImage;
}

/** GET: send the user's picture, or 404 when they have none. */
function profile_picture_get(int $userId): void
{
    try {
        $stmt = db()->prepare('SELECT mime, data FROM profile_pictures WHERE user_id = ?');
        $stmt->execute([$userId]);
        $row = $stmt->fetch();
    } catch (Throwable $ex) {
        // Never leak the driver message; it carries the database name/user.
        error_log('Slushie profile_picture get error: ' . $ex->getMessage());
        profile_picture_json(500, ['error' => 'Something went wrong. Please try again.']);
        return;
    }

    if (!$row) {
        profile_picture_json(404, ['error' => 'No profile picture.']);
        return;
    }

    $data = is_resource($row['data']) ? stream_get_contents($row['data']) : (string) $row['data'];
    // Only ever send one of the two types this endpoint stores.
    $mime = $row['mime'] === 'image/png' ? 'image/png' : 'image/jpeg';

    // Replaces the JSON Content-Type set by the caller.
    header('Content-Type: ' . $mime);
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . strlen($data));
    echo $data;
}

/** POST: validate the uploaded picture and save it, replacing any old one. */
function profile_picture_post(int $userId): void
{
    $result = profile_picture_validate_upload();
    if (is_string($result)) {
        profile_picture_json(400, ['error' => $result]);
        return;
    }
    [$mime, $bytes] = $result;

    $sql = <<<'SQL'
        INSERT INTO profile_pictures (user_id, mime, data)
        VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE
            mime = VALUES(mime),
            data = VALUES(data),
            updated_at = CURRENT_TIMESTAMP
        SQL;

    try {
        $stmt = db()->prepare($sql);
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $mime, PDO::PARAM_STR);
        $stmt->bindValue(3, $bytes, PDO::PARAM_LOB);
        $stmt->execute();
    } catch (Throwable $ex) {
        error_log('Slushie profile_picture save error: ' . $ex->getMessage());
        profile_picture_json(500, ['error' => 'Something went wrong. Please try again.']);
        return;
    }

    profile_picture_json(200, ['message' => 'Profile picture saved.']);
}

/**
 * Handle one GET or POST request for the logged-in user's picture, or a 401
 * when not logged in.
 */
function profile_picture_handle_request(string $method): void
{
    // Identity comes from the session only. No user id is read from the request.
    $userId = auth_user_id();

    // Set after the session starts, because session_start() sends its own
    // Cache-Control header that would otherwise replace this one.
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    if ($userId === null) {
        profile_picture_json(401, ['error' => 'Not logged in.']);
        return;
    }

    if ($method === 'POST') {
        profile_picture_post($userId);
    } else {
        profile_picture_get($userId);
    }
}
