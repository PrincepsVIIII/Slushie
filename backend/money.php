<?php
declare(strict_types=1);

/** Registry is local and immutable for a request. No network or database side effects. */
function money_registry(): array
{
    static $registry = null;
    if ($registry !== null) {
        return $registry;
    }
    $contents = file_get_contents(__DIR__ . '/currencies.json');
    if ($contents === false) {
        throw new RuntimeException('Could not read the currency registry.');
    }
    $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($data) || ($data['baseCurrency'] ?? null) !== 'EUR'
        || !is_string($data['date'] ?? null) || !is_array($data['sources'] ?? null)
        || !is_array($data['currencies'] ?? null)) {
        throw new RuntimeException('Invalid currency registry.');
    }
    foreach ($data['currencies'] as $code => $currency) {
        if (!preg_match('/^[A-Z]{3,8}$/D', $code) || !is_array($currency)
            || !is_string($currency['name'] ?? null) || !is_string($currency['symbol'] ?? null)
            || !in_array($currency['precision'] ?? null, [0, 2], true)
            || !isset($data['sources'][$currency['source'] ?? ''])) {
            throw new RuntimeException('Invalid currency metadata.');
        }
        foreach (['rateNumerator', 'rateDenominator'] as $field) {
            $value = $currency[$field] ?? null;
            if (!is_string($value) || !preg_match('/^\d{1,10}(?:\.\d{1,8})?$/D', $value)
                || str_replace(['0', '.'], '', $value) === '') {
                throw new RuntimeException('Invalid currency rate.');
            }
        }
    }
    $euro = $data['currencies']['EUR'] ?? [];
    $usd = $data['currencies']['USD'] ?? [];
    $slushie = $data['currencies']['SLUSHIE'] ?? [];
    if (($euro['rateNumerator'] ?? null) !== '1' || ($euro['rateDenominator'] ?? null) !== '1'
        || ($usd['rateDenominator'] ?? null) !== '1' || ($data['slushieUsdPrice'] ?? null) !== '2.25'
        || ($slushie['rateNumerator'] ?? null) !== ($usd['rateNumerator'] ?? null)
        || ($slushie['rateDenominator'] ?? null) !== $data['slushieUsdPrice']) {
        throw new RuntimeException('Invalid base currency or Slushie USD anchor.');
    }
    $registry = $data;
    return $registry;
}

function money_currency(string $code): array
{
    $currencies = money_registry()['currencies'];
    if (!isset($currencies[$code])) {
        throw new InvalidArgumentException('Unsupported currency.');
    }
    return ['code' => $code] + $currencies[$code];
}

function money_currencies(): array
{
    $list = [];
    foreach (money_registry()['currencies'] as $code => $currency) {
        $list[] = ['code' => $code] + $currency;
    }
    usort($list, static function (array $a, array $b): int {
        if ($a['code'] === 'SLUSHIE' || $b['code'] === 'SLUSHIE') {
            return ($a['code'] === 'SLUSHIE' ? 1 : 0) <=> ($b['code'] === 'SLUSHIE' ? 1 : 0);
        }
        return strcmp($a['name'], $b['name']);
    });
    return $list;
}

/** Pass the session's user ID. Cache by connection/user, never in the session. */
function money_user_currency(PDO $connection, int $userId, bool $refresh = false): string
{
    if ($userId < 1) {
        throw new InvalidArgumentException('A valid user ID is required.');
    }
    static $cache = null;
    $cache ??= new WeakMap();
    $users = $cache[$connection] ?? [];
    if (!$refresh && isset($users[$userId])) {
        return $users[$userId];
    }
    $query = $connection->prepare('SELECT currency FROM users WHERE id = ?');
    $query->execute([$userId]);
    $currency = $query->fetchColumn();
    if (!is_string($currency)) {
        throw new RuntimeException('Could not resolve the user currency.');
    }
    money_currency($currency);
    $users[$userId] = $currency;
    $cache[$connection] = $users;
    return $currency;
}

function money_context(PDO $connection, int $userId, bool $refresh = false): array
{
    $registry = money_registry();
    return [
        'currency' => money_user_currency($connection, $userId, $refresh),
        'currencies' => money_currencies(),
        'ratesDate' => $registry['date'],
        'baseCurrency' => $registry['baseCurrency'],
        'sources' => $registry['sources'],
        'slushieUsdPrice' => $registry['slushieUsdPrice'],
    ];
}

