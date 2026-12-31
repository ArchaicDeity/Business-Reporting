<?php

declare(strict_types=1);

namespace BusinessReporting\Reporting\Dashboard;

use BusinessReporting\Reporting\Filters;
use DateTimeImmutable;

final class Presentation
{
    /** @return list<array{name: string, code: string, cents: int}> */
    public static function departments(array $groups): array
    {
        $totals = [];
        foreach ($groups as $group) {
            $code = $group['code'];
            $totals[$code] ??= ['name' => $group['name'], 'code' => $code, 'cents' => 0];
            $totals[$code]['cents'] += (int) $group['cents'];
        }

        $totals = array_values($totals);
        usort($totals, static fn (array $left, array $right): int =>
            (abs($right['cents']) <=> abs($left['cents'])) ?: strcmp($left['code'], $right['code'])
        );
        return $totals;
    }

    /** @return array<string, array{from: string, to: string}> */
    public static function periods(string $latestDate): array
    {
        $latest = new DateTimeImmutable($latestDate);

        return [
            'All dates' => ['from' => '', 'to' => ''],
            'Latest month' => ['from' => $latest->format('Y-m-01'), 'to' => $latest->format('Y-m-t')],
            '90 days to latest entry' => [
                'from' => max('2000-01-01', $latest->modify('-89 days')->format('Y-m-d')),
                'to' => $latestDate,
            ],
        ];
    }

    public static function periodParameters(Filters $filters, array $period): array
    {
        $parameters = array_replace($filters->query(), $period);
        unset($parameters['month']);
        return array_filter($parameters, static fn (string $value): bool => $value !== '');
    }
}
