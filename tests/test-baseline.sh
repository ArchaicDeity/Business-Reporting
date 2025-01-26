#!/bin/sh
set -eu

cd "$(dirname "$0")/.."

if [ "$#" -gt 0 ] && [ "$1" = "--container" ]; then
    shift
    exec podman run --rm --pull=never --network=none --memory=256m \
        --security-opt label=disable -v "$PWD:/app:ro" -w /app \
        docker.io/library/php:8.3-cli-bookworm sh tests/test-baseline.sh "$@"
fi

scratch=$(mktemp -d)
trap 'rm -rf -- "$scratch"' EXIT

if [ "$#" -eq 1 ] && [ "$1" = "--upload-safeguard" ]; then
    php tests/import_preview_http_test.php "$scratch"
    php tests/import_confirmation_test.php "$scratch"
    exit
fi

if [ "$#" -ne 0 ]; then
    echo "Usage: sh tests/test-baseline.sh [--container] [--upload-safeguard]" >&2
    exit 2
fi

php -r 'if (PHP_VERSION_ID < 80300 || !extension_loaded("pdo_sqlite")) {
    fwrite(STDERR, "PHP 8.3 or later and pdo_sqlite are required.\n");
    exit(1);
}
echo "PHP ", PHP_VERSION, " with SQLite ", (new PDO("sqlite::memory:"))->query("SELECT sqlite_version()")->fetchColumn(), PHP_EOL;'
php -l bin/setup.php
php -l src/Database.php
php -l tests/database_test.php
for file in public/index.php src/*.php src/ImportPreview/*.php src/Reporting/*.php tests/*.php; do
    php -l "$file"
done
php tests/database_test.php
php tests/import_preview_test.php
php tests/import_preview_http_test.php "$scratch"
php tests/import_confirmation_test.php "$scratch"
php tests/reporting_test.php "$scratch"
php tests/reporting_http_test.php "$scratch"

php bin/setup.php "$scratch/reporting.sqlite"
php bin/setup.php "$scratch/reporting.sqlite"
php -r '$db = new PDO("sqlite:" . $argv[1]);
    if ((int) $db->query("SELECT COUNT(*) FROM source_entries")->fetchColumn() !== 8) {
        exit(1);
    }' "$scratch/reporting.sqlite"

php -r '$db = new PDO("sqlite:" . $argv[1]); $db->exec("CREATE TABLE existing_data (id INTEGER)");' "$scratch/foreign.sqlite"
if php bin/setup.php "$scratch/foreign.sqlite" >"$scratch/rejection.log" 2>&1; then
    echo "Setup unexpectedly accepted a foreign database." >&2
    exit 1
fi
if ! grep -F 'belongs to another database' "$scratch/rejection.log"; then
    cat "$scratch/rejection.log" >&2
    exit 1
fi

printf '%s\n' 'Setup CLI checks passed.'