/** Normalize validated input for DECIMAL(10,2), without float arithmetic or rounding. */
function money_parse_amount(mixed $value, string $currency, bool $allowZero = false, bool $allowNegative = false): ?string
{
    $precision = money_currency($currency)['precision'];
    if (!is_string($value) && !is_int($value) && !is_float($value)) {
        return null;
    }
    $value = trim((string) $value);
    if (!preg_match('/^(-?)(\d+)(?:\.(\d{1,2}))?$/D', $value, $parts)) {
        return null;
    }
    $whole = ltrim($parts[2], '0') ?: '0';
    $fraction = str_pad($parts[3] ?? '', 2, '0');
    $zero = $whole === '0' && $fraction === '00';
    if (strlen($whole) > 8 || ($precision === 0 && $fraction !== '00')
        || (!$allowZero && $zero) || (!$allowNegative && $parts[1] === '-' && !$zero)) {
        return null;
    }
    return ($parts[1] === '-' && !$zero ? '-' : '') . $whole . '.' . $fraction;
}

/** Optional form snapshot; callers map this exception to JSON or a form error. */
function money_check_input_currency(array $input, string $currency): void
{
    if (array_key_exists('inputCurrency', $input) && $input['inputCurrency'] !== $currency) {
        throw new InvalidArgumentException('Currency changed. Reload the form and try again.', 409);
    }
}

/** Omitted/unchanged edit amounts preserve the original amount and currency. */
function money_amount_fields(PDO $connection, array $input, string $currency, ?array $existing = null): array
{
    money_check_input_currency($input, $currency);
    if (!array_key_exists('amount', $input)) {
        return [];
    }
    $amount = money_parse_amount($input['amount'], $currency, $existing !== null);
    if ($amount === null) {
        throw new InvalidArgumentException('amount must be positive, within 99,999,999.99, with '
            . money_currency($currency)['precision'] . ' decimal places at most.', 400);
    }
    if ($existing !== null) {
        $prefill = money_round(money_convert($connection, (string) $existing['amount'],
            $existing['currency'], $currency), money_currency($currency)['precision']);
        if ($amount === money_parse_amount($prefill, $currency, true)) {
            return [];
        }
    }
    if ($amount === '0.00') {
        throw new InvalidArgumentException('amount must be greater than zero.', 400);
    }
    return ['amount' => $amount, 'currency' => $currency];
}

/** String rounding works for large aggregates and negatives without float drift. */
function money_round(string $amount, int $precision): string
{
    if ($precision < 0 || $precision > 12
        || !preg_match('/^([+-]?)(\d+)(?:\.(\d+))?$/D', $amount, $parts)) {
        throw new InvalidArgumentException('Invalid decimal amount or precision.');
    }
    $whole = ltrim($parts[2], '0') ?: '0';
    $fraction = $parts[3] ?? '';
    $digits = $whole . str_pad(substr($fraction, 0, $precision), $precision, '0');
    if (isset($fraction[$precision]) && $fraction[$precision] >= '5') {
        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            if ($digits[$i] !== '9') {
                $digits[$i] = (string) ((int) $digits[$i] + 1);
                break;
            }
            $digits[$i] = '0';
        }
        if ($i < 0) {
            $digits = '1' . $digits;
        }
    }
    $negative = $parts[1] === '-' && trim($digits, '0') !== '';
    $result = $precision === 0 ? $digits : substr($digits, 0, -$precision) . '.' . substr($digits, -$precision);
    return ($negative ? '-' : '') . $result;
}

/** Amount is already converted; this formatter never converts it a second time. */
function money_format(?string $amount, string $currency): string
{
    $metadata = money_currency($currency);
    if ($amount === null) {
        return '';
    }
    $rounded = money_round($amount, $metadata['precision']);
    [$whole, $fraction] = array_pad(explode('.', $rounded, 2), 2, null);
    $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole);
    return $whole . ($fraction === null ? '' : '.' . $fraction) . ' ' . ($currency === 'SLUSHIE' ? 'Slushies' : $currency);
}

/** Only trusted identifiers are accepted, never raw client SQL or expressions. */
function money_sql_column(string $column): string
{
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)?$/D', $column)) {
        throw new InvalidArgumentException('Invalid money SQL column.');
    }
    return implode('.', array_map(static fn (string $part): string => '`' . $part . '`', explode('.', $column)));
}

