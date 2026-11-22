<?php
declare(strict_types=1);

require_once __DIR__ . '/auth/csrf.php';
require_once __DIR__ . '/import/keybank.php';
require_once __DIR__ . '/import/capital_one.php';

const TRANSACTION_IMPORT_MAX_REQUEST_BYTES = 6 * 1024 * 1024;

function transaction_import_json(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_THROW_ON_ERROR);
    exit;
}

/** Validate PHP's upload metadata and parse only its authenticated temporary file. */
function transaction_import_uploaded_rows(): array
{
    // PHP clears $_POST and $_FILES when post_max_size is exceeded. The header
    // token remains available, so an authenticated oversized request still gets 413.
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > TRANSACTION_IMPORT_MAX_REQUEST_BYTES) {
        throw new LengthException('Import limit exceeded.', 413);
    }
    $contentType = trim($_SERVER['CONTENT_TYPE'] ?? '');
    if ($contentType === '' && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) === 0
        && $_FILES === [] && $_POST === []) {
        throw new InvalidArgumentException('No file provided.', 400);
    }
    if (!preg_match('~^multipart/form-data(?:\s*;|$)~i', $contentType)) {
        transaction_import_json(['error' => 'Content-Type must be multipart/form-data.'], 415);
    }
    if (array_diff(array_keys($_POST), ['bank'])) {
        throw new InvalidArgumentException('Invalid import request.', 400);
    }
    $bank = $_POST['bank'] ?? 'keybank';
    if (!is_string($bank) || !in_array($bank, ['keybank', 'capital_one'], true)) {
        throw new InvalidArgumentException('Unsupported bank.', 400);
    }

    if ($_FILES === []) {
        throw new InvalidArgumentException('No file provided.', 400);
    }
    if (count($_FILES) !== 1 || !isset($_FILES['file']) || !is_array($_FILES['file'])) {
        throw new InvalidArgumentException('Invalid file upload.', 400);
    }
    $file = $_FILES['file'];
    if (!is_int($file['error'] ?? null) || !is_int($file['size'] ?? null)
        || !is_string($file['name'] ?? null) || !is_string($file['tmp_name'] ?? null)) {
        // Reject file[] and nested metadata instead of coercing arrays to strings.
        throw new InvalidArgumentException('Invalid file upload.', 400);
    }
    switch ($file['error']) {
        case UPLOAD_ERR_NO_FILE:
            throw new InvalidArgumentException('No file provided.', 400);
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            throw new LengthException('Import limit exceeded.', 413);
        case UPLOAD_ERR_NO_TMP_DIR:
        case UPLOAD_ERR_CANT_WRITE:
        case UPLOAD_ERR_EXTENSION:
            throw new RuntimeException('Upload storage unavailable.');
        case UPLOAD_ERR_OK:
            break;
        default:
            throw new InvalidArgumentException('Invalid file upload.', 400);
    }
    $maxBytes = $bank === 'capital_one' ? IMPORT_CSV_MAX_BYTES : KEYBANK_CSV_MAX_BYTES;
    if ($file['size'] > $maxBytes) {
        throw new LengthException('Import limit exceeded.', 413);
    }
    if (str_contains($file['name'], "\0") || strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'csv') {
        throw new InvalidArgumentException('File must have a .csv extension.', 400);
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        throw new InvalidArgumentException('Invalid file upload.', 400);
    }

    // Never use the filename or client MIME type as a path or format guarantee.
    // PHP removes the upload at request end; no retained or publicly served copy exists.
    $stream = @fopen($file['tmp_name'], 'rb');
    if ($stream === false) {
        throw new RuntimeException('Could not open upload.');
    }
    try {
        return $bank === 'capital_one' ? capital_one_parse_csv($stream) : keybank_parse_csv($stream);
    } finally {
        fclose($stream);
    }
}

/** Map Capital One purchases once per batch; preserve income and excluded payments. */
function transaction_import_capital_one_categories(PDO $connection, array $rows): array
{
    $categoryMap = null;
    foreach ($rows as $index => $row) {
        $bankCategory = $row['bank_category'];
        if ($row['category'] === 'Income' || $bankCategory === null || $bankCategory === 'Payment/Credit') {
            continue;
        }
        if ($categoryMap === null) {
            $categoryMap = [];
            $statement = $connection->query('SELECT bank_category, category FROM category_map');
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $mapping) {
                $categoryMap[mb_strtolower($mapping['bank_category'], 'UTF-8')] = $mapping['category'];
            }
        }
        $rows[$index]['category'] = $categoryMap[mb_strtolower($bankCategory, 'UTF-8')] ?? 'Other';
    }
    return $rows;
}

/** Append atomically with session-derived ownership. Existing callers default to KeyBank. */
function transaction_import_insert(PDO $connection, int $userId, array $rows, string $bank = 'keybank'): int
{
    $connection->beginTransaction();
    try {
        if ($bank === 'capital_one') {
            $rows = transaction_import_capital_one_categories($connection, $rows);
        }
        $statement = $connection->prepare(
            'INSERT INTO transactions
                (user_id, transaction_date, posted_date, card_no, merchant, description,
                 bank_category, category, amount, currency, source)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($rows as $row) {
            $statement->execute([
                $userId, $row['transaction_date'], $row['posted_date'], $row['card_no'],
                $row['merchant'], $row['description'], $row['bank_category'], $row['category'],
                $row['amount'], $row['currency'], $row['source'],
            ]);
        }
        $connection->commit();
    } catch (Throwable $error) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        throw $error;
    }
    return count($rows);
}

function transaction_import_handle_request(string $method): never
{
    if ($method !== 'POST') {
        header('Allow: POST');
        transaction_import_json(['error' => 'Method not allowed.'], 405);
    }
    $userId = auth_user_id();
    if ($userId === null) {
        transaction_import_json(['error' => 'Authentication required.'], 401);
    }
    try {
        if (!auth_csrf_valid_request()) {
            transaction_import_json(['error' => 'Invalid CSRF token.'], 403);
        }

        $rows = transaction_import_uploaded_rows();
        // Rejected uploads never need a database connection.
        if (!is_file(__DIR__ . '/../config.php')) {
            throw new RuntimeException('Database configuration unavailable.');
        }
        require_once __DIR__ . '/db.php';
        // The upload validator has already checked the bank field and its type.
        $imported = transaction_import_insert(db(), $userId, $rows, $_POST['bank'] ?? 'keybank');
        transaction_import_json(['imported' => $imported], 201);
    } catch (LengthException $error) {
        transaction_import_json(['error' => 'Import limit exceeded.'], 413);
    } catch (InvalidArgumentException $error) {
        transaction_import_json(['error' => $error->getMessage()], 400);
    } catch (Throwable $error) {
        // Driver messages can contain statement data. Log the failure type only.
        error_log('Slushie transaction import failed (' . get_class($error) . ').');
        transaction_import_json(['error' => 'Import temporarily unavailable.'], 503);
    }
}
