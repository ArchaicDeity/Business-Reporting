# Reporting and reconciliation

[ReportPage](ReportPage.php) owns the read-only HTTP workflow and pagination. [Filters](Filters.php) applies one set of validated date and department predicates to the dashboard and exports. [Reports](Reports.php) reads ledger totals and detail. [Reconciliation](Reconciliation.php) pairs both feeds by canonical reference and classifies the results. [Export](Export.php) maps those same queries to workbook sheets. [Xlsx](Xlsx.php) only serializes typed cells into a SpreadsheetML package.

## Report scope

- From and To dates are both inclusive. With no filters, all saved entries for the selected report are included.
- Ledger reports group saved ledger records by calendar month and department. A group link narrows the detail and export to that month and department. Entries sort newest first, then by reference. Source links show the feed, amount, date, department, batch, and CSV record number.
- Reconciliation includes a pair if either side independently matches all selected filters. The other side remains visible even when its date or department is outside the filters. A missing side contributes zero to variance and is shown as missing. Variance is ledger minus statement in USD. Any difference in date, department or cents is a mismatch, even at zero variance.
- Detail pages have 50 rows. Reconciliation sorts by reference. The dashboard and XLSX writer use integer cents for all totals.

## Workbooks

A ledger workbook contains separate summary and detail sheets. A reconciliation workbook contains status totals and paired rows. Exports include all matching detail rows up to 10,000, independent of dashboard pagination. Narrow the filters if a download exceeds that limit.

The report is read within one SQLite snapshot and the complete workbook is built before the download starts. Identifiers and other text use literal cells, dates use a date format, and amounts use numeric cells with two decimal places. PHP's Phar and XMLWriter extensions are required. Files are generated in private temporary storage and removed after packaging.