/** Use each rate's actual precision so multiplying rates does not exhaust MySQL's 65 digits. */
function money_sql_decimal(string $value): string
{
    if (!preg_match('/^\d{1,10}(?:\.\d{1,8})?$/D', $value)) {
        throw new InvalidArgumentException('Invalid SQL decimal literal.');
    }
    [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
    $scale = strlen($fraction);
    $precision = strlen($whole) + $scale;
    return "CAST('{$value}' AS DECIMAL({$precision},{$scale}))";
}

function money_sql_rate(string $currencyColumn, string $field): string
{
    if (!in_array($field, ['rateNumerator', 'rateDenominator'], true)) {
        throw new InvalidArgumentException('Invalid rate field.');
    }
    $sql = 'CASE BINARY ' . money_sql_column($currencyColumn);
    foreach (money_registry()['currencies'] as $code => $currency) {
        $sql .= " WHEN '{$code}' THEN " . money_sql_decimal($currency[$field]);
    }
    return '(' . $sql . ' ELSE NULL END)';
}

/** Convert a column for SELECT/aggregation. Unknown stored currencies propagate NULL. */
function money_sql_convert(string $amountColumn, string $currencyColumn, string $targetCurrency, bool $targetIsColumn = false): string
{
    $amount = money_sql_column($amountColumn);
    $source = money_sql_column($currencyColumn);
    $target = $targetIsColumn ? null : money_currency($targetCurrency);
    $targetCode = $targetIsColumn ? money_sql_column($targetCurrency) : "'{$targetCurrency}'";
    $sourceNumerator = money_sql_rate($currencyColumn, 'rateNumerator');
    $sourceDenominator = money_sql_rate($currencyColumn, 'rateDenominator');
    $targetNumerator = $targetIsColumn ? money_sql_rate($targetCurrency, 'rateNumerator') : money_sql_decimal($target['rateNumerator']);
    $targetDenominator = $targetIsColumn ? money_sql_rate($targetCurrency, 'rateDenominator') : money_sql_decimal($target['rateDenominator']);
    // Recast the complete numerator: multiplying integer rates can otherwise reduce
    // division's working scale even when the original amount was cast to DECIMAL.
    return "CAST(CASE WHEN BINARY {$source} = {$targetCode} THEN {$amount} ELSE " .
        "CAST(CAST({$amount} AS DECIMAL(30,12)) * {$targetNumerator} " .
        "* {$sourceDenominator} AS DECIMAL(50,24)) / NULLIF({$sourceNumerator} " .
        "* {$targetDenominator}, 0) END AS DECIMAL(38,12))";
}

/** Sum after conversion. Do not silently omit records with unsupported currencies. */
function money_sql_sum(string $amountColumn, string $currencyColumn, string $targetCurrency, bool $targetIsColumn = false): string
{
    $amount = money_sql_column($amountColumn);
    $converted = money_sql_convert($amountColumn, $currencyColumn, $targetCurrency, $targetIsColumn);
    return "CASE WHEN COUNT({$amount}) = COUNT({$converted}) " .
        "THEN COALESCE(SUM({$converted}), CAST(0 AS DECIMAL(38,12))) ELSE NULL END";
}

/** Compare in a stable common currency, independent of the user's display setting. */
function money_sql_compare(string $leftAmount, string $leftCurrency, string $rightAmount, string $rightCurrency): string
{
    $left = money_sql_convert($leftAmount, $leftCurrency, 'USD');
    $right = money_sql_convert($rightAmount, $rightCurrency, 'USD');
    return "CASE WHEN ({$left}) < ({$right}) THEN -1 WHEN ({$left}) > ({$right}) THEN 1 " .
        "WHEN ({$left}) = ({$right}) THEN 0 ELSE NULL END";
}

/** Convert an individual decimal using the same database engine as page aggregates. */
function money_convert(PDO $connection, string $amount, string $sourceCurrency, string $targetCurrency): string
{
    $source = money_currency($sourceCurrency);
    $target = money_currency($targetCurrency);
    if (!preg_match('/^-?\d{1,18}(?:\.\d{1,12})?$/D', $amount)) {
        throw new InvalidArgumentException('Invalid conversion amount.');
    }
    if ($sourceCurrency === $targetCurrency) {
        return $amount;
    }
    $targetNumerator = money_sql_decimal($target['rateNumerator']);
    $sourceDenominator = money_sql_decimal($source['rateDenominator']);
    $sourceNumerator = money_sql_decimal($source['rateNumerator']);
    $targetDenominator = money_sql_decimal($target['rateDenominator']);
    $query = $connection->prepare(
        "SELECT CAST(CAST(CAST(? AS DECIMAL(30,12)) * {$targetNumerator} " .
        "* {$sourceDenominator} AS DECIMAL(50,24)) / ({$sourceNumerator} * {$targetDenominator}) AS DECIMAL(38,12))"
    );
    $query->execute([$amount]);
    $result = $query->fetchColumn();
    if (!is_string($result)) {
        throw new RuntimeException('Could not convert the amount.');
    }
    return $result;
}
