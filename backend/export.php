<?php
/**
 * Slushie - Data export (Card #306, backend; user story #44).
 *
 * GET api/export.php lets the logged-in user download their own data:
 *
 *   ?type=transactions  every transaction, oldest first (date, then id)
 *                       date,merchant,description,category,amount,currency
 *   ?type=goals         every goal, finished or not
 *                       goal_name,term,target_amount,saved_amount,progress_percent,target_date
 *   ?type=milestones    the completed goals only
 *                       milestone_name,target_achieved,completed_on
 *   ?type=all           always one JSON download (slushie-export.json):
 *                       {"transactions": [...], "goals": [...], "milestones": [...]}
 *   ?view=summary       plain JSON for the export screen:
 *                       {"transactionsCount": 2, "goalsCount": 1, "milestonesCount": 1,
 *                        "goals": [{"name", "progressPercent"}], "milestones": [{"name", "completedOn"}]}
 *                       (goals = not completed, milestones = completed)
 *
 * &format=csv (the default) downloads transactions, goals or milestones as a
 * CSV file with Content-Disposition: attachment. &format=json answers with
 * plain JSON instead (no Content-Disposition), e.g. {"transactions": [...]}.
 * JSON entries use the CSV column names as keys; transactions also get their
 * "id" (a number) first. A CSV with no rows is still 200 with just its header.
 *
 *   400 {"error": "Unknown export type."}  missing/unknown type, unknown view or unknown format
 *   401 {"error": "Authentication required."}
 *
 * Goal maths (saved amount, progress, completed date) comes from
 * goals_fetch_all() in backend/goals.php and is not repeated here.
 * Transaction amounts are the stored amount and currency, not converted.
 *
 * In CSV output, text cells (merchant, description, category, goal names)
 * that start with =, +, - or @ get a leading single quote so spreadsheets do
 * not run them as formulas. Amounts and dates are left as they are. JSON
 * output carries the raw values.
 *
 * The user is taken from the session only, and every query is a prepared
 * statement scoped to that user. Called by api/export.php (GET only).
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/money.php';
require_once __DIR__ . '/goals.php';

const EXPORT_UNKNOWN_TYPE = 'Unknown export type.';

/** Header line of each CSV download, also the keys of the JSON entries. */
const EXPORT_COLUMNS = [
    'transactions' => ['date', 'merchant', 'description', 'category', 'amount', 'currency'],
    'goals' => ['goal_name', 'term', 'target_amount', 'saved_amount', 'progress_percent', 'target_date'],
    'milestones' => ['milestone_name', 'target_achieved', 'completed_on'],
];

/** Text columns that get formula-injection protection in CSV output. */
const EXPORT_TEXT_COLUMNS = ['merchant', 'description', 'category', 'goal_name', 'milestone_name'];

/** Download file name for each type. */
const EXPORT_FILENAMES = [
    'transactions' => 'slushie-transactions.csv',
    'goals' => 'slushie-goals.csv',
    'milestones' => 'slushie-milestones.csv',
    'all' => 'slushie-export.json',
];

const EXPORT_FORMATS = ['csv', 'json'];

/** Stops spreadsheet formula injection: a text cell starting with = + - @ gets a leading quote. */
function export_text_cell(string $value): string
{
    return ($value !== '' && strpbrk($value[0], '=+-@') !== false) ? "'" . $value : $value;
}

/** Stored decimal with exactly 2 decimals, e.g. "12" -> "12.00". */
function export_amount(mixed $value): string
{
    return money_round((string) $value, 2);
}

/** YYYY-MM-DD from a DATE value, or '' when it is null. */
function export_date(mixed $value): string
{
    return $value === null ? '' : substr((string) $value, 0, 10);
}

/** Every transaction the user owns, oldest first: "id" then the CSV columns. */
function export_transaction_rows(PDO $connection, int $userId): array
{
    $query = $connection->prepare(
        'SELECT id, transaction_date, merchant, description, category, amount, currency
           FROM transactions
          WHERE user_id = ?
          ORDER BY transaction_date ASC, id ASC'
    );
    $query->execute([$userId]);

    $rows = [];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $rows[] = [
            'id' => (int) $row['id'],
            'date' => export_date($row['transaction_date']),
            'merchant' => (string) $row['merchant'],
            'description' => $row['description'] === null ? '' : (string) $row['description'],
            'category' => (string) $row['category'],
            'amount' => export_amount($row['amount']),
            'currency' => (string) $row['currency'],
        ];
    }
    return $rows;
}

/** All goals, finished and not, keyed by the CSV columns. */
function export_goal_rows(array $goals): array
{
    $rows = [];
    foreach ($goals as $goal) {
        $rows[] = [
            'goal_name' => (string) $goal['name'],
            'term' => (string) $goal['term'],
            'target_amount' => export_amount($goal['targetAmount']),
            'saved_amount' => export_amount($goal['savedAmount']),
            'progress_percent' => (int) $goal['progressPercent'],
            'target_date' => export_date($goal['targetDate']),
        ];
    }
    return $rows;
}

