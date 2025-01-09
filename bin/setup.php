<?php

declare(strict_types=1);

use BusinessReporting\Database;

require dirname(__DIR__) . '/src/Database.php';

if ($argc > 2 || ($argc === 2 && $argv[1] === '')) {
    fwrite(STDERR, "Usage: php bin/setup.php [database-file]\n");
    exit(2);
}

umask(0077);
$path = $argv[1] ?? dirname(__DIR__) . '/.runtime/reporting.sqlite';
$directory = dirname($path);

try {
    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Cannot create the database directory.');
    }

    $database = Database::connect($path);
    $created = Database::initialize($database);
    $status = $created ? 'Demo database initialized' : 'Demo database already initialized';
    printf("%s: %s\n", $status, $path);
} catch (Throwable $error) {
    fprintf(STDERR, "Database setup failed: %s\n", $error->getMessage());
    exit(1);
}
