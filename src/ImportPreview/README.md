# CSV import preview

The local form accepts a ledger or statement file and returns row outcomes in the same response. PHP owns the temporary upload during the request. An eligible preview stores only normalized rows in the browser's server-side session and expires after 20 minutes. Previewing leaves the reporting database untouched.

## File contract

- The first logical record is exactly `reference,posted_date,department_code,amount`. Use UTF-8 with an optional initial BOM, commas, doubled double quotes, and LF or CRLF record endings. Empty lines are skipped after the header. Record numbering includes the header and skipped lines, and counts a quoted record once.
- Files are limited to 2 MiB, 5,000 non-empty data records, and 8 KiB per logical record including its terminator. A bad header, invalid UTF-8, embedded NUL, excess file size or excess record count rejects the file. Wrong column counts, overlong records and malformed CSV are reported against the record. An unclosed quoted field consumes the remaining input because a later record boundary cannot be inferred reliably.
- Surrounding ASCII spaces and tabs in data fields are trimmed. References and department codes are converted to uppercase. References have 1–40 characters and start with an ASCII letter or digit. Period, underscore and hyphen may follow. Departments must exist in the database.
- Dates are real Gregorian dates in `YYYY-MM-DD` from 2000 through 2099. Amounts are signed USD values with exactly two fractional digits and no separators, between -9999999.99 and 9999999.99. Parsing uses integer cents.

## Row outcomes

| Status | Meaning |
| --- | --- |
| Ready | Valid input with no earlier valid row or saved entry for the reference in the selected feed. |
| Exact duplicate | The date, department, and amount match the saved entry or, for an unsaved reference, the first valid record with that reference in the file. |
| Conflict | The same reference has different date, department, or amount values. Saved entries take precedence when comparing rows. |
| Invalid | CSV or field validation failed. Invalid records do not become a comparison source for later rows. |

[CsvRecords](CsvRecords.php) owns CSV quoting and logical record boundaries. [RowValidation](RowValidation.php) normalizes and validates fields. [Preview](Preview.php) reads departments and relevant references in one SQLite snapshot and classifies rows. The HTTP caller opens SQLite with the read-only flag and query-only mode. A missing database is an error and remains missing.

The regression suite covers parsing, exact amount conversion, database and in-file comparisons, and an actual multipart POST that verifies reporting database bytes remain unchanged. Use fictional files only and run on loopback.

## Confirm an import

[ConfirmImport](ConfirmImport.php) uses the current session's reviewed records. Invalid or conflicting files cannot be confirmed. SQLite obtains the write lock before checking for an existing receipt and reclassifying the records. If a department or reviewed outcome changed, preview the file again. The batch receipt and all ready records are written in one transaction. Exact duplicates are skipped, including all-duplicate files, which get a zero-insert receipt. Retrying the same confirmation within the session and review window returns the original receipt.

The database allows up to 100,000 records per feed. Run setup to upgrade a version 1 database before confirming. The upgrade preserves existing entries and never replays the seeds.
