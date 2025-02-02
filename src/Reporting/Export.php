<?php

declare(strict_types=1);

namespace BusinessReporting\Reporting;

use LengthException;
use PDO;

final class Export
{
    private const MAX_ROWS = 10_000;

    public static function sheets(PDO $database, Filters $filters, bool $reconcile): array
    {
        return $reconcile ? self::reconciliation($database, $filters) : self::ledger($database, $filters);
    }

    private static function ledger(PDO $database, Filters $filters): array
    {
        $rows = Reports::rows($database, $filters, self::MAX_ROWS + 1);
        self::checkSize($rows);
        $summary = [['Month', 'Department', 'Records', 'Total (USD)']];
        foreach (Reports::groups($database, $filters) as $group) {
            $summary[] = [$group['month'], $group['code'], $group['records'], Xlsx::amount($group['cents'])];
        }
        $summary[] = ['Total', '', count($rows), Xlsx::amount(array_sum(array_column($rows, 'amount_cents')))];

        $detail = [['Reference', 'Date', 'Department', 'Amount (USD)', 'Batch', 'CSV record']];
        foreach ($rows as $row) {
            $detail[] = [
                $row['reference'], Xlsx::date($row['posted_date']), $row['code'],
                Xlsx::amount($row['amount_cents']), $row['batch_id'], $row['source_record'],
            ];
        }
        return ['Summary' => $summary, 'Ledger detail' => $detail];
    }

    private static function reconciliation(PDO $database, Filters $filters): array
    {
        $rows = Reconciliation::rows($database, $filters, self::MAX_ROWS + 1);
        self::checkSize($rows);
        $sheet = [[
            'Reference', 'Status', 'Differences', 'Ledger date', 'Ledger department', 'Ledger (USD)', 'Ledger batch',
            'Statement date', 'Statement department', 'Statement (USD)', 'Statement batch', 'Variance (USD)',
        ]];
        foreach ($rows as $row) {
            $sheet[] = [
                $row['reference'], Reconciliation::LABELS[$row['status']], Reconciliation::differences($row),
                ...self::side($row, 'ledger'), ...self::side($row, 'statement'), Xlsx::amount($row['variance_cents']),
            ];
        }

        $summary = [['Status', 'Pairs', 'Variance (USD)']];
        $totals = array_column(Reconciliation::totals($database, $filters), null, 'status');
        foreach (Reconciliation::LABELS as $key => $label) {
            $summary[] = [$label, $totals[$key]['records'] ?? 0, Xlsx::amount($totals[$key]['cents'] ?? 0)];
        }
        $summary[] = ['Total', count($rows), Xlsx::amount(array_sum(array_column($rows, 'variance_cents')))];

        return ['Summary' => $summary, 'Reconciliation' => $sheet];
    }

    private static function side(array $row, string $feed): array
    {
        return $row[$feed . '_id'] === null ? [null, null, null, null] : [
            Xlsx::date($row[$feed . '_date']), $row[$feed . '_department'], Xlsx::amount($row[$feed . '_cents']),
            $row[$feed . '_batch'],
        ];
    }

    private static function checkSize(array $rows): void
    {
        if (count($rows) > self::MAX_ROWS) {
            throw new LengthException('The workbook is limited to 10,000 detail rows. Narrow the filters and try again.');
        }
    }
}
