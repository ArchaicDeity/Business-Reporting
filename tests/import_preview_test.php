<?php

declare(strict_types=1);

use BusinessReporting\Database;
use BusinessReporting\ImportPreview\Preview;

require dirname(__DIR__) . '/src/Database.php';
require dirname(__DIR__) . '/src/ImportPreview/Preview.php';

function expect(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function rejects(PDO $database, string $csv, string $diagnostic): void
{
    try {
        Preview::analyze($database, 'ledger', $csv);
    } catch (InvalidArgumentException $error) {
        expect(true, str_contains($error->getMessage(), $diagnostic));
        expect(false, $database->inTransaction());
        return;
    }
    throw new RuntimeException('Expected CSV rejection matching ' . $diagnostic);
}

$database = Database::connect(':memory:');
Database::initialize($database);
$header = 'reference,posted_date,department_code,amount';
$csv = "\xEF\xBB\xBF$header\r\n"
    . "\" a \",2025-01-09,ops,0100.00\r\n"
    . "B,2025-01-12,SALES,-20.25\r\n\r\n"
    . "\"new-01\",2024-02-29,SALES,-0.00\r\n"
    . "NEW-01,2024-02-29,SALES,0.00\r\n"
    . "new-01,2024-02-29,SALES,10.01\r\n"
    . "-INV,2025-02-29,BAD,1.2\r\n"
    . "BADQUOTE,\"2025-01-10\"tail,OPS,1.00\r\n"
    . "SHORT,2025-01-10,OPS\r\n"
    . "\"line\r\nbreak\",2025-01-10,OPS,1.00\r\n"
    . "\"broken\"\"id\",2025-01-10,OPS,1.00\r\n"
    . "EXTRA,2025-01-10,OPS,1.00,\r\n"
    . "99,2025-01-10,OPS,9999999.99";
$rows = Preview::analyze($database, 'ledger', $csv);
expect([2, 3, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14], array_column($rows, 'number'));
expect(
    ['duplicate', 'conflict', 'ready', 'duplicate', 'conflict', 'invalid', 'invalid', 'invalid', 'invalid', 'invalid', 'invalid', 'ready'],
    array_column($rows, 'status'),
);
expect(['Matches the saved record.'], $rows[0]['issues']);
expect(['Differs from the saved record in: date, department, amount.'], $rows[1]['issues']);
expect(0, $rows[2]['entry']['amount_cents']);
expect(['Matches record 5 in this file.'], $rows[3]['issues']);
expect(['Differs from record 5 in this file in: amount.'], $rows[4]['issues']);
expect(4, count($rows[5]['issues']));
expect(['Malformed CSV quoting or line ending.'], $rows[6]['issues']);
expect(['Expected exactly four fields.'], $rows[7]['issues']);
expect(999999999, $rows[11]['entry']['amount_cents']);

$validAfterInvalid = Preview::analyze($database, 'ledger', "$header\nF,wrong,OPS,0.00\nF,2025-01-09,OPS,-1.99");
expect(['invalid', 'ready'], array_column($validAfterInvalid, 'status'));
expect(-199, $validAfterInvalid[1]['entry']['amount_cents']);
expect('ready', Preview::analyze($database, 'ledger', "$header\nD,2025-01-11,SALES,12.00")[0]['status']);
expect('duplicate', Preview::analyze($database, 'statement', "$header\nD,2025-01-11,SALES,12.00")[0]['status']);
expect('conflict', Preview::analyze($database, 'ledger', "$header\nB,2025-01-10,OPS,-1000000.00")[0]['status']);

$limit = Preview::analyze($database, 'ledger', "$header\n" . str_repeat('X', 8192) . ",2025-01-09,OPS,1.00\nF,2025-01-09,OPS,1.00");
expect(['Record exceeds 8 KiB.'], $limit[0]['issues']);
expect('ready', $limit[1]['status']);
$unclosed = Preview::analyze($database, 'ledger', "$header\n\"oops\nF,2025-01-09,OPS,1.00");
expect(['Malformed CSV quoting or line ending.'], $unclosed[0]['issues']);
expect(1, count($unclosed));
$large = implode("\n", array_map(static fn (int $i): string => "R$i,2025-01-09,OPS,1.00", range(1, 4999)));
expect('duplicate', Preview::analyze($database, 'ledger', "$header\n$large\nA,2025-01-09,OPS,100.00")[4999]['status']);

rejects($database, "\n$header\nA,2025-01-09,OPS,100.00", 'Use the header');
rejects($database, "department_code,posted_date,reference,amount\n", 'Use the header');
rejects($database, "$header\n\n", 'no data records');
rejects($database, "$header\nA,2025-01-09,OPS,\xFF", 'UTF-8');
rejects($database, "$header\nA,2025-01-09,OPS,1.00\0", 'UTF-8');
rejects($database, str_repeat('X', Preview::MAX_FILE_BYTES + 1), '2 MiB');
rejects($database, "$header\n" . str_repeat("F,2025-01-09,OPS,1.00\n", 5001), '5,000');
expect(8, $database->query('SELECT COUNT(*) FROM source_entries')->fetchColumn());
expect(2, $database->query('SELECT COUNT(*) FROM import_batches')->fetchColumn());

echo "CSV preview regression checks passed.\n";
