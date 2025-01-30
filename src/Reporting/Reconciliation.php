<?php

declare(strict_types=1);

namespace BusinessReporting\Reporting;

use PDO;
use PDOStatement;

final class Reconciliation
{
    public const LABELS = [
        'matched' => 'Matched',
        'mismatch' => 'Mismatch',
        'ledger-only' => 'Ledger only',
        'statement-only' => 'Statement only',
    ];

    public static function totals(PDO $database, Filters $filters): array
    {
        return self::query($database, $filters, 'SELECT status, COUNT(*) AS records, SUM(variance_cents) AS cents FROM compared GROUP BY status')
            ->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function rows(PDO $database, Filters $filters, int $limit, int $offset = 0): array
    {
        return self::query($database, $filters, 'SELECT * FROM compared ORDER BY reference LIMIT ? OFFSET ?', [$limit, $offset])
            ->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function differences(array $pair): string
    {
        if ($pair['status'] !== 'mismatch') {
            return '';
        }

        $differences = [];
        foreach (['date' => 'Date', 'department' => 'Department', 'cents' => 'Amount'] as $field => $label) {
            if ($pair['ledger_' . $field] !== $pair['statement_' . $field]) {
                $differences[] = $label;
            }
        }
        return implode(', ', $differences);
    }

    private static function query(PDO $database, Filters $filters, string $projection, array $tail = []): PDOStatement
    {
        [$predicate, $parameters] = $filters->predicate();
        // Select references from either side of the scope, then look up both sides without date or department filters.
        $sql = "WITH candidates AS (
            SELECT DISTINCT e.reference FROM source_entries e WHERE e.feed IN ('ledger', 'statement')" . $predicate . "
        ), compared AS (
            SELECT c.reference,
                l.id AS ledger_id, l.posted_date AS ledger_date, dl.code AS ledger_department,
                l.amount_cents AS ledger_cents, l.batch_id AS ledger_batch,
                s.id AS statement_id, s.posted_date AS statement_date, ds.code AS statement_department,
                s.amount_cents AS statement_cents, s.batch_id AS statement_batch,
                COALESCE(l.amount_cents, 0) - COALESCE(s.amount_cents, 0) AS variance_cents,
                CASE WHEN l.id IS NULL THEN 'statement-only'
                     WHEN s.id IS NULL THEN 'ledger-only'
                     WHEN l.amount_cents <> s.amount_cents OR l.posted_date <> s.posted_date
                          OR l.department_id <> s.department_id THEN 'mismatch'
                     ELSE 'matched' END AS status
            FROM candidates c
            LEFT JOIN source_entries l ON l.feed = 'ledger' AND l.reference = c.reference
            LEFT JOIN source_entries s ON s.feed = 'statement' AND s.reference = c.reference
            LEFT JOIN departments dl ON dl.id = l.department_id
            LEFT JOIN departments ds ON ds.id = s.department_id
        ) " . $projection;
        $statement = $database->prepare($sql);
        $statement->execute([...$parameters, ...$tail]);
        return $statement;
    }
}
