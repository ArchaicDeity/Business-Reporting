# Business Reporting & Reconciliation

A local PHP and SQLite application for fictional business reporting. Preview and confirm ledger and statement imports, filter and drill into ledger totals, reconcile the two feeds, and download Excel workbooks.

## Screenshots

### Reporting dashboard

![Reporting dashboard showing a $124.75 ledger total, quick date ranges, More filters, and department totals](screenshots/dashboard.png)

### CSV import preview

![CSV preview showing one ready record, one exact duplicate, one conflict, and one invalid record with validation details](screenshots/import-preview.png)

### Reconciliation

![Ledger and statement comparison showing matched, mismatched, and missing records with a $23.00 net variance](screenshots/reconciliation.png)

## Setup

Requires PHP 8.3 with `pdo_sqlite`, Phar, and XMLWriter, and SQLite 3.37 or later.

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

To run the application in Podman with a persistent local database, start a loopback-only server from the repository root.

```sh
podman run --rm -p 127.0.0.1:8080:8080 -v "$PWD:/app:ro,Z" \
  -v business-reporting-data:/data -e REPORTING_DATABASE=/data/reporting.sqlite \
  -w /app docker.io/library/php:8.3-cli-bookworm \
  sh -ec 'php bin/setup.php "$REPORTING_DATABASE"; exec php -d upload_max_filesize=2M -d post_max_size=3M -d max_file_uploads=1 -S 0.0.0.0:8080 -t public'
```

## Database

| Table | Responsibility |
| --- | --- |
| `departments` | A unique code and display name for each department. |
| `import_batches` | Identifies each source batch and holds the confirmation timestamp, counts, and unique retry token for confirmed imports. |
| `source_entries` | A dated department entry with a batch, feed, source record number, business reference, and a signed amount in USD cents. |

A business reference is unique within its feed, so the same reference can appear once in each feed. Foreign keys require a valid department and a batch from the same feed. The schema checks canonical references, calendar dates, and the permitted integer amount range. The index on feed, date and department supports reporting filters.

`bin/setup.php` calls the database initializer in `src/Database.php`. A fresh setup applies the [baseline schema](database/001-baseline.sql), [demo fixture](database/demo.sql), and [confirmation migration](database/002-confirmation.sql) in one transaction. Back up an existing database before upgrading. Setup upgrades version 1 without reseeding and rolls back failed schema changes. To return to version 1, restore the pre-upgrade backup.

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

Remove the conflicting B row and preview again to confirm one insert and skip one duplicate. Confirmation checks the current database and saves the reviewed batch in a single transaction. An eligible preview expires after 20 minutes.

## Reports and reconciliation

Open the dashboard at `http://127.0.0.1:8080/`. Choose a quick date range or filter by date and department. Open **More filters** to search by reference prefix or change the sort order. Select a monthly ledger group or an individual reference to drill into the data. Reconciliation compares the saved ledger and statement feeds and shows differences or entries missing from one side. Download Excel from either view to export the current selection.

For the seeded data, reconciliation shows one matched pair, two mismatches, one ledger-only entry, and one statement-only entry. Reference E has zero monetary variance but differs in date and department.

## Architecture and verification

The HTTP entry point routes to the [import feature](src/ImportPreview/README.md) or the [reporting feature](src/Reporting/README.md). The database module owns transaction setup and schema upgrades. Confirmation is the only workflow that writes reporting entries. Report queries and workbook exports open SQLite read-only, and the browser serves only files in `public/`.

`sh tests/test-baseline.sh` runs schema, migration, preview, confirmation, totals, reconciliation, HTTP, and workbook checks against disposable fixtures. The tests cover stale reviews, concurrent retries, transaction rollback, unchanged read-only data, and workbook cell types.
