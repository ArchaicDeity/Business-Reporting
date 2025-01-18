<?php

declare(strict_types=1);

namespace BusinessReporting\ImportPreview;

use InvalidArgumentException;
use PDO;

require_once __DIR__ . '/CsvRecords.php';
require_once __DIR__ . '/RowValidation.php';

final class Preview
{
    public const MAX_FILE_BYTES = 2 * 1024 * 1024;
    private const MAX_DATA_RECORDS = 5000;
    private const HEADER = ['reference', 'posted_date', 'department_code', 'amount'];
    private const FIELD_NAMES = [
        'posted_date' => 'date',
        'department_code' => 'department',
        'amount_cents' => 'amount',
    ];

    /**
     * @return list<array{number: int, reference: string, status: string, issues: list<string>,
     *     entry: ?array{posted_date: string, department_code: string, amount_cents: int}}>
     */
    public static function analyze(PDO $database, string $feed, string $csv): array
    {
        if (!in_array($feed, ['ledger', 'statement'], true)) {
            throw new InvalidArgumentException('Choose the ledger or statement feed.');
        }
        if (strlen($csv) > self::MAX_FILE_BYTES) {
            throw new InvalidArgumentException('Choose a CSV file no larger than 2 MiB.');
        }
        if (preg_match('//u', $csv) !== 1 || str_contains($csv, "\0")) {
            throw new InvalidArgumentException('Save the file as UTF-8 text.');
        }
        if (str_starts_with($csv, "\xEF\xBB\xBF")) {
            $csv = substr($csv, 3);
        }

        $records = CsvRecords::read($csv);
        if (!$records->valid() || $records->current() !== [self::HEADER, null]) {
            throw new InvalidArgumentException('Use the header reference,posted_date,department_code,amount.');
        }

        $database->beginTransaction();
        try {
            $departments = $database->query('SELECT code FROM departments')->fetchAll(PDO::FETCH_COLUMN);
            $rows = self::validateRows($records, array_fill_keys($departments, true));
            return self::recheck($database, $feed, $rows);
        } finally {
            $database->rollBack();
        }
    }

    public static function recheck(PDO $database, string $feed, array $rows): array
    {
        return self::classify($rows, self::readExisting($database, $feed, $rows));
    }

    private static function validateRows(\Generator $records, array $departments): array
    {
        $rows = [];
        for ($records->next(); $records->valid(); $records->next()) {
            [$fields, $error] = $records->current();
            if ($fields === [] && $error === null) {
                continue;
            }
            if (count($rows) === self::MAX_DATA_RECORDS) {
                throw new InvalidArgumentException('Split the file into uploads of at most 5,000 data records.');
            }
            $rows[] = RowValidation::check($records->key(), $fields, $error, $departments);
        }

        if ($rows === []) {
            throw new InvalidArgumentException('The file has a header but no data records.');
        }

        return $rows;
    }

    private static function readExisting(PDO $database, string $feed, array $rows): array
    {
        $references = [];
        foreach ($rows as $row) {
            if ($row['entry'] !== null) {
                $references[$row['reference']] = $row['reference'];
            }
        }

        $existing = [];
        foreach (array_chunk($references, 250) as $chunk) {
            $placeholders = implode(', ', array_fill(0, count($chunk), '?'));
            $query = $database->prepare(
                'SELECT e.reference, e.posted_date, d.code AS department_code, e.amount_cents'
                . ' FROM source_entries e JOIN departments d ON d.id = e.department_id'
                . ' WHERE e.feed = ? AND e.reference IN (' . $placeholders . ')'
            );
            $query->execute([$feed, ...$chunk]);
            foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $entry) {
                $reference = $entry['reference'];
                unset($entry['reference']);
                $entry['amount_cents'] = (int) $entry['amount_cents'];
                $existing[$reference] = $entry;
            }
        }

        return $existing;
    }

    private static function classify(array $rows, array $existing): array
    {
        $first = [];
        foreach ($rows as &$row) {
            if ($row['entry'] === null) {
                continue;
            }
            $row['status'] = 'ready';
            $row['issues'] = [];
            $reference = $row['reference'];
            if (isset($existing[$reference])) {
                self::compare($row, $existing[$reference], 'the saved record');
            } elseif (isset($first[$reference])) {
                $earlier = $first[$reference];
                self::compare($row, $earlier['entry'], 'record ' . $earlier['number'] . ' in this file');
            } else {
                $first[$reference] = $row;
            }
        }
        unset($row);

        return $rows;
    }

    private static function compare(array &$row, array $previous, string $source): void
    {
        $differences = array_diff_assoc($row['entry'], $previous);
        if ($differences === []) {
            $row['status'] = 'duplicate';
            $row['issues'][] = 'Matches ' . $source . '.';
            return;
        }

        $names = array_intersect_key(self::FIELD_NAMES, $differences);
        $row['status'] = 'conflict';
        $row['issues'][] = 'Differs from ' . $source . ' in: ' . implode(', ', $names) . '.';
    }
}
