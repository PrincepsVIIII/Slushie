<?php
declare(strict_types=1);

/**
 * Slushie - Monthly statement API (card #249, blocks user story #116).
 *
 * GET api/statement.php                      PDF of this month's statement
 * GET api/statement.php?month=YYYY-MM        PDF of that month's statement
 * add &format=json to either one to get the same statement as JSON
 *
 * A statement lists the user's budgets (with what was spent in each one that
 * month) and every spending transaction in the month, in the user's currency.
 * Income and card payments ('Payment/Credit') are not spending, so they are
 * left out, matching budgets.php. totalSpent is the sum of the listed
 * transactions. Every query is a prepared statement scoped to the logged-in user.
 *
 * The PDF is written by hand (no libraries): letter-size pages, Helvetica,
 * with a new page added whenever the transaction list runs past the bottom.
 */

require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/money.php';

function statement_json(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    exit;
}

/** First day of the requested month (or this month), or null when the month is invalid. */
function statement_month(mixed $value, ?DateTimeImmutable $today = null): ?DateTimeImmutable
{
    $zone = new DateTimeZone('America/New_York');
    if ($value === null || $value === '') {
        $today ??= new DateTimeImmutable('today', $zone);
        return $today->modify('first day of this month');
    }
    if (!is_string($value) || !preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/D', $value, $parts)) {
        return null;
    }
    return new DateTimeImmutable($parts[1] . '-' . $parts[2] . '-01', $zone);
}

/** Round a DECIMAL string from MySQL to the currency's precision, as a float. */
function statement_amount(mixed $value, int $precision): float
{
    if ($value === null) {
        // A failed currency conversion must not silently become zero.
        throw new RuntimeException('Could not convert an amount to the selected currency.');
    }
    return (float) money_round((string) $value, $precision);
}

/** The statement for one month: budgets with spending, and the month's spending transactions. */
function statement_build(PDO $connection, int $userId, DateTimeImmutable $start): array
{
    $end = $start->modify('+1 month');
    $currency = money_user_currency($connection, $userId);
    $precision = money_currency($currency)['precision'];
    $spending = "category <> 'Income' AND (bank_category IS NULL OR bank_category <> 'Payment/Credit')";

    $convertTx = money_sql_convert('amount', 'currency', $currency);
    $query = $connection->prepare(
        "SELECT transaction_date, merchant, category, {$convertTx} AS amount
         FROM transactions
         WHERE user_id = ? AND transaction_date >= ? AND transaction_date < ? AND {$spending}
         ORDER BY transaction_date, id"
    );
    $query->execute([$userId, $start->format('Y-m-d'), $end->format('Y-m-d')]);

    $transactions = [];
    $total = 0.0;
    $spentBy = [];
    foreach ($query->fetchAll() as $row) {
        $amount = statement_amount($row['amount'], $precision);
        $category = (string) $row['category'];
        $transactions[] = [
            'date' => (string) $row['transaction_date'],
            'merchant' => (string) $row['merchant'],
            'category' => $category,
            'amount' => $amount,
        ];
        $total += $amount;
        $spentBy[$category] = ($spentBy[$category] ?? 0.0) + $amount;
    }

    $convertBudget = money_sql_convert('amount', 'currency', $currency);
    $query = $connection->prepare(
        "SELECT category, {$convertBudget} AS amount FROM budgets WHERE user_id = ? ORDER BY category"
    );
    $query->execute([$userId]);
    $budgets = [];
    foreach ($query->fetchAll() as $row) {
        $budget = statement_amount($row['amount'], $precision);
        $spent = round($spentBy[(string) $row['category']] ?? 0.0, $precision);
        $budgets[] = [
            'category' => (string) $row['category'],
            'budget' => $budget,
            'spent' => $spent,
            'left' => round($budget - $spent, $precision),
        ];
    }

    return [
        'month' => $start->format('Y-m'),
        'currency' => $currency,
        'totalSpent' => round($total, $precision),
        'budgets' => $budgets,
        'transactions' => $transactions,
    ];
}

/** Text for the PDF's built-in Helvetica font (Windows-1252), with PDF special characters escaped. */
function statement_pdf_text(string $text): string
{
    $encoded = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
    $encoded = $encoded === false ? preg_replace('/[^\x20-\x7E]/', '?', $text) : $encoded;
    return strtr($encoded, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => ' ', "\n" => ' ']);
}

/** Shorten text so it fits in a table column. */
function statement_fit(string $text, int $max): string
{
    return mb_strlen($text) > $max ? mb_substr($text, 0, $max - 3) . '...' : $text;
}

