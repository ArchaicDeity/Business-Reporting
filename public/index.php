<?php

declare(strict_types=1);

use BusinessReporting\Database;
use BusinessReporting\ImportPreview\ImportPage;

require dirname(__DIR__) . '/src/Database.php';
require dirname(__DIR__) . '/src/ImportPreview/ImportPage.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
header('Referrer-Policy: no-referrer');

$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Use the CSV preview form to submit a file.');
}

ImportPage::show(getenv('REPORTING_DATABASE') ?: Database::DEFAULT_PATH, $method);
