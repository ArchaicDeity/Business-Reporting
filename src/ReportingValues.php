<?php

declare(strict_types=1);

namespace BusinessReporting;

final class ReportingValues
{
    public static function validDate(string $date): bool
    {
        return preg_match('/\A(20[0-9]{2})-([0-9]{2})-([0-9]{2})\z/', $date, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    public static function decimal(int $cents): string
    {
        $absolute = abs($cents);
        return ($cents < 0 ? '-' : '') . intdiv($absolute, 100) . '.' . sprintf('%02d', $absolute % 100);
    }
}