/** Completed goals only, keyed by the CSV columns. */
function export_milestone_rows(array $goals): array
{
    $rows = [];
    foreach ($goals as $goal) {
        if ($goal['isCompleted']) {
            $rows[] = [
                'milestone_name' => (string) $goal['name'],
                'target_achieved' => export_amount($goal['targetAmount']),
                'completed_on' => export_date($goal['completedOn']),
            ];
        }
    }
    return $rows;
}

/** Data for the export screen: counts, open goals and milestones met. */
function export_summary(PDO $connection, int $userId): array
{
    $count = $connection->prepare('SELECT COUNT(*) FROM transactions WHERE user_id = ?');
    $count->execute([$userId]);

    $goals = [];
    $milestones = [];
    foreach (goals_fetch_all($connection, $userId) as $goal) {
        if ($goal['isCompleted']) {
            $milestones[] = ['name' => $goal['name'], 'completedOn' => $goal['completedOn']];
        } else {
            $goals[] = ['name' => $goal['name'], 'progressPercent' => $goal['progressPercent']];
        }
    }

    return [
        'transactionsCount' => (int) $count->fetchColumn(),
        'goalsCount' => count($goals),
        'milestonesCount' => count($milestones),
        'goals' => $goals,
        'milestones' => $milestones,
    ];
}

/** Rows for one type, or all three lists for ?type=all. */
function export_build(PDO $connection, int $userId, string $type): array
{
    if ($type === 'transactions') {
        return export_transaction_rows($connection, $userId);
    }
    $goals = goals_fetch_all($connection, $userId);
    if ($type === 'goals') {
        return export_goal_rows($goals);
    }
    if ($type === 'milestones') {
        return export_milestone_rows($goals);
    }
    return [
        'transactions' => export_transaction_rows($connection, $userId),
        'goals' => export_goal_rows($goals),
        'milestones' => export_milestone_rows($goals),
    ];
}

function export_json_error(int $status, string $message): void
{
    http_response_code($status);
    echo json_encode(['error' => $message]);
}

/**
 * Writes the header line and rows with fputcsv, so commas, quotes and new
 * lines stay inside their cell. Only the CSV columns are written (no id), and
 * text cells get formula-injection protection.
 */
function export_write_csv(array $columns, array $rows): void
{
    $out = fopen('php://output', 'w');
    // Empty escape character: plain RFC 4180 quoting ("" inside a quoted cell).
    fputcsv($out, $columns, ',', '"', '');
    foreach ($rows as $row) {
        $cells = [];
        foreach ($columns as $column) {
            $value = (string) $row[$column];
            $cells[] = in_array($column, EXPORT_TEXT_COLUMNS, true) ? export_text_cell($value) : $value;
        }
        fputcsv($out, $cells, ',', '"', '');
    }
    fclose($out);
}

function export_handle_request(): void
{
    // Identity comes from the session only. No user id is read from the URL.
    $userId = auth_user_id();

    // Set after the session starts, because session_start() sends its own
    // Cache-Control header that would otherwise replace this one.
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');

    if ($userId === null) {
        export_json_error(401, 'Authentication required.');
        return;
    }

    $view = $_GET['view'] ?? null;
    $type = $_GET['type'] ?? null;
    $format = $_GET['format'] ?? 'csv';
    if (!is_string($format) || !in_array($format, EXPORT_FORMATS, true)) {
        export_json_error(400, EXPORT_UNKNOWN_TYPE);
        return;
    }
    if ($view !== null) {
        if ($view !== 'summary') {
            export_json_error(400, EXPORT_UNKNOWN_TYPE);
            return;
        }
    } elseif (!is_string($type) || !array_key_exists($type, EXPORT_FILENAMES)) {
        export_json_error(400, EXPORT_UNKNOWN_TYPE);
        return;
    }

    // Everything is read before any download header is sent, so a database
    // failure can still answer with a plain JSON 500.
    try {
        $connection = db();
        $data = $view !== null ? export_summary($connection, $userId) : export_build($connection, $userId, $type);
    } catch (Throwable $ex) {
        // Never leak the driver message; it carries the database name/user.
        error_log('Slushie export error: ' . $ex->getMessage());
        export_json_error(500, 'Something went wrong. Please try again.');
        return;
    }

    $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
    if ($view !== null) {
        echo json_encode($data, $flags);
        return;
    }

    // type=all is always the JSON download, whatever the format.
    if ($type === 'all') {
        header('Content-Disposition: attachment; filename="' . EXPORT_FILENAMES['all'] . '"');
        echo json_encode($data, $flags | JSON_PRETTY_PRINT);
        return;
    }

    if ($format === 'json') {
        echo json_encode([$type => $data], $flags);
        return;
    }

    header('Content-Disposition: attachment; filename="' . EXPORT_FILENAMES[$type] . '"');
    header('Content-Type: text/csv; charset=utf-8');
    export_write_csv(EXPORT_COLUMNS[$type], $data);
}
