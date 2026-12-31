<?php

declare(strict_types=1);

use BusinessReporting\Database;

require dirname(__DIR__) . '/src/Database.php';
require __DIR__ . '/http_support.php';

$path = $argv[1] . '/reports.sqlite';
Database::initialize(Database::connect($path));
$before = hash_file('sha256', $path);

withReportingServer($path, static function (string $url) use ($argv): void {
    responseHas(request($url), 200, 'Business reports', '124.75', 'Monthly department totals', 'Ledger entries', 'Department totals',
        'Latest ledger entry', 'Latest month', 'from=2025-01-01&amp;to=2025-01-31', '<details class="advanced-filters">', 'More filters');
    $filtered = $url . '?page=report&from=2025-01-11&to=2025-01-11&department=SALES';
    responseHas(request($filtered), 200, '40.00', 'Sales', 'Download Excel');
    $searched = request($url . '?page=report&reference=c&sort=highest');
    responseHas($searched, 200, '40.00', 'Highest amount', 'reference=C&amp;sort=highest', '<details class="advanced-filters" open>', '2 active');
    verify(!str_contains($searched[1], '?page=entry&amp;id=1'), 'A non-matching reference appeared in the ledger detail.');
    responseHas(request($url . '?page=report&reference=missing'), 200, 'No matching ledger entries');
    responseHas(request($url . '?page=report&sort=incorrect'), 422, 'Choose a valid entry order');
    responseHas(request($url . '?page=entry&id=3'), 200, 'Source record C', 'Import batch', 'CSV record');
    responseHas(request($url . '?page=entry&id=9000'), 404, 'Entry not found');
    responseHas(request($url . '?page=report&from=2025-02-30'), 422, 'Enter valid dates');
    responseHas(request($url . '?page=reconciliation'), 200, 'Ledger and statement comparison', '23.00', 'Date, Department');

    $exports = [
        'ledger-report.xlsx' => $filtered . '&export=xlsx',
        'reconciliation.xlsx' => $url . '?page=reconciliation&department=OPS&to=2025-01-31&export=xlsx',
    ];
    foreach ($exports as $name => $endpoint) {
        [$headers, $body] = request($endpoint);
        verify(str_contains($headers, ' 200 '), 'Workbook download failed: ' . $body);
        verify(str_contains($headers, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'), 'Workbook MIME type');
        verify(str_contains($headers, 'filename="' . $name . '"'), 'Workbook filename');
        verify(str_starts_with($body, "PK\x03\x04"), 'Workbook is a ZIP package');
        file_put_contents($argv[1] . '/' . $name, $body);
    }
});

verify(hash_file('sha256', $path) === $before, 'Viewing and exporting changed reporting data.');
echo "Reporting HTTP checks passed.\n";
