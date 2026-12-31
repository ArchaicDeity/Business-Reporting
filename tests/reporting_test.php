<?php

declare(strict_types=1);

use BusinessReporting\Database;
use BusinessReporting\Reporting\Dashboard\Presentation;
use BusinessReporting\Reporting\Export;
use BusinessReporting\Reporting\Filters;
use BusinessReporting\Reporting\Reconciliation;
use BusinessReporting\Reporting\Reports;
use BusinessReporting\Reporting\Xlsx;

require dirname(__DIR__) . '/src/Database.php';
require dirname(__DIR__) . '/src/Reporting/ReportPage.php';
require dirname(__DIR__) . '/src/Reporting/Dashboard/Presentation.php';
require __DIR__ . '/http_support.php';

function equals(mixed $expected, mixed $actual, string $label): void
{
    verify($expected === $actual, $label . ': ' . var_export($actual, true));
}

function rejection(callable $operation, string $type): void
{
    try {
        $operation();
    } catch (Throwable $issue) {
        verify($issue instanceof $type, 'Unexpected exception: ' . $issue->getMessage());
        return;
    }
    throw new RuntimeException('Expected rejection as ' . $type);
}

function worksheet(string $workbook, string $file, string $sheet): SimpleXMLElement
{
    file_put_contents($file, $workbook);
    $archive = new PharData($file);
    $xml = simplexml_load_string($archive['xl/worksheets/' . $sheet . '.xml']->getContent());
    $xml->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    return $xml;
}

$database = Database::connect(':memory:');
Database::initialize($database);
$departments = Filters::departments($database);
$all = Filters::read([], $departments, true);
$january = Filters::read(['from' => '2025-01-09', 'to' => '2025-01-10', 'department' => 'OPS'], $departments, true);
$drill = Filters::read(['month' => '2025-01', 'department' => 'SALES'], $departments, true);
$empty = Filters::read(['from' => '2026-01-01'], $departments, true);

$groups = Reports::groups($database, $all);
equals([8475, 4000], array_column($groups, 'cents'), 'Monthly department totals');
equals(12475, array_sum(array_column($groups, 'cents')), 'Ledger baseline total');
equals('2025-01-31', Reports::latestDate($database), 'Quick periods use the latest ledger date');
equals(['from' => '2000-01-01', 'to' => '2000-01-03'], Presentation::periods('2000-01-03')['90 days to latest entry'], 'Rolling date range respects the supported date floor');
equals(['from' => '2024-02-01', 'to' => '2024-02-29'], Presentation::periods('2024-02-08')['Latest month'], 'Latest month includes leap day');
equals(
    ['department' => 'OPS', 'reference' => 'R', 'sort' => 'highest', 'from' => '2025-01-01', 'to' => '2025-01-31'],
    Presentation::periodParameters(
        Filters::read(['month' => '2025-01', 'department' => 'OPS', 'reference' => 'r', 'sort' => 'highest'], $departments, true),
        Presentation::periods('2025-01-31')['Latest month'],
    ),
    'Date presets clear the drilled month and keep the other filters',
);
equals(
    [['name' => 'Sales', 'code' => 'SALES', 'cents' => -80], ['name' => 'Operations', 'code' => 'OPS', 'cents' => 60]],
    Presentation::departments([
        ['name' => 'Operations', 'code' => 'OPS', 'cents' => 100],
        ['name' => 'Sales', 'code' => 'SALES', 'cents' => -80],
        ['name' => 'Operations', 'code' => 'OPS', 'cents' => -40],
    ]),
    'Department comparison combines months without losing the sign',
);
foreach (['oldest' => ['A', 'B', 'C', 'E'], 'highest' => ['A', 'C', 'E', 'B'], 'lowest' => ['B', 'E', 'C', 'A']] as $sort => $expected) {
    equals($expected, array_column(Reports::rows($database, Filters::read(['sort' => $sort], $departments, true), 50), 'reference'), 'Ledger sort ' . $sort);
}
equals(['B', 'A'], array_column(Reports::rows($database, $january, 50), 'reference'), 'Both inclusive date boundaries and department');
equals(['A'], array_column(Reports::rows($database, $january, 1, 1), 'reference'), 'Stable report pagination');
equals(['C'], array_column(Reports::rows($database, $drill, 50), 'reference'), 'Monthly drill-down');
equals([], Reports::groups($database, $empty), 'Empty report');
equals('statement', Reports::entry($database, 5)['feed'], 'Source record drill-down');
equals(null, Reports::entry($database, 99), 'Missing source record');

