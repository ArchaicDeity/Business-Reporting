<?php

declare(strict_types=1);

namespace BusinessReporting\ImportPreview;

use BusinessReporting\ReportingValues;

require_once dirname(__DIR__) . '/ReportingValues.php';

final class RowValidation
{
    public static function check(int $number, array $fields, ?string $error, array $departments): array
    {
        $row = ['number' => $number, 'reference' => '', 'status' => 'invalid', 'issues' => [], 'entry' => null];
        if ($error !== null || count($fields) !== 4) {
            $row['issues'][] = $error ?? 'Expected exactly four fields.';
            return $row;
        }

        [$reference, $date, $department, $amount] = array_map(static fn (string $field): string => trim($field, " \t"), $fields);
        $reference = strtoupper($reference);
        $department = strtoupper($department);

        if (preg_match('/\A[A-Z0-9][A-Z0-9._-]{0,39}\z/', $reference) === 1) {
            $row['reference'] = $reference;
        } else {
            $row['issues'][] = 'Reference must start with a letter or digit and use at most 40 letters, digits, periods, underscores or hyphens.';
        }
        if (!ReportingValues::validDate($date)) {
            $row['issues'][] = 'Date must be a valid YYYY-MM-DD from 2000 through 2099.';
        }
        if (!isset($departments[$department])) {
            $row['issues'][] = 'Department code is unknown.';
        }
        $cents = self::parseAmount($amount);
        if ($cents === null) {
            $row['issues'][] = 'Amount must use two decimal places and be between -9999999.99 and 9999999.99 USD.';
        }
        if ($row['issues'] === []) {
            $row['status'] = 'ready';
            $row['entry'] = ['posted_date' => $date, 'department_code' => $department, 'amount_cents' => $cents];
        }

        return $row;
    }

    private static function parseAmount(string $amount): ?int
    {
        if (preg_match('/\A(-?)([0-9]+)\.([0-9]{2})\z/', $amount, $parts) !== 1) {
            return null;
        }
        $dollars = ltrim($parts[2], '0');
        if (strlen($dollars) > 7) {
            return null;
        }

        $cents = (int) $dollars * 100 + (int) $parts[3];
        return $parts[1] === '-' ? -$cents : $cents;
    }
}
