<?php
declare(strict_types=1);

/**
 * Real MySQL regression checks for comparison precision and net refunds.
 * Run with a configured checkout and an explicit test connection:
 *   SLUSHIE_TEST_DSN='mysql:host=127.0.0.1;port=3307;dbname=slushie_test' \
 *   SLUSHIE_TEST_DB_USER=root SLUSHIE_TEST_DB_PASS='' \
 *   php backend/tests/test_spending_perspective.php
 *
 * Every write targets a connection-local TEMPORARY table that shadows the app
 * table. No persistent tables, accounts, preferences, or config are changed.
 */
$dsn = getenv('SLUSHIE_TEST_DSN');
if (!$dsn || !str_starts_with($dsn, 'mysql:')) {
    fwrite(STDERR, "Set SLUSHIE_TEST_DSN to an explicit MySQL test connection.\n");
    exit(1);
}

require_once __DIR__ . '/../spending_perspective.php';

$connection = new PDO($dsn, getenv('SLUSHIE_TEST_DB_USER') ?: 'root', getenv('SLUSHIE_TEST_DB_PASS') ?: '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$connection->exec('CREATE TEMPORARY TABLE users (id INT PRIMARY KEY, currency VARCHAR(8) NOT NULL)');
$connection->exec('CREATE TEMPORARY TABLE spending_perspective_preferences (
    user_id INT PRIMARY KEY, essential_categories JSON NOT NULL
)');
$connection->exec('CREATE TEMPORARY TABLE transactions (
    user_id INT NOT NULL, transaction_date DATE NOT NULL, category VARCHAR(64) NOT NULL,
    bank_category VARCHAR(64) NULL, amount DECIMAL(10,2) NOT NULL, currency VARCHAR(8) NOT NULL
)');
$connection->exec("INSERT INTO users VALUES (1, 'USD'), (2, 'USD')");
$now = new DateTimeImmutable('2026-11-08 12:00:00', new DateTimeZone('America/New_York'));
$insert = $connection->prepare("INSERT INTO transactions VALUES (?, '2026-11-01', ?, ?, ?, ?)");
$checks = 0;

function check_same(mixed $expected, mixed $actual, string $message): void
{
    global $checks;
    if ($actual !== $expected) {
        throw new RuntimeException($message . ': expected ' . json_encode($expected) . ', got ' . json_encode($actual));
    }
    $checks++;
}

function summary(): array
{
    global $connection, $now;
    return spending_perspective_summary($connection, 1, $now);
}

// Display precision must not alter the value used to calculate equivalents.
$insert->execute([1, 'Shopping', null, '7.12', 'USD']);
check_same('7.12', summary()['nonessentialTotal'], 'Exact USD total omits redundant decimal places');
$connection->exec("UPDATE users SET currency = 'EUR' WHERE id = 1");
check_same('6.365099231182', summary()['nonessentialTotal'], 'EUR preserves precision for the 2¼ duck comparison');

$connection->exec('UPDATE transactions SET amount = 2.50');
check_same('2.234936527803', summary()['nonessentialTotal'], 'Converted quarter tie is not rounded to cents');

$connection->exec('UPDATE transactions SET amount = 0.01');
$connection->exec("UPDATE users SET currency = 'SLUSHIE' WHERE id = 1");
check_same('0.004444444444', summary()['nonessentialTotal'], 'Tiny positive spending must not become zero');

$connection->exec('UPDATE transactions SET amount = 84.00');
foreach (money_currencies() as $currency) {
    $connection->prepare('UPDATE users SET currency = ? WHERE id = 1')->execute([$currency['code']]);
    $total = summary()['nonessentialTotal'];
    check_same(
        money_round(money_convert($connection, '84.00', 'USD', $currency['code']), 12),
        money_round($total, 12),
        $currency['code'] . ' uses conversion precision rather than display precision'
    );
    [$whole, $fraction] = array_pad(explode('.', $total, 2), 2, '');
    check_same(true, strlen($fraction) >= $currency['precision'],
        $currency['code'] . ' retains its minimum display precision');
    check_same(true, strlen($fraction) <= $currency['precision'] || !str_ends_with($fraction, '0'),
        $currency['code'] . ' omits redundant fractional zeros');
}

// Exact totals keep their normal currency representation, without using float
// arithmetic or losing cents, meaningful conversion digits, or large values.
$connection->exec("UPDATE users SET currency = 'USD' WHERE id = 1");
foreach (['84.00', '48.00', '300.00', '1304.00', '0.00', '7.10', '99999999.99'] as $amount) {
    $connection->prepare('UPDATE transactions SET amount = ?')->execute([$amount]);
    check_same($amount, summary()['nonessentialTotal'], 'Exact USD response matches the API contract');
}
$connection->exec("UPDATE users SET currency = 'JPY' WHERE id = 1");
$connection->exec("UPDATE transactions SET amount = 84.00, currency = 'JPY'");
check_same('84', summary()['nonessentialTotal'], 'Exact JPY total has no unnecessary decimal point');
$connection->exec('UPDATE transactions SET amount = -6.00');
check_same('0', summary()['nonessentialTotal'], 'Net refund uses zero-decimal currency precision');
$connection->exec("UPDATE users SET currency = 'EUR' WHERE id = 1");
$connection->exec("UPDATE transactions SET amount = 1.00, currency = 'SLUSHIE'");
check_same('2.011442875022', summary()['nonessentialTotal'], 'Meaningful conversion digits remain intact');
$connection->exec("UPDATE users SET currency = 'USD' WHERE id = 1");
$connection->exec("UPDATE transactions SET currency = 'EUR'");
check_same('1.1186', summary()['nonessentialTotal'], 'Converted totals use only the significant extra places');

// Refunds offset purchases before clamping; Income, payments and other users
// never enter this user's comparison.
$connection->exec('DELETE FROM transactions');
$connection->exec("UPDATE users SET currency = 'USD' WHERE id = 1");
$insert->execute([1, 'Shopping', null, '-6.00', 'USD']);
$insert->execute([1, 'Income', 'Income', '2000.00', 'USD']);
$insert->execute([1, 'Other', 'Payment/Credit', '400.00', 'USD']);
$insert->execute([2, 'Shopping', null, '300.00', 'USD']);
check_same('0.00', summary()['nonessentialTotal'], 'Refund-only spending has a usable zero total');
$insert->execute([1, 'Shopping', null, '18.00', 'USD']);
check_same('12.00', summary()['nonessentialTotal'], 'Refund still reduces positive purchases');
$insert->execute([1, 'Shopping', null, '-30.00', 'USD']);
$insert->execute([1, 'Eating out', null, '36.00', 'USD']);
check_same('18.00', summary()['nonessentialTotal'], 'Unfiltered positive net spending');

$connection->beginTransaction();
spending_perspective_save_preferences($connection, 1, ['Eating out']);
check_same('0.00', summary()['nonessentialTotal'], 'Saving essentials can produce zero after net refunds');
$connection->commit();
check_same(['Eating out'], summary()['essentialCategories'], 'Successful zero-total save retains its selection');
check_same('0.00', summary()['nonessentialTotal'], 'Saved zero total remains valid on the next read');

spending_perspective_save_preferences($connection, 1, []);
$insert->execute([1, 'Shopping', null, '-100.00', 'INVALID']);
try {
    summary();
    throw new RuntimeException('Unsupported currency was incorrectly converted to zero.');
} catch (RuntimeException $error) {
    check_same('Could not calculate spending in the selected currency.', $error->getMessage(),
        'Calculation failures must remain errors even when refunds exceed purchases');
}

echo "Passed {$checks} spending perspective regression checks.\n";
