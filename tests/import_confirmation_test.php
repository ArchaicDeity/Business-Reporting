<?php

declare(strict_types=1);

use BusinessReporting\Database;
use BusinessReporting\ImportPreview\ConfirmImport;
use BusinessReporting\ImportPreview\Preview;
use BusinessReporting\ImportPreview\ReviewedImport;

require dirname(__DIR__) . '/src/Database.php';
require dirname(__DIR__) . '/src/ImportPreview/Preview.php';
require dirname(__DIR__) . '/src/ImportPreview/ConfirmImport.php';
require dirname(__DIR__) . '/src/ImportPreview/ReviewedImport.php';

if (($argv[1] ?? null) === '--race-worker') {
    $database = Database::connect($argv[2], mustExist: true);
    echo json_encode(ConfirmImport::save($database, $argv[3], 'ledger', json_decode($argv[4], true, flags: JSON_THROW_ON_ERROR)), JSON_THROW_ON_ERROR);
    exit;
}

function check(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ': ' . var_export($actual, true));
    }
}

function denied(callable $operation, string $message): void
{
    try {
        $operation();
    } catch (DomainException | PDOException $issue) {
        check(true, str_contains($issue->getMessage(), $message), 'Unexpected failure');
        return;
    }
    throw new RuntimeException('Expected denial: ' . $message);
}

function snapshot(PDO $database): array
{
    return [
        $database->query('SELECT * FROM source_entries ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
        $database->query('SELECT * FROM import_batches ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
    ];
}

$database = Database::connect(':memory:');
Database::initialize($database);
$header = 'reference,posted_date,department_code,amount';
$new = "F,2025-01-09,OPS,10.00\nF,2025-01-09,OPS,10.00\nA,2025-01-09,OPS,100.00";
$review = Preview::analyze($database, 'ledger', "$header\n$new");
$key = str_repeat('a', 64);
$result = ConfirmImport::save($database, $key, 'ledger', $review);
check(['id' => 3, 'inserted_count' => 1, 'duplicate_count' => 2, 'feed' => 'ledger'], $result, 'Confirmation counts');

$saved = snapshot($database);
check($result, ConfirmImport::save($database, $key, 'ledger', $review), 'Service retries reuse the original receipt');
check($saved, snapshot($database), 'Retry left the database unchanged');

$duplicates = Preview::analyze($database, 'ledger', "$header\n$new");
$result = ConfirmImport::save($database, str_repeat('b', 64), 'ledger', $duplicates);
check(0, $result['inserted_count'], 'All-duplicate file');
check(3, $result['duplicate_count'], 'All duplicates counted');

$saved = snapshot($database);
$invalid = Preview::analyze($database, 'ledger', "$header\nG,2025-02-30,OPS,1.00");
$conflict = Preview::analyze($database, 'ledger', "$header\nA,2025-01-09,OPS,101.00");
denied(fn () => ConfirmImport::save($database, str_repeat('c', 64), 'ledger', $invalid), 'Correct invalid');
denied(fn () => ConfirmImport::save($database, str_repeat('c', 64), 'ledger', $conflict), 'Correct invalid');
check($saved, snapshot($database), 'Rejected reviewed rows left reporting unchanged');

$input = "$header\nG,2025-01-11,OPS,10.00\nH,2025-01-12,SALES,12.34";
$stale = Preview::analyze($database, 'ledger', $input);
$other = Preview::analyze($database, 'ledger', "$header\nG,2025-01-11,OPS,10.00");
ConfirmImport::save($database, str_repeat('d', 64), 'ledger', $other);
$saved = snapshot($database);
denied(fn () => ConfirmImport::save($database, str_repeat('e', 64), 'ledger', $stale), 'Reporting data changed');
check($saved, snapshot($database), 'Stale preview must not partially save H');

$review = Preview::analyze($database, 'ledger', "$header\nH,2025-01-12,SALES,12.34\nI,2025-01-12,SALES,20.00");
$database->exec("CREATE TRIGGER fail_second_row BEFORE INSERT ON source_entries WHEN NEW.reference = 'I' BEGIN SELECT RAISE(ABORT, 'failed second row'); END");
denied(fn () => ConfirmImport::save($database, str_repeat('f', 64), 'ledger', $review), 'failed second row');
check($saved, snapshot($database), 'Failure after a ready insert leaves no records or receipt');
$database->exec('DROP TRIGGER fail_second_row');
check(2, ConfirmImport::save($database, str_repeat('f', 64), 'ledger', $review)['inserted_count'], 'Retry after rollback');

$_SESSION = ['reviewed_import' => ['token' => $key, 'expires' => time() - 1]];
check(null, ReviewedImport::find($key), 'Expired review unavailable');

$legacy = Database::connect(':memory:');
$legacy->exec(file_get_contents(dirname(__DIR__) . '/database/001-baseline.sql'));
$legacy->exec(file_get_contents(dirname(__DIR__) . '/database/demo.sql'));
$legacy->exec('PRAGMA application_id = 0x42525231');
$legacy->exec('PRAGMA user_version = 1');
$legacy->exec("UPDATE source_entries SET amount_cents = 12345 WHERE id = 1");
denied(fn () => ConfirmImport::save($legacy, $key, 'ledger', $review), 'Run database setup');
check(2, $legacy->query('SELECT COUNT(*) FROM import_batches')->fetchColumn(), 'Unmigrated database remains intact');
check(false, Database::initialize($legacy), 'Legacy upgrade should not reseed');
check(2, $legacy->query('PRAGMA user_version')->fetchColumn(), 'Migrated version');
check(12345, $legacy->query('SELECT amount_cents FROM source_entries WHERE id = 1')->fetchColumn(), 'Legacy entry preserved');
check(2, $legacy->query('SELECT COUNT(*) FROM import_batches WHERE request_token IS NULL')->fetchColumn(), 'Legacy batches preserved');

$path = $argv[1] . '/race.sqlite';
$race = Database::connect($path);
Database::initialize($race);
$rows = Preview::analyze($race, 'ledger', "$header\nZ,2025-01-12,OPS,1.00");
$workers = [];
for ($i = 0; $i < 2; $i++) {
    $process = proc_open(
        [PHP_BINARY, __FILE__, '--race-worker', $path, str_repeat('7', 64), json_encode($rows, JSON_THROW_ON_ERROR)],
        [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => STDERR],
        $pipes,
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start confirmation race worker.');
    }
    $workers[] = [$process, $pipes[1]];
}
$receipts = [];
foreach ($workers as [$process, $output]) {
    $receipts[] = stream_get_contents($output);
    fclose($output);
    check(0, proc_close($process), 'Concurrent confirmation exit');
}
check($receipts[0], $receipts[1], 'Concurrent retries produce equal receipts');
check(1, $race->query("SELECT COUNT(*) FROM source_entries WHERE reference = 'Z'")->fetchColumn(), 'Concurrent writes inserted one record');
check(1, $race->query('SELECT COUNT(*) FROM import_batches WHERE request_token IS NOT NULL')->fetchColumn(), 'Concurrent writes inserted one receipt');

echo "Import confirmation checks passed.\n";
