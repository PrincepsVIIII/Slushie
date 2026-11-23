<?php
declare(strict_types=1);

require_once __DIR__ . '/../money.php';

const KEYBANK_CSV_MAX_BYTES = 5 * 1024 * 1024;
const KEYBANK_CSV_MAX_ROWS = 10000;
const KEYBANK_CSV_MAX_RECORD_BYTES = 64 * 1024;
const KEYBANK_CSV_MAX_HEADER_RECORDS = 20;
const KEYBANK_CSV_HEADER = ['date', 'amount', 'description', 'ref.#'];
const KEYBANK_CSV_CARD_PAYMENTS = ['APPLECARD GSBANKPAYMENT', 'BEST BUY PAYMENT'];

/**
 * Parse a native KeyBank checking/savings export from the stream's current position.
 * The caller owns the readable stream; it is consumed, never rewound or closed here.
 * No database, session, HTTP, or filesystem-write side effects occur. Account metadata
 * and references are discarded. USD is the source currency, not a display preference.
 *
 * @param resource $stream
 * @return list<array{transaction_date: string, posted_date: null, card_no: null,
 *     merchant: string, description: string, bank_category: ?string, category: string,
 *     amount: string, currency: string, source: string}>
 * @throws InvalidArgumentException Invalid CSV/transaction data (code 400).
 * @throws LengthException File, record, or transaction limit exceeded (code 413).
 * @throws RuntimeException The input stream could not be read.
 */
function keybank_parse_csv($stream): array
{
    if (!is_resource($stream) || get_resource_type($stream) !== 'stream') {
        throw new InvalidArgumentException('Invalid CSV format.', 400);
    }
    $mode = stream_get_meta_data($stream)['mode'];
    if (!str_contains($mode, 'r') && !str_contains($mode, '+')) {
        throw new InvalidArgumentException('Invalid CSV format.', 400);
    }

    // Read at most one byte past the limit, including on streams without file sizes.
    $csv = @stream_get_contents($stream, KEYBANK_CSV_MAX_BYTES + 1);
    if ($csv === false) {
        throw new RuntimeException('Could not read CSV stream.');
    }
    if (strlen($csv) > KEYBANK_CSV_MAX_BYTES) {
        throw new LengthException('Import limit exceeded.', 413);
    }
    if (!mb_check_encoding($csv, 'UTF-8') || str_contains($csv, "\0")) {
        throw new InvalidArgumentException('Invalid CSV format.', 400);
    }
    if (str_starts_with($csv, "\xEF\xBB\xBF")) {
        $csv = substr($csv, 3);
    }

    $foundHeader = false;
    $recordNumber = 0;
    $rows = [];
    foreach (keybank_csv_records($csv) as $record) {
        $recordNumber++;
        if (!$foundHeader && $recordNumber > KEYBANK_CSV_MAX_HEADER_RECORDS) {
            throw new InvalidArgumentException('Invalid CSV format.', 400);
        }
        if (trim($record) === '') {
            continue;
        }

        // The scanner checks strict quoting first; PHP handles decoding quoted fields.
        // Explicitly disable PHP's proprietary backslash escape mechanism.
        $fields = str_getcsv($record, ',', '"', '');
        $isHeader = array_map(static fn ($field): string => strtolower(trim((string) $field)), $fields)
            === KEYBANK_CSV_HEADER;
        if (!$foundHeader) {
            $foundHeader = $isHeader;
            continue;
        }
        if ($isHeader || count($fields) !== 4) {
            throw new InvalidArgumentException('Invalid CSV format.', 400);
        }
        if (count($rows) >= KEYBANK_CSV_MAX_ROWS) {
            throw new LengthException('Import limit exceeded.', 413);
        }
        $rows[] = keybank_csv_transaction($fields);
    }

    if (!$foundHeader || $rows === []) {
        throw new InvalidArgumentException('Invalid CSV format.', 400);
    }
    return $rows;
}

/**
 * Yield bounded logical CSV records without accepting PHP's lenient quote recovery.
 * Commas/newlines inside quotes are data; doubled quotes are the only quote escape.
 * Record byte limits exclude the terminating LF/CRLF and include embedded newlines.
 *
 * @return Generator<int, string>
 */
