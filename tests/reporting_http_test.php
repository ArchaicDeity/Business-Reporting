<?php

declare(strict_types=1);

use BusinessReporting\Database;

require dirname(__DIR__) . '/src/Database.php';
require __DIR__ . '/http_support.php';

$path = $argv[1] . '/reports.sqlite';
Database::initialize(Database::connect($path));
$before = hash_file('sha256', $path);

withReportingServer($path, static function (string $url) use ($argv): void {
    responseHas(request($url), 200, 'Business reports', '124.75', 'Monthly department totals', 'Ledger entries');
    $filtered = $url . '?page=report&from=2025-01-11&to=2025-01-11&department=SALES';
    responseHas(request($filtered), 200, '40.00', 'Sales');
    responseHas(request($url . '?page=entry&id=3'), 200, 'Source record C', 'Import batch', 'CSV record');
    responseHas(request($url . '?page=entry&id=9000'), 404, 'Entry not found');
    responseHas(request($url . '?page=report&from=2025-02-30'), 422, 'Enter valid dates');
    responseHas(request($url . '?page=reconciliation'), 200, 'Ledger and statement comparison', '23.00', 'Date, Department');

});

verify(hash_file('sha256', $path) === $before, 'Viewing and exporting changed reporting data.');
echo "Reporting HTTP checks passed.\n";
