<?php

declare(strict_types=1);

namespace BusinessReporting\Reporting;

use PDO;

final class Reports
{
    public static function groups(PDO $database, Filters $filters): array
    {
        [$predicate, $parameters] = $filters->predicate();
        $query = $database->prepare(
            "SELECT substr(e.posted_date, 1, 7) AS month, d.code, d.name, COUNT(*) AS records, SUM(e.amount_cents) AS cents"
            . " FROM source_entries e JOIN departments d ON d.id = e.department_id WHERE e.feed = 'ledger'"
            . $predicate . ' GROUP BY month, d.code ORDER BY month DESC, d.code'
        );
        $query->execute($parameters);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function rows(PDO $database, Filters $filters, int $limit, int $offset = 0): array
    {
        [$predicate, $parameters] = $filters->predicate();
        $query = $database->prepare(
            "SELECT e.id, e.reference, e.posted_date, d.code, e.amount_cents, e.batch_id, e.source_record"
            . " FROM source_entries e JOIN departments d ON d.id = e.department_id WHERE e.feed = 'ledger'"
            . $predicate . ' ORDER BY e.posted_date DESC, e.reference LIMIT ? OFFSET ?'
        );
        $query->execute([...$parameters, $limit, $offset]);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function entry(PDO $database, int $id): ?array
    {
        $query = $database->prepare(
            'SELECT e.reference, e.feed, e.posted_date, d.code, d.name, e.amount_cents, e.batch_id, e.source_record, b.confirmed_at'
            . ' FROM source_entries e JOIN departments d ON d.id = e.department_id'
            . ' JOIN import_batches b ON b.id = e.batch_id WHERE e.id = ?'
        );
        $query->execute([$id]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }
}
