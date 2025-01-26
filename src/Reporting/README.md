# Ledger reporting

[ReportPage](ReportPage.php) owns the read-only HTTP workflow and pagination. [Filters](Filters.php) applies one set of validated date and department predicates to the dashboard. [Reports](Reports.php) reads ledger totals and detail.

## Report scope

- From and To dates are both inclusive. With no filters, all saved entries for the selected report are included.
- Ledger reports group saved ledger records by calendar month and department. A group link narrows the detail to that month and department. Entries sort newest first, then by reference. Source links show the feed, amount, date, department, batch, and CSV record number.
- Detail pages have 50 rows. The dashboard uses integer cents for totals.
