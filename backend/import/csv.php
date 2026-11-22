<?php
declare(strict_types=1);

const IMPORT_CSV_MAX_BYTES = 5 * 1024 * 1024;
const IMPORT_CSV_MAX_ROWS = 10000;
const IMPORT_CSV_MAX_RECORD_BYTES = 64 * 1024;

/**
 * Read bounded UTF-8 CSV data, removing an optional leading BOM.
 * Consume the caller-owned stream from its current position without closing it.
 * Header discovery, column decoding and transaction validation belong to each bank.
 *
 * @param resource $stream
 * @throws InvalidArgumentException Invalid stream or encoding (code 400).
 * @throws LengthException File byte limit exceeded (code 413).
 * @throws RuntimeException The input stream could not be read.
 */
function import_csv_read($stream): string
{
    if (!is_resource($stream) || get_resource_type($stream) !== 'stream') {
        throw new InvalidArgumentException('Invalid CSV format.', 400);
    }
    $mode = stream_get_meta_data($stream)['mode'];
    if (!str_contains($mode, 'r') && !str_contains($mode, '+')) {
        throw new InvalidArgumentException('Invalid CSV format.', 400);
    }

    // Read at most one byte past the limit, including on streams without file sizes.
    $csv = @stream_get_contents($stream, IMPORT_CSV_MAX_BYTES + 1);
    if ($csv === false) {
        throw new RuntimeException('Could not read CSV stream.');
    }
    if (strlen($csv) > IMPORT_CSV_MAX_BYTES) {
        throw new LengthException('Import limit exceeded.', 413);
    }
    if (!mb_check_encoding($csv, 'UTF-8') || str_contains($csv, "\0")) {
        throw new InvalidArgumentException('Invalid CSV format.', 400);
    }
    if (str_starts_with($csv, "\xEF\xBB\xBF")) {
        $csv = substr($csv, 3);
    }
    return $csv;
}

/**
 * Yield bounded logical records from the text returned by import_csv_read().
 * Commas/newlines inside quotes are data; doubled quotes are the only quote escape.
 * Record byte limits exclude the terminating LF/CRLF and include embedded newlines.
 * Strict quoting is checked before bank parsers decode fields with str_getcsv().
 *
 * @return Generator<int, string>
 * @throws InvalidArgumentException Malformed CSV quoting or line endings (code 400).
 * @throws LengthException Logical record byte limit exceeded (code 413).
 */
function import_csv_records(string $csv): Generator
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
        if ($offset - $start + 1 > IMPORT_CSV_MAX_RECORD_BYTES) {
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
