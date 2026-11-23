<?php
declare(strict_types=1);

const CURRENCY_TABLES = ['users', 'transactions', 'budgets', 'bills', 'subscriptions', 'goals', 'goal_contributions'];

/** Add metadata only: the USD default backfills existing rows without changing amounts. */
function currency_ensure_column(PDO $connection, string $table): bool
{
    if (!in_array($table, CURRENCY_TABLES, true)) {
        throw new InvalidArgumentException('Unknown currency table.');
    }
    $query = $connection->prepare(
        "SELECT DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE, COLUMN_DEFAULT " .
        "FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() " .
        "AND TABLE_NAME = ? AND COLUMN_NAME = 'currency'"
    );
    $query->execute([$table]);
    $column = $query->fetch(PDO::FETCH_ASSOC);
    if (is_array($column)) {
        // MariaDB reports string defaults with quotes; MySQL reports them without.
        if ($column['DATA_TYPE'] !== 'varchar' || (int) $column['CHARACTER_MAXIMUM_LENGTH'] < 8
            || $column['IS_NULLABLE'] !== 'NO' || trim((string) $column['COLUMN_DEFAULT'], "'") !== 'USD') {
            throw new RuntimeException("Unexpected currency column definition in {$table}.");
        }
        return false;
    }

    try {
        $connection->exec("ALTER TABLE `{$table}` ADD COLUMN currency VARCHAR(8) NOT NULL DEFAULT 'USD'");
    } catch (PDOException $error) {
        // Two requests can both observe an absent column. Only tolerate that race.
        if ((int) ($error->errorInfo[1] ?? 0) !== 1060) {
            throw $error;
        }
        currency_ensure_column($connection, $table);
        return false;
    }
    return true;
}

/** Repeatable migration; absent feature tables will acquire metadata when created. */
function currency_migrate(PDO $connection): array
{
    $query = $connection->query('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()');
    $existing = $query->fetchAll(PDO::FETCH_COLUMN);
    $result = ['added' => [], 'unchanged' => [], 'absent' => []];
    foreach (CURRENCY_TABLES as $table) {
        if (!in_array($table, $existing, true)) {
            $result['absent'][] = $table;
            continue;
        }
        $result[currency_ensure_column($connection, $table) ? 'added' : 'unchanged'][] = $table;
    }
    return $result;
}
