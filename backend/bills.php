<?php
declare(strict_types=1);

require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/db.php';

function bills_json(mixed $data, int $status = 200): void
{
    http_response_code($status);
    if ($status !== 204) {
        echo json_encode($data, JSON_UNESCAPED_SLASHES);
    }
}

function bills_error(int $status, string $message): never
{
    bills_json(['error' => $message], $status);
    exit;
}

function bills_positive_int(mixed $value, string $field): int
{
    if (!is_string($value) || !preg_match('/^[1-9][0-9]*$/', $value)) {
        bills_error(400, "$field must be a positive integer.");
    }

    $number = filter_var($value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 2147483647],
    ]);
    if ($number === false) {
        bills_error(400, "$field must be a positive integer.");
    }
    return $number;
}

function bills_input(): array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (!is_string($contentType) || !preg_match('~^application/json(?:\s*;|$)~i', trim($contentType))) {
        bills_error(415, 'Content-Type must be application/json.');
    }

    try {
        $input = json_decode((string) file_get_contents('php://input'), false, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        bills_error(400, 'Request body must be a JSON object.');
    }
    if (!$input instanceof stdClass) {
        bills_error(400, 'Request body must be a JSON object.');
    }

    return get_object_vars($input);
}

function bills_fields(array $input, bool $creating): array
{
    $allowed = ['name', 'amount', 'dueDate'];
    if (!$input || array_diff(array_keys($input), $allowed)) {
        bills_error(400, 'Provide only bill fields: name, amount, dueDate.');
    }
    if ($creating && count($input) !== 3) {
        bills_error(400, 'name, amount, and dueDate are required.');
    }

    $fields = [];
    if (array_key_exists('name', $input)) {
        $name = $input['name'];
        if (!is_string($name) || trim($name) === '' || mb_strlen(trim($name), 'UTF-8') > 255) {
            bills_error(400, 'name must be 1 to 255 characters.');
        }
        $fields['name'] = trim($name);
    }

    if (array_key_exists('amount', $input)) {
        $amount = $input['amount'];
        if (!is_string($amount) && !is_int($amount) && !is_float($amount)) {
            bills_error(400, 'amount must be a positive value with at most two decimal places.');
        }
        $amount = (string) $amount;
        if (!preg_match('/^(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?$/', $amount)) {
            bills_error(400, 'amount must be a positive value with at most two decimal places.');
        }
        [$whole, $cents] = array_pad(explode('.', $amount, 2), 2, '');
        $amount = $whole . '.' . str_pad($cents, 2, '0');
        if ($amount === '0.00') {
            bills_error(400, 'amount must be greater than zero.');
        }
        $fields['amount'] = $amount;
    }

    if (array_key_exists('dueDate', $input)) {
        $date = $input['dueDate'];
        if (!is_string($date) || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $date, $parts)
            || (int) $parts[1] < 1000
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            bills_error(400, 'dueDate must be a real date in YYYY-MM-DD format.');
        }
        $fields['due_date'] = $date;
    }

    return $fields;
}

function bills_row(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => $row['name'],
        'amount' => $row['amount'],
        'dueDate' => $row['due_date'],
    ];
}

function bills_find(PDO $connection, int $userId, int $id): ?array
{
    $query = $connection->prepare(
        'SELECT id, name, amount, due_date FROM bills WHERE id = :id AND user_id = :user_id'
    );
    $query->execute(['id' => $id, 'user_id' => $userId]);
    $row = $query->fetch();
    return is_array($row) ? bills_row($row) : null;
}

function bills_handle_request(string $method): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    $userId = auth_user_id();
    if ($userId === null) {
        bills_error(401, 'Authentication required.');
    }

    if ($method === 'GET') {
        $view = $_GET['view'] ?? null;
        if ($view !== null && $view !== 'upcoming') {
            bills_error(400, 'view must be upcoming.');
        }
        if ($view === null && array_key_exists('limit', $_GET)) {
            bills_error(400, 'limit is only available for the upcoming view.');
        }
        $limit = array_key_exists('limit', $_GET)
            ? bills_positive_int($_GET['limit'], 'limit')
            : null;
    } else {
        $id = in_array($method, ['PATCH', 'DELETE'], true)
            ? bills_positive_int($_GET['id'] ?? null, 'id')
            : null;
        $fields = in_array($method, ['POST', 'PATCH'], true)
            ? bills_fields(bills_input(), $method === 'POST')
            : [];
    }

    try {
        $connection = db();
        if ($method === 'GET') {
            $sql = 'SELECT id, name, amount, due_date FROM bills WHERE user_id = :user_id';
            if ($view === 'upcoming') {
                $sql .= ' AND due_date >= :today';
            }
            $sql .= ' ORDER BY due_date ASC, id ASC';
            if ($limit !== null) {
                $sql .= ' LIMIT :row_limit';
            }
            $query = $connection->prepare($sql);
            $query->bindValue(':user_id', $userId, PDO::PARAM_INT);
            if ($view === 'upcoming') {
                $today = (new DateTimeImmutable('today', new DateTimeZone('America/New_York')))->format('Y-m-d');
                $query->bindValue(':today', $today);
            }
            if ($limit !== null) {
                $query->bindValue(':row_limit', $limit, PDO::PARAM_INT);
            }
            $query->execute();
            bills_json(array_map('bills_row', $query->fetchAll()));
            return;
        }

        if ($method === 'POST') {
            $query = $connection->prepare(
                'INSERT INTO bills (user_id, name, amount, due_date) VALUES (:user_id, :name, :amount, :due_date)'
            );
            $query->execute(['user_id' => $userId] + $fields);
            $bill = bills_find($connection, $userId, (int) $connection->lastInsertId());
            if ($bill === null) {
                throw new RuntimeException('Created bill could not be read.');
            }
            bills_json($bill, 201);
            return;
        }

        if ($method === 'PATCH') {
            $assignments = [];
            foreach (array_keys($fields) as $field) {
                $assignments[] = "$field = :$field";
            }
            $query = $connection->prepare(
                'UPDATE bills SET ' . implode(', ', $assignments) . ' WHERE id = :id AND user_id = :user_id'
            );
            $query->execute($fields + ['id' => $id, 'user_id' => $userId]);
            $bill = bills_find($connection, $userId, $id);
            if ($bill === null) {
                bills_error(404, 'Bill not found.');
            }
            bills_json($bill);
            return;
        }

        $query = $connection->prepare('DELETE FROM bills WHERE id = :id AND user_id = :user_id');
        $query->execute(['id' => $id, 'user_id' => $userId]);
        if ($query->rowCount() === 0) {
            bills_error(404, 'Bill not found.');
        }
        bills_json(null, 204);
    } catch (Throwable $error) {
        error_log('Slushie bills database error: ' . $error->getMessage());
        bills_error(503, 'Bills are temporarily unavailable.');
    }
}
