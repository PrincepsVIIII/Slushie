<?php
declare(strict_types=1);

require_once __DIR__ . '/csv.php';
require_once __DIR__ . '/../money.php';

const CAPITAL_ONE_CSV_CARD_HEADER = [
    'transaction date', 'posted date', 'card no.', 'description', 'category', 'debit', 'credit',
];
const CAPITAL_ONE_CSV_CHECKING_HEADER = [
    'account number', 'transaction description', 'transaction date',
    'transaction type', 'transaction amount', 'balance',
];

/**
 * Parse a native Capital One card or checking export from a caller-owned stream.
 * Consume from the current position; never rewind, close, or retain the upload.
 * No database, session, HTTP, or filesystem-write side effects occur. Checking
 * account numbers/balances are discarded. Card bank categories are retained for
 * category_map lookup at insertion time; the parser defaults purchases to Other.
 *
 * @param resource $stream
 * @return list<array{transaction_date: string, posted_date: ?string, card_no: ?string,
 *     merchant: string, description: string, bank_category: ?string, category: string,
 *     amount: string, currency: string, source: string}>
 * @throws InvalidArgumentException Invalid CSV or transaction data (code 400).
 * @throws LengthException File, record, or transaction limit exceeded (code 413).
 * @throws RuntimeException The input stream could not be read.
 */
function capital_one_parse_csv($stream): array
{
    $csv = import_csv_read($stream);
    $header = null;
    $rows = [];
    foreach (import_csv_records($csv) as $record) {
        if (trim($record) === '') {
            continue;
        }
        // Strict quoting is checked by the shared scanner; disable backslash escapes.
        $fields = array_map(static fn ($field): string => trim((string) $field),
            str_getcsv($record, ',', '"', ''));
        if ($header === null) {
            $header = array_map('strtolower', $fields);
            if ($header !== CAPITAL_ONE_CSV_CARD_HEADER && $header !== CAPITAL_ONE_CSV_CHECKING_HEADER) {
                throw new InvalidArgumentException('Invalid CSV format.', 400);
            }
            continue;
        }
        if (count($fields) !== count($header)) {
            throw new InvalidArgumentException('Invalid CSV format.', 400);
        }
        if (count($rows) >= IMPORT_CSV_MAX_ROWS) {
            throw new LengthException('Import limit exceeded.', 413);
        }
        $rows[] = capital_one_csv_transaction($fields, $header === CAPITAL_ONE_CSV_CHECKING_HEADER);
    }
    if ($rows === []) {
        throw new InvalidArgumentException('Invalid CSV format.', 400);
    }
    return $rows;
}

/** Normalize one structurally validated record with already-trimmed fields. */
function capital_one_csv_transaction(array $fields, bool $checking): array
{
    $description = $fields[$checking ? 1 : 3];
    if ($description === '' || mb_strlen($description, 'UTF-8') > 255) {
        throw new InvalidArgumentException('Invalid CSV format.', 400);
    }
    $postedDate = null;
    $cardNo = null;
    $bankCategory = null;
    $category = 'Other';

    if ($checking) {
        $date = capital_one_csv_date($fields[2], true);
        $type = strtolower($fields[3]);
        if ($type !== 'debit' && $type !== 'credit') {
            throw new InvalidArgumentException('Invalid CSV format.', 400);
        }
        $amount = capital_one_csv_amount($fields[4]);
        $credit = $type === 'credit';

        // Match a copy only, retaining punctuation/case/internal whitespace as data.
        $match = strtoupper(preg_replace('/\s+/u', ' ', $description));
        if ($match === 'WITHDRAWAL FROM CAPITAL ONE MOBILE PMT') {
            $bankCategory = 'Payment/Credit';
        } elseif ($credit && $amount !== '0.00'
            && ($match === 'MONTHLY INTEREST PAID' || preg_match('/\bPAYROLL\b/', $match) === 1)) {
            $category = 'Income';
        }
    } else {
        $date = capital_one_csv_date($fields[0]);
        $postedDate = $fields[1] === '' ? null : capital_one_csv_date($fields[1]);
        if ($fields[2] !== '' && !preg_match('/^[0-9]{4}$/D', $fields[2])) {
            throw new InvalidArgumentException('Invalid CSV format.', 400);
        }
        $cardNo = $fields[2] === '' ? null : $fields[2];
        if (mb_strlen($fields[4], 'UTF-8') > 50) {
            throw new InvalidArgumentException('Invalid CSV format.', 400);
        }
        $bankCategory = $fields[4] === '' ? null : $fields[4];
        if (strcasecmp($bankCategory ?? '', 'Payment/Credit') === 0) {
            // The existing spending queries compare this marker exactly, including rewards.
            $bankCategory = 'Payment/Credit';
        }
        if (($fields[5] === '') === ($fields[6] === '')) {
            throw new InvalidArgumentException('Invalid CSV format.', 400);
        }
        $credit = $fields[6] !== '';
        $amount = capital_one_csv_amount($credit ? $fields[6] : $fields[5]);
    }

    // Expenses are positive; refunds/payments are negative; income remains positive.
    if ($credit && $category !== 'Income' && $amount !== '0.00') {
        $amount = '-' . $amount;
    }
    return [
        'transaction_date' => $date,
        'posted_date' => $postedDate,
        'card_no' => $cardNo,
        'merchant' => $description,
        'description' => $description,
        'bank_category' => $bankCategory,
        'category' => $category,
        'amount' => $amount,
        'currency' => 'USD',
        'source' => 'imported',
    ];
}

/** Native card dates are YYYY-MM-DD; native checking dates are MM/DD/YY (20YY). */
function capital_one_csv_date(string $value, bool $checking = false): string
{
    if ($checking) {
        if (!preg_match('~^([0-9]{2})/([0-9]{2})/([0-9]{2})$~D', $value, $parts)) {
            throw new InvalidArgumentException('Invalid CSV format.', 400);
        }
        [$year, $month, $day] = [2000 + (int) $parts[3], (int) $parts[1], (int) $parts[2]];
    } else {
        if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $parts)) {
            throw new InvalidArgumentException('Invalid CSV format.', 400);
        }
        [$year, $month, $day] = [(int) $parts[1], (int) $parts[2], (int) $parts[3]];
    }
    if ($year < 1000 || !checkdate($month, $day, $year)) {
        throw new InvalidArgumentException('Invalid CSV format.', 400);
    }
    return sprintf('%04d-%02d-%02d', $year, $month, $day);
}

/** Parse an unsigned USD magnitude without floating-point arithmetic or rounding. */
function capital_one_csv_amount(string $value): string
{
    // Debit/Credit supplies the direction, so signed input (including -0) is invalid.
    $amount = str_starts_with($value, '-') ? null : money_parse_amount($value, 'USD', true);
    if ($amount === null) {
        throw new InvalidArgumentException('Invalid CSV format.', 400);
    }
    return $amount;
}
