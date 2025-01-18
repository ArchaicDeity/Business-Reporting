<?php

declare(strict_types=1);

use BusinessReporting\Database;
use BusinessReporting\ImportPreview\Preview;
use BusinessReporting\ImportPreview\UploadedCsv;

require dirname(__DIR__) . '/src/Database.php';
require dirname(__DIR__) . '/src/ImportPreview/Preview.php';
require dirname(__DIR__) . '/src/ImportPreview/UploadedCsv.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
header('Referrer-Policy: no-referrer');

$method = $_SERVER['REQUEST_METHOD'];
$feed = 'ledger';
$rows = null;
$error = null;

if ($method === 'POST') {
    $postedFeed = $_POST['feed'] ?? null;
    if (is_string($postedFeed) && in_array($postedFeed, ['ledger', 'statement'], true)) {
        $feed = $postedFeed;
    }

    try {
        $csv = UploadedCsv::read($_FILES['csv'] ?? [], (int) ($_SERVER['CONTENT_LENGTH'] ?? 0));
        if ($postedFeed !== $feed) {
            throw new InvalidArgumentException('Choose the ledger or statement feed.');
        }
        $path = getenv('REPORTING_DATABASE') ?: Database::DEFAULT_PATH;
        $rows = Preview::analyze(Database::connect($path, readOnly: true), $feed, $csv);
    } catch (LengthException $issue) {
        http_response_code(413);
        $error = $issue->getMessage();
    } catch (InvalidArgumentException $issue) {
        http_response_code(422);
        $error = $issue->getMessage();
    } catch (PDOException) {
        http_response_code(503);
        $error = 'The reporting database is unavailable. Run database setup and try again.';
    }
} elseif ($method !== 'GET') {
    http_response_code(405);
    header('Allow: GET, POST');
    $error = 'Use the CSV preview form to submit a file.';
}

require dirname(__DIR__) . '/src/ImportPreview/view.php';
