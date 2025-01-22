<?php

declare(strict_types=1);

use BusinessReporting\Database;

require dirname(__DIR__) . '/src/Database.php';

function same(mixed $expected, mixed $actual, string $rule): void
{
    if ($actual !== $expected) {
        throw new RuntimeException(sprintf('%s: expected %s, got %s.', $rule, var_export($expected, true), var_export($actual, true)));
    }
}

function rejects(callable $operation, string $diagnostic): void
{
    try {
        $operation();
    } catch (RuntimeException $error) {
        if (str_contains($error->getMessage(), $diagnostic)) {
            return;
        }

        throw $error;
    }

    throw new RuntimeException('Expected rejection containing ' . $diagnostic . '.');
}

$database = Database::connect(':memory:');
same(true, Database::initialize($database), 'First setup initializes the database');
same(1, $database->query('PRAGMA foreign_keys')->fetchColumn(), 'Foreign keys are enabled');
same(2, $database->query('SELECT COUNT(*) FROM departments')->fetchColumn(), 'Seeded department count');
same(8, $database->query('SELECT COUNT(*) FROM source_entries')->fetchColumn(), 'Seeded entry count');
same(
    12475,
    $database->query("SELECT SUM(amount_cents) FROM source_entries WHERE feed = 'ledger' AND posted_date BETWEEN '2025-01-01' AND '2025-01-31'")->fetchColumn(),
    'January ledger total in cents',
);
same(
    2300,
    $database->query("SELECT SUM(CASE feed WHEN 'ledger' THEN amount_cents ELSE -amount_cents END) FROM source_entries")->fetchColumn(),
    'Ledger minus statement total in cents',
);

$insert = static function (array $entry) use ($database): void {
    $statement = $database->prepare(
        'INSERT INTO source_entries (batch_id, feed, reference, source_record, posted_date, department_id, amount_cents) VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $statement->execute($entry);
};
rejects(fn () => $insert([1, 'ledger', 'A', 6, '2025-01-31', 1, 100]), 'UNIQUE constraint failed');
rejects(fn () => $insert([1, 'ledger', 'F', 2, '2025-01-31', 1, 100]), 'UNIQUE constraint failed');
rejects(fn () => $insert([1, 'statement', 'F', 6, '2025-01-31', 1, 100]), 'FOREIGN KEY constraint failed');
rejects(fn () => $insert([1, 'ledger', 'F', 6, '2025-01-31', 999, 100]), 'FOREIGN KEY constraint failed');
rejects(fn () => $insert([1, 'ledger', 'F', 6, '2025-02-29', 1, 100]), 'CHECK constraint failed');
rejects(fn () => $insert([1, 'ledger', 'F', 6, '2025-01-31', 1, 1000000000]), 'CHECK constraint failed');
rejects(fn () => $insert([1, 'ledger', 'F', 6, '2025-01-31', 1, '1.25']), 'cannot store REAL');
rejects(fn () => $insert([1, 'ledger', '-F', 6, '2025-01-31', 1, 100]), 'CHECK constraint failed');
same(8, $database->query('SELECT COUNT(*) FROM source_entries')->fetchColumn(), 'Rejected operations leave the data unchanged');

$insert([1, 'ledger', 'F', 6, '2024-02-29', 1, 999999999]);
same(false, Database::initialize($database), 'Repeated setup skips seeding');
same(9, $database->query('SELECT COUNT(*) FROM source_entries')->fetchColumn(), 'Repeated setup preserves changes');

$database->exec('PRAGMA user_version = 3');
rejects(fn () => Database::initialize($database), 'Unsupported reporting database schema version');
same(9, $database->query('SELECT COUNT(*) FROM source_entries')->fetchColumn(), 'Unsupported version preserves entries');

$foreign = Database::connect(':memory:');
$foreign->exec('CREATE TABLE existing_records (id INTEGER PRIMARY KEY)');
$foreign->exec('INSERT INTO existing_records (id) VALUES (42)');
rejects(fn () => Database::initialize($foreign), 'belongs to another database');
same(42, $foreign->query('SELECT id FROM existing_records')->fetchColumn(), 'Foreign database is unchanged');

$limited = Database::connect(':memory:');
$limited->exec('PRAGMA max_page_count = 2');
rejects(fn () => Database::initialize($limited), 'database or disk is full');
same(0, $limited->query('SELECT COUNT(*) FROM sqlite_schema')->fetchColumn(), 'Failed setup leaves no partial schema');
same(0, $limited->query('PRAGMA user_version')->fetchColumn(), 'Failed setup leaves the version unchanged');
$limited->exec('PRAGMA max_page_count = 100');
same(true, Database::initialize($limited), 'Setup can be retried after storage becomes available');

echo "Database regression checks passed.\n";
