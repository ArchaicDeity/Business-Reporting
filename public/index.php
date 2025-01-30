<?php

declare(strict_types=1);

use BusinessReporting\Database;
use BusinessReporting\ImportPreview\ImportPage;
use BusinessReporting\Layout;
use BusinessReporting\Reporting\ReportPage;

require dirname(__DIR__) . '/src/Database.php';
require dirname(__DIR__) . '/src/Layout.php';
require dirname(__DIR__) . '/src/ImportPreview/ImportPage.php';
require dirname(__DIR__) . '/src/Reporting/ReportPage.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
header('Referrer-Policy: no-referrer');

$method = $_SERVER['REQUEST_METHOD'];
$page = $_GET['page'] ?? 'report';
if (!in_array($page, ['report', 'reconciliation', 'import', 'entry'], true)) {
    http_response_code(404);
    Layout::open('Page not found', '');
    Layout::close();
    exit;
}
if ($method !== 'GET' && !($method === 'POST' && $page === 'import')) {
    http_response_code(405);
    header('Allow: ' . ($page === 'import' ? 'GET, POST' : 'GET'));
    exit($page === 'import' ? 'Use the CSV preview form to submit a file.' : 'Open the report with a GET request.');
}

$path = getenv('REPORTING_DATABASE') ?: Database::DEFAULT_PATH;
match ($page) {
    'import' => ImportPage::show($path, $method),
    'entry' => ReportPage::showEntry($path, $_GET['id'] ?? null),
    default => ReportPage::show($path, $page, $_GET),
};
