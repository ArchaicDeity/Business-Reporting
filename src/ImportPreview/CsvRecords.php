<?php

declare(strict_types=1);

namespace BusinessReporting\ImportPreview;

use Generator;

final class CsvRecords
{
    private const MAX_RECORD_BYTES = 8192;

    /** @return Generator<int, array{list<string>, ?string}> */
    public static function read(string $csv): Generator
    {
        $offset = 0;
        $record = 0;
        $length = strlen($csv);
        while ($offset < $length) {
            $record++;
            if (self::consumeLineEnd($csv, $offset)) {
                yield $record => [[], null];
                continue;
            }

            $start = $offset;
            $fields = self::readFields($csv, $offset);
            if ($fields === null) {
                // Where a delimiter is invalid, resume at the next physical line.
                $end = strpos($csv, "\n", $offset);
                $offset = $end === false ? $length : $end + 1;
                yield $record => [[], 'Malformed CSV quoting or line ending.'];
                continue;
            }
            if ($offset - $start > self::MAX_RECORD_BYTES) {
                yield $record => [[], 'Record exceeds 8 KiB.'];
                continue;
            }

            yield $record => [$fields, null];
        }
    }

    /** @return ?list<string> */
    private static function readFields(string $csv, int &$offset): ?array
    {
        $fields = [];
        while (true) {
            $field = self::readField($csv, $offset);
            if ($field === null) {
                return null;
            }

            // Keep one extra field so a wrong column count is detectable without retaining the rest.
            if (count($fields) < 5) {
                $fields[] = $field;
            }
            if (($csv[$offset] ?? '') !== ',') {
                return $offset === strlen($csv) || self::consumeLineEnd($csv, $offset) ? $fields : null;
            }
            $offset++;
        }
    }

    private static function readField(string $csv, int &$offset): ?string
    {
        if (($csv[$offset] ?? '') === '"') {
            return self::readQuoted($csv, $offset);
        }

        $length = strcspn($csv, ",\"\r\n", $offset);
        $field = substr($csv, $offset, $length);
        $offset += $length;
        return $field;
    }

    private static function readQuoted(string $csv, int &$offset): ?string
    {
        $offset++;
        $field = '';
        while (($quote = strpos($csv, '"', $offset)) !== false) {
            $field .= substr($csv, $offset, $quote - $offset);
            $offset = $quote + 1;
            if (($csv[$offset] ?? '') !== '"') {
                return $field;
            }
            $field .= '"';
            $offset++;
        }

        $offset = strlen($csv);
        return null;
    }

    private static function consumeLineEnd(string $csv, int &$offset): bool
    {
        if (($csv[$offset] ?? '') === "\n") {
            $offset++;
            return true;
        }
        if (substr_compare($csv, "\r\n", $offset, 2) === 0) {
            $offset += 2;
            return true;
        }

        return false;
    }
}
