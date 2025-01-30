<?php

declare(strict_types=1);

use BusinessReporting\Database;
use BusinessReporting\Reporting\Filters;
use BusinessReporting\Reporting\Reconciliation;
use BusinessReporting\Reporting\Reports;

require dirname(__DIR__) . '/src/Database.php';
require dirname(__DIR__) . '/src/Reporting/ReportPage.php';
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

echo "Reporting and reconciliation accuracy checks passed.\n";
