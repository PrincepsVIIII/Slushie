<?php
declare(strict_types=1);

require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/money.php';

// Send the user back to the add form with a short code saying what happened
function transactions_back(string $query): never
{
    header('Location: ' . auth_base_path() . '/frontend/add_transaction.php?' . $query, true, 303);
    exit;
}

function transactions_wants_json(): bool
{
    return str_contains(strtolower(($_SERVER['CONTENT_TYPE'] ?? '') . ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');
}

function transactions_error(string $code, int $status = 400, ?string $message = null): never
{
    if (transactions_wants_json()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        http_response_code($status);
        echo json_encode(['error' => $message ?? "Invalid $code."]);
        exit;
    }
    transactions_back('error=' . $code);
}

function transactions_handle_create(): void
{
    $userId = auth_user_id();
    if ($userId === null) {
        if (transactions_wants_json()) {
            transactions_error('auth', 401, 'Authentication required.');
        }
        auth_require_login();
    }
    $input = $_POST;
    if (str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
        try {
            $body = json_decode((string) file_get_contents('php://input'), false, 512, JSON_THROW_ON_ERROR);
            if (!$body instanceof stdClass) {
                throw new JsonException();
            }
            $input = get_object_vars($body);
        } catch (JsonException $error) {
            transactions_error('body', 400, 'Request body must be a JSON object.');
        }
    }

    // Read and tidy the form fields
    $date        = trim((string) ($input['transaction_date'] ?? ''));
    $merchant    = trim((string) ($input['merchant'] ?? ''));
    $description = trim((string) ($input['description'] ?? ''));

    // Date must be a real YYYY-MM-DD date
    $parsed = DateTime::createFromFormat('!Y-m-d', $date);
    if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
        transactions_error('date');
    }

    // Merchant is required and must fit the column
    if ($merchant === '' || mb_strlen($merchant, 'UTF-8') > 255) {
        transactions_error('merchant');
    }

    // Description is optional: save NULL when empty, never the text "No Description"
    if (mb_strlen($description, 'UTF-8') > 255) {
        transactions_error('description');
    }
    $description = $description === '' ? null : $description;

    try {
        $connection = db();
        $currency = money_user_currency($connection, $userId);
        $money = money_amount_fields($connection, $input, $currency);
        if (!$money) {
            transactions_error('amount');
        }
        // Prepared statement: the ? placeholders keep input as plain data, so O'BRIENS and DROP TABLE text are safe
        $stmt = $connection->prepare(
            "INSERT INTO transactions (user_id, transaction_date, merchant, description, amount, currency, category, source)
             VALUES (?, ?, ?, ?, ?, ?, 'Other', 'manual')"
        );
        $stmt->execute([$userId, $date, $merchant, $description, $money['amount'], $currency]);
        if (transactions_wants_json()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            http_response_code(201);
            echo json_encode(['id' => (int) $connection->lastInsertId()] + $money + [
                'displayCurrency' => $currency, 'displayAmount' => $money['amount'],
            ]);
            return;
        }
    } catch (InvalidArgumentException $error) {
        transactions_error($error->getCode() === 409 ? 'currency' : 'amount',
            $error->getCode() === 409 ? 409 : 400, $error->getMessage());
    } catch (Throwable $error) {
        transactions_error('server', 503);
    }

    transactions_back('added=1');
}
