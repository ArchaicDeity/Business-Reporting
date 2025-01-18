# Business Reporting & Reconciliation

A PHP and SQLite portfolio project for fictional business reporting. The baseline sets up a local database with separate ledger and statement entries.

## Setup

Requires PHP 8.3 with `pdo_sqlite` and SQLite 3.37 or later.

```sh
php bin/setup.php
sh tests/test-baseline.sh
```

Setup creates `.runtime/reporting.sqlite` and loads the demo data on the first run. Subsequent runs preserve the existing database. To create a fresh demo, supply a new database file with `php bin/setup.php path/to/demo.sqlite`. Keep database files private and outside any web document root.

If PHP is unavailable locally, run the same setup and tests with Docker or Podman. The example keeps the source mount read-only and places the disposable database inside the container.

```sh
podman run --rm --userns=keep-id -v "$PWD:/app:ro,Z" -w /app docker.io/library/php:8.3-cli-bookworm \
  sh -ec 'php bin/setup.php /tmp/reporting.sqlite; sh tests/test-baseline.sh'
```

With Docker, use `docker` and omit `--userns=keep-id`. On a host without SELinux, omit the volume's `,Z` option.

With the PHP image already cached in Podman, run `sh tests/test-baseline.sh --container` to run the full suite in a disposable container.

## Database

| Table | Responsibility |
| --- | --- |
| `departments` | A unique code and display name for each department. |
| `import_batches` | Identifies the ledger or statement batch an entry came from. |
| `source_entries` | A dated department entry with a batch, feed, source record number, business reference, and a signed amount in USD cents. |

A business reference is unique within its feed, so the same reference can appear once in each feed. Foreign keys require a valid department and a batch from the same feed. The schema checks canonical references, calendar dates, and the permitted integer amount range. The index on feed, date and department supports reporting filters.

`bin/setup.php` calls the single database initializer in `src/Database.php`. It applies the [version 1 schema](database/001-baseline.sql) and [demo fixture](database/demo.sql) in one transaction. A setup failure rolls back schema and seed changes. Setup also checks the SQLite application identifier and schema version before making changes.

The fixture contains eight entries across two departments. January ledger entries total **$124.75**. Across both feeds, the ledger total less the statement total is **$23.00**.

## CSV import preview

After database setup, start the local preview and open `http://127.0.0.1:8080/`.

```sh
php -d upload_max_filesize=2M -d post_max_size=3M -d max_file_uploads=1 -S 127.0.0.1:8080 -t public
```

Select a feed and upload a fictional UTF-8 CSV. The [CSV preview reference](src/ImportPreview/README.md) documents the exact format, validation limits, and how duplicate and conflicting rows are classified.

```csv
reference,posted_date,department_code,amount
A,2025-01-09,OPS,100.00
B,2025-01-10,OPS,-20.25
F,2025-01-12,SALES,25.00
```

For the seeded ledger, these rows show one exact duplicate, one conflict, and one ready record. Previewing leaves the reporting database untouched.