function keybank_csv_records(string $csv): Generator
{
    $start = 0;
    $state = 'start'; // start of field, unquoted field, quoted field, or after a quote
    $length = strlen($csv);

    for ($offset = 0; $offset < $length; $offset++) {
        $char = $csv[$offset];
        if ($state !== 'quoted' && ($char === "\n" || $char === "\r")) {
            if ($char === "\r" && ($csv[$offset + 1] ?? '') !== "\n") {
                throw new InvalidArgumentException('Invalid CSV format.', 400);
            }
            yield substr($csv, $start, $offset - $start);
            if ($char === "\r") {
                $offset++;
            }
            $start = $offset + 1;
            $state = 'start';
            continue;
        }
        if ($offset - $start + 1 > KEYBANK_CSV_MAX_RECORD_BYTES) {
            throw new LengthException('Import limit exceeded.', 413);
        }

        switch ($state) {
            case 'start':
                if ($char === '"') {
                    $state = 'quoted';
                } elseif ($char !== ',') {
                    $state = 'unquoted';
                }
                break;
            case 'unquoted':
                if ($char === '"') {
                    throw new InvalidArgumentException('Invalid CSV format.', 400);
                }
                if ($char === ',') {
                    $state = 'start';
                }
                break;
            case 'quoted':
                if ($char === '"') {
                    $state = 'after_quote';
                }
                break;
            case 'after_quote':
                if ($char === '"') {
                    $state = 'quoted';
                } elseif ($char === ',') {
                    $state = 'start';
                } else {
                    throw new InvalidArgumentException('Invalid CSV format.', 400);
                }
                break;
        }
    }

    if ($state === 'quoted') {
        throw new InvalidArgumentException('Invalid CSV format.', 400);
    }
    if ($start < $length) {
        yield substr($csv, $start);
    }
}

/** Normalize one structurally validated four-column KeyBank record. */
function keybank_csv_transaction(array $fields): array
{
    $date = trim($fields[0]);
    if (!preg_match('~^([0-9]{2})/([0-9]{2})/([0-9]{4})$~D', $date, $parts)
        || (int) $parts[3] < 1000
        || !checkdate((int) $parts[1], (int) $parts[2], (int) $parts[3])) {
        throw new InvalidArgumentException('Invalid transaction data: date', 400);
    }
    $date = $parts[3] . '-' . $parts[1] . '-' . $parts[2];

    $amount = money_parse_amount($fields[1], 'USD', true, true);
    if ($amount === null) {
        throw new InvalidArgumentException('Invalid transaction data: amount', 400);
    }
    $description = trim($fields[2]);
    if ($description === '' || mb_strlen($description, 'UTF-8') > 255) {
        throw new InvalidArgumentException('Invalid transaction data: merchant', 400);
    }

    // Match a copy only: punctuation, case, and internal whitespace remain stored data.
    $match = strtoupper(preg_replace('/\s+/u', ' ', $description));
    $excluded = preg_match('/^INTERNET TRF (?:FR|TO) DDA\b/', $match) === 1
        || in_array($match, KEYBANK_CSV_CARD_PAYMENTS, true);
    $income = !$excluded && $amount !== '0.00' && $amount[0] !== '-'
        && ($match === 'INTEREST PAYMENT' || preg_match('/\bPAYROLL\b/', $match) === 1);

    // Bank outflows are negative; Slushie expenses are positive and refunds negative.
    // Income is the exception: it remains positive for the existing income APIs.
    if (!$income && $amount !== '0.00') {
        $amount = $amount[0] === '-' ? substr($amount, 1) : '-' . $amount;
    }

    return [
        'transaction_date' => $date,
        'posted_date' => null,
        'card_no' => null,
        'merchant' => $description,
        'description' => $description,
        // Reuse the existing backend spending-query exclusion marker.
        'bank_category' => $excluded ? 'Payment/Credit' : null,
        'category' => $income ? 'Income' : 'Other',
        'amount' => $amount,
        'currency' => 'USD',
        'source' => 'imported',
    ];
}
