<?php

declare(strict_types=1);

namespace BusinessReporting\Reporting;

use BusinessReporting\Database;
use BusinessReporting\Layout;
use InvalidArgumentException;
use PDO;
use RuntimeException;

require_once __DIR__ . '/Filters.php';
require_once __DIR__ . '/Reports.php';
require_once __DIR__ . '/Reconciliation.php';

final class ReportPage
{
    private const PAGE_SIZE = 50;

    public static function show(string $path, string $page, array $input): void
    {
        $reconcile = $page === 'reconciliation';
        $title = $reconcile ? 'Reconciliation' : 'Business reports';
        $error = null;

        try {
            $database = Database::connect($path, readOnly: true);
            $database->beginTransaction();

            try {
                $departments = Filters::departments($database);
                $filters = Filters::read($input, $departments, !$reconcile);
                [$groups, $rows, $records, $cents, $current, $pages] = self::pageData($database, $filters, $reconcile);
            } finally {
                $database->rollBack();
            }

        } catch (InvalidArgumentException $issue) {
            http_response_code(422);
            $error = $issue->getMessage();
        } catch (RuntimeException) {
            http_response_code(503);
            $error = 'The report is temporarily unavailable. Check database setup and try again.';
        }

        require __DIR__ . '/view.php';
    }

    public static function showEntry(string $path, mixed $input): void
    {
        $entry = null;
        try {
            if (is_string($input) && preg_match('/\A[1-9][0-9]{0,8}\z/', $input) === 1) {
                $entry = Reports::entry(Database::connect($path, readOnly: true), (int) $input);
            }
            if ($entry === null) {
                http_response_code(404);
                $error = 'Entry not found.';
            }
        } catch (RuntimeException) {
            http_response_code(503);
            $error = 'The reporting database is unavailable. Run database setup and try again.';
        }

        require __DIR__ . '/entry.php';
    }

    private static function pageData(PDO $database, Filters $filters, bool $reconcile): array
    {
        $groups = $reconcile ? Reconciliation::totals($database, $filters) : Reports::groups($database, $filters);
        $records = array_sum(array_column($groups, 'records'));
        $cents = array_sum(array_column($groups, 'cents'));
        $pages = max(1, intdiv($records + self::PAGE_SIZE - 1, self::PAGE_SIZE));
        $current = min($filters->page, $pages);
        $offset = ($current - 1) * self::PAGE_SIZE;
        $rows = $reconcile
            ? Reconciliation::rows($database, $filters, self::PAGE_SIZE, $offset)
            : Reports::rows($database, $filters, self::PAGE_SIZE, $offset);
        return [$groups, $rows, $records, $cents, $current, $pages];
    }
}
