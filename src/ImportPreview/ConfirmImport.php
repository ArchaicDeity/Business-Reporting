<?php

declare(strict_types=1);

namespace BusinessReporting\ImportPreview;

use BusinessReporting\Database;
use DomainException;
use PDO;

final class ConfirmImport
{
    private const MAX_FEED_ROWS = 100_000;

    /** @return array{id: int, inserted_count: int, duplicate_count: int, feed: string} */
    public static function save(PDO $database, string $token, string $feed, array $reviewedRows): array
    {
        return Database::write($database, static function () use ($database, $token, $feed, $reviewedRows): array {
            Database::requireCurrentSchema($database);
            $receipt = self::findReceipt($database, $token);
            if ($receipt !== null) {
                return $receipt;
            }

            $departments = $database->query('SELECT code, id FROM departments')->fetchAll(PDO::FETCH_KEY_PAIR);
            self::checkReview($reviewedRows, $departments);
            if (Preview::recheck($database, $feed, $reviewedRows) !== $reviewedRows) {
                throw new DomainException('Reporting data changed. Preview the file again before confirming.');
            }

            $ready = array_filter($reviewedRows, static fn (array $row): bool => $row['status'] === 'ready');
            self::checkCapacity($database, $feed, count($ready));
            $duplicates = count($reviewedRows) - count($ready);
            $batch = $database->prepare(
                'INSERT INTO import_batches (feed, request_token, inserted_count, duplicate_count, confirmed_at)'
                . ' VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP)'
            );
            $batch->execute([$feed, $token, count($ready), $duplicates]);
            $id = (int) $database->lastInsertId();

            self::insertRows($database, $id, $feed, $ready, $departments);
            return ['id' => $id, 'inserted_count' => count($ready), 'duplicate_count' => $duplicates, 'feed' => $feed];
        });
    }

    public static function findReceipt(PDO $database, string $token): ?array
    {
        $query = $database->prepare('SELECT id, inserted_count, duplicate_count, feed FROM import_batches WHERE request_token = ?');
        $query->execute([$token]);
        $receipt = $query->fetch(PDO::FETCH_ASSOC);
        return $receipt === false ? null : $receipt;
    }

    private static function checkReview(array $rows, array $departments): void
    {
        if ($rows === []) {
            throw new DomainException('Preview a file with at least one record before confirming.');
        }
        foreach ($rows as $row) {
            $entry = $row['entry'];
            if ($entry === null || !in_array($row['status'], ['ready', 'duplicate'], true)) {
                throw new DomainException('Correct invalid and conflicting records before confirming.');
            }
            if (!isset($departments[$entry['department_code']])) {
                throw new DomainException('Department data changed. Preview the file again before confirming.');
            }
        }
    }

    private static function checkCapacity(PDO $database, string $feed, int $newRows): void
    {
        $count = $database->prepare('SELECT COUNT(*) FROM source_entries WHERE feed = ?');
        $count->execute([$feed]);
        if ((int) $count->fetchColumn() + $newRows > self::MAX_FEED_ROWS) {
            throw new DomainException('This import would exceed the 100,000-record limit for the selected feed.');
        }
    }

    private static function insertRows(PDO $database, int $id, string $feed, array $rows, array $departments): void
    {
        $insert = $database->prepare(
            'INSERT INTO source_entries (batch_id, feed, reference, source_record, posted_date, department_id, amount_cents)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($rows as $row) {
            $entry = $row['entry'];
            $insert->execute([
                $id, $feed, $row['reference'], $row['number'], $entry['posted_date'],
                $departments[$entry['department_code']], $entry['amount_cents'],
            ]);
        }
    }
}