$reconciliation = Reconciliation::rows($database, $all, 50);
equals(['matched', 'mismatch', 'ledger-only', 'statement-only', 'mismatch'], array_column($reconciliation, 'status'), 'Fixture classifications');
equals([0, -500, 4000, -1200, 0], array_column($reconciliation, 'variance_cents'), 'Exact pair variances');
equals(2300, array_sum(array_column(Reconciliation::totals($database, $all), 'cents')), 'Net variance');
equals('Date, Department', Reconciliation::differences($reconciliation[4]), 'Zero-variance mismatch remains visible');
$janOps = Filters::read(['to' => '2025-01-31', 'department' => 'OPS'], $departments, false);
equals(['A', 'B', 'E'], array_column(Reconciliation::rows($database, $janOps, 50), 'reference'), 'Pairs are included by either side');
$crossScope = Filters::read(['from' => '2025-02-01', 'department' => 'OPS'], $departments, false);
equals([], Reconciliation::rows($database, $crossScope, 50), 'All predicates must match the same side');
rejection(fn () => Filters::read(['from' => '2025-02-29'], $departments, true), InvalidArgumentException::class);
rejection(fn () => Filters::read(['department' => ['OPS']], $departments, true), InvalidArgumentException::class);
rejection(fn () => Filters::read(['reference' => '*'], $departments, true), InvalidArgumentException::class);
rejection(fn () => Filters::read(['sort' => 'unknown'], $departments, true), InvalidArgumentException::class);

$database->exec("INSERT INTO source_entries (batch_id, feed, reference, source_record, posted_date, department_id, amount_cents)
    VALUES (1, 'ledger', 'TA1', 100, '2025-01-12', 1, 400), (1, 'ledger', 'T_1', 101, '2025-01-12', 1, 900),
           (1, 'ledger', 'T_2', 102, '2025-01-12', 1, -300), (1, 'ledger', 'T_3', 103, '2025-01-12', 1, 900)");
$search = Filters::read(['reference' => 't_', 'sort' => 'highest'], $departments, true);
equals(['T_1', 'T_3', 'T_2'], array_column(Reports::rows($database, $search, 50), 'reference'), 'Literal underscore prefix and stable signed-amount sort');
equals(1500, array_sum(array_column(Reports::groups($database, $search), 'cents')), 'Reference search also scopes dashboard totals');
equals(['T_1', 'T_3', 'T_2'], array_column(array_slice(Export::sheets($database, $search, false)['Ledger detail'], 1), 0), 'Workbook uses the dashboard scope and order');

$scratch = $argv[1];
$detail = worksheet(Xlsx::build(Export::sheets($database, $drill, false)), $scratch . '/unit-ledger.zip', 'sheet2');
equals('C', (string) $detail->xpath('//s:c[@r="A2"]//s:t')[0], 'Filtered workbook reference');
equals('45668', (string) $detail->xpath('//s:c[@r="B2"]/s:v')[0], 'Excel date serial');
equals('1', (string) $detail->xpath('//s:c[@r="B2"]/@s')[0], 'Date style');
equals('40.00', (string) $detail->xpath('//s:c[@r="D2"]/s:v')[0], 'Numeric amount');
equals('2', (string) $detail->xpath('//s:c[@r="D2"]/@s')[0], 'Amount style');
equals(2, count($detail->xpath('//s:row')), 'Filtered workbook contains one data row');

$literal = worksheet(Xlsx::build(['Text' => [['0007', '=1+1', 'Café & Co.']]]), $scratch . '/unit-literal.zip', 'sheet1');
equals(['0007', '=1+1', 'Café & Co.'], array_map('strval', $literal->xpath('//s:t')), 'Workbook retains identifiers and literal text');
equals([], $literal->xpath('//s:f'), 'Literal text cannot become a formula');

$large = Database::connect(':memory:');
Database::initialize($large);
$large->exec(
    "WITH RECURSIVE numbers(i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM numbers WHERE i < 12000)
     INSERT INTO source_entries (batch_id, feed, reference, source_record, posted_date, department_id, amount_cents)
     SELECT 1, 'ledger', 'N' || i, 100 + i, '2025-01-12', 1, 1 FROM numbers"
);
$start = hrtime(true);
equals(12004, array_sum(array_column(Reports::groups($large, $all), 'records')), 'Larger fixture reports all rows');
equals(50, count(Reconciliation::rows($large, $all, 50)), 'Larger fixture uses bounded pagination');
equals(12005, array_sum(array_column(Reconciliation::totals($large, $all), 'records')), 'Larger fixture pairs all references');
printf("Larger 12,008-entry fixture: report/reconciliation queries %.1f ms.\n", (hrtime(true) - $start) / 1_000_000);
rejection(fn () => Export::sheets($large, $all, false), LengthException::class);
rejection(fn () => Export::sheets($large, $all, true), LengthException::class);

echo "Reporting and workbook accuracy checks passed.\n";
