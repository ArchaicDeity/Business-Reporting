<?php

declare(strict_types=1);

use BusinessReporting\Database;

require dirname(__DIR__) . '/src/Database.php';
require __DIR__ . '/http_support.php';

function withPreviewServer(string $path, callable $checks): void
{
    withReportingServer($path, $checks, '?page=import');
}

$directory = $argv[1] ?? throw new RuntimeException('Pass an isolated test directory.');
$path = $directory . '/preview.sqlite';
$missing = $directory . '/missing.sqlite';
Database::initialize(Database::connect($path));
$before = hash_file('sha256', $path);
$header = 'reference,posted_date,department_code,amount';
$sample = "$header\nA,2025-01-09,OPS,100.00\nB,2025-01-10,OPS,-20.25\nF,2025-01-09,OPS,1.00\n<b>bad</b>,2025-02-29,BAD,broken";

$readOnly = Database::connect($path, readOnly: true);
try {
    $readOnly->exec('DELETE FROM source_entries');
    throw new RuntimeException('A read-only reporting connection accepted a write.');
} catch (PDOException $error) {
    verify(str_contains($error->getMessage(), 'readonly'), 'Expected SQLite to deny a reporting write.');
}
unset($readOnly);

withPreviewServer($path, function (string $url) use ($header, $sample): void {
    responseHas(request($url), 200, 'CSV import preview', 'multipart/form-data');
    $session = sessionFor($url);
    $response = request($url, 'POST', $session, 'ledger', $sample);
    responseHas(
        $response,
        200,
        'Matches the saved record.',
        'Differs from the saved record in: amount.',
        'Department code is unknown.',
        'Date must be a valid',
        '>Ready<',
        '>Exact duplicate<',
        '>Conflict<',
        '>Invalid<',
        'No records were imported.',
    );
    verify(!str_contains($response[1], '<b>bad</b>'), 'Invalid raw CSV appeared in the rendered page.');
    verify(!str_contains($response[1], 'name="review"'), 'Blocked preview offered a confirmation token.');
    responseHas(request($url, 'POST', $session, 'ledger', "bad_header\nA"), 422, 'Use the header');
    responseHas(request($url, 'POST', $session, 'invalid', "$header\nA,2025-01-09,OPS,1.00"), 422, 'Choose the ledger or statement feed.');
    responseHas(request($url, 'POST', $session, 'ledger', str_repeat('x', 2 * 1024 * 1024 + 1)), 413, 'no larger than 2 MiB');
    responseHas(request($url, 'PUT'), 405, 'Use the CSV preview form');
});

withPreviewServer($missing, static function (string $url) use ($sample): void {
    responseHas(request($url, 'POST', sessionFor($url), 'ledger', $sample), 503, 'The reporting database is unavailable.');
});
verify(!file_exists($missing), 'Preview created a reporting database before setup.');
verify($before === hash_file('sha256', $path), 'Preview changed the reporting database.');
verify(glob($path . '-*') === [], 'Preview left a SQLite sidecar in the reporting directory.');

withPreviewServer($path, static function (string $url) use ($path, $before, $header): void {
    $session = sessionFor($url);
    $csv = "$header\nF,2025-01-10,OPS,12.00\nA,2025-01-09,OPS,100.00";
    $response = request($url, 'POST', $session, 'ledger', $csv);
    responseHas($response, 200, 'Confirm import');
    verify(preg_match('/name="review" value="([a-f0-9]{64})"/', $response[1], $review) === 1, 'Missing reviewed token.');
    responseHas(request($url, 'POST', array_replace($session, ['csrf' => 'bad']), review: $review[1]), 403, 'This form expired.');
    responseHas(request($url, 'POST', sessionFor($url), review: $review[1]), 409, 'This preview has expired');
    verify(hash_file('sha256', $path) === $before, 'Rejected confirmations changed reporting data.');
    $saved = request($url, 'POST', $session, review: $review[1]);
    responseHas($saved, 200, 'Import complete', 'Batch 3', '1 saved', '1 duplicates skipped');
    $after = hash_file('sha256', $path);
    verify($after !== $before, 'Confirmation failed to save.');
    responseHas(request($url, 'POST', $session, review: $review[1]), 200, 'Batch 3', '1 saved', '1 duplicates skipped');
    verify(hash_file('sha256', $path) === $after, 'Repeated confirmation wrote to SQLite.');

    $newReview = request($url, 'POST', $session, 'ledger', "$header\nG,2025-01-10,OPS,3.00");
    verify(preg_match('/name="review" value="([a-f0-9]{64})"/', $newReview[1], $second) === 1, 'Missing second reviewed token.');
    responseHas(request($url, 'POST', $session, review: $second[1]), 200, 'Batch 4', '1 saved');
    $afterSecond = hash_file('sha256', $path);
    responseHas(request($url, 'POST', $session, review: $review[1]), 200, 'Batch 3', '1 duplicates skipped');
    verify(hash_file('sha256', $path) === $afterSecond, 'Retrying an earlier receipt wrote to SQLite.');
});

echo "CSV upload safeguard checks passed.\n";