/** Build the PDF bytes for a statement. */
function statement_pdf(array $s, string $username): string
{
    $money = fn(float $amount): string => money_format(number_format($amount, 2, '.', ''), $s['currency']);
    $monthName = (new DateTimeImmutable($s['month'] . '-01'))->format('F Y');

    $pages = [];
    $ops = '';
    $y = 0;
    $text = function (float $x, string $value, float $size = 10, bool $bold = false) use (&$ops, &$y): void {
        $font = $bold ? 'F2' : 'F1';
        $ops .= sprintf("BT /%s %.1f Tf %.2f %.2f Td (%s) Tj ET\n", $font, $size, $x, $y, statement_pdf_text($value));
    };
    $line = function () use (&$ops, &$y): void {
        $ops .= sprintf("0.75 G 0.5 w 54 %.2f m 558 %.2f l S 0 G\n", $y - 4, $y - 4);
    };
    $newPage = function () use (&$pages, &$ops, &$y, $text, $s, $monthName): void {
        if ($ops !== '') {
            $pages[] = $ops;
        }
        $ops = '';
        $y = 738;
        if ($pages !== []) {
            $text(54, 'Slushie statement for ' . $monthName . ' (continued)', 9);
            $y -= 24;
        }
    };
    $room = function (float $needed) use (&$y, $newPage): void {
        if ($y - $needed < 54) {
            $newPage();
        }
    };

    $newPage();
    $text(54, 'Slushie Monthly Statement', 20, true);
    $y -= 26;
    $text(54, $monthName, 14, true);
    $y -= 18;
    $text(54, 'Account: ' . $username . '   Currency: ' . $s['currency'], 10);
    $y -= 16;
    $text(54, 'Total spent: ' . $money($s['totalSpent']), 12, true);
    $y -= 32;

    $text(54, 'Budgets', 14, true);
    $y -= 20;
    if ($s['budgets'] === []) {
        $text(54, 'No budgets set.', 10);
        $y -= 16;
    } else {
        foreach ([[54, 'Category'], [250, 'Budget'], [360, 'Spent'], [470, 'Left']] as [$x, $label]) {
            $text($x, $label, 10, true);
        }
        $line();
        $y -= 16;
        foreach ($s['budgets'] as $b) {
            $room(16);
            $text(54, statement_fit($b['category'], 32));
            $text(250, $money($b['budget']));
            $text(360, $money($b['spent']));
            $text(470, $money($b['left']));
            $y -= 16;
        }
    }
    $y -= 20;

    $room(60);
    $text(54, 'Transactions', 14, true);
    $y -= 20;
    if ($s['transactions'] === []) {
        $text(54, 'No transactions this month.', 10);
    } else {
        $header = function () use ($text, $line, &$y): void {
            foreach ([[54, 'Date'], [130, 'Merchant'], [330, 'Category'], [460, 'Amount']] as [$x, $label]) {
                $text($x, $label, 10, true);
            }
            $line();
            $y -= 16;
        };
        $header();
        foreach ($s['transactions'] as $t) {
            if ($y - 16 < 54) {
                $newPage();
                $header();
            }
            $text(54, $t['date']);
            $text(130, statement_fit($t['merchant'], 34));
            $text(330, statement_fit($t['category'], 22));
            $text(460, $money($t['amount']));
            $y -= 16;
        }
    }
    $pages[] = $ops;

    // Assemble the objects: 1 catalog, 2 page tree, 3-4 fonts, then a page + content per page.
    $count = count($pages);
    $objects = [];
    $kids = [];
    for ($i = 0; $i < $count; $i++) {
        $kids[] = (5 + 2 * $i) . ' 0 R';
    }
    $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $count . ' >>';
    $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
    $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
    foreach ($pages as $i => $content) {
        $content .= sprintf("BT /F1 8.0 Tf 54.00 30.00 Td (%s) Tj ET\n",
            statement_pdf_text('Page ' . ($i + 1) . ' of ' . $count));
        $pageId = 5 + 2 * $i;
        $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] '
            . '/Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . ($pageId + 1) . ' 0 R >>';
        $objects[$pageId + 1] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "endstream";
    }

    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [];
    foreach ($objects as $id => $body) {
        $offsets[$id] = strlen($pdf);
        $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= 'xref' . "\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
    foreach ($offsets as $offset) {
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }
    $pdf .= 'trailer' . "\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
    return $pdf;
}

function statement_handle_request(string $method): void
{
    if ($method !== 'GET') {
        header('Allow: GET');
        statement_json(['error' => 'Method not allowed.'], 405);
    }

    $userId = auth_user_id();
    if ($userId === null) {
        statement_json(['error' => 'Authentication required.'], 401);
    }

    $start = statement_month($_GET['month'] ?? null);
    if ($start === null) {
        statement_json(['error' => 'Month must look like YYYY-MM.'], 400);
    }

    try {
        $connection = db();
        $statement = statement_build($connection, $userId, $start);
        if (($_GET['format'] ?? '') === 'json') {
            statement_json($statement);
        }
        $query = $connection->prepare('SELECT username FROM users WHERE id = ?');
        $query->execute([$userId]);
        $pdf = statement_pdf($statement, (string) $query->fetchColumn());
    } catch (Throwable $error) {
        error_log('Slushie statement error: ' . $error->getMessage());
        statement_json(['error' => 'Your statement is temporarily unavailable.'], 500);
    }

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="slushie-statement-' . $statement['month'] . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    header('Cache-Control: no-store');
    echo $pdf;
}
