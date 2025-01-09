INSERT INTO departments (id, code, name) VALUES
    (1, 'OPS', 'Operations'),
    (2, 'SALES', 'Sales');

INSERT INTO import_batches (id, feed) VALUES
    (1, 'ledger'),
    (2, 'statement');

INSERT INTO source_entries (batch_id, feed, reference, source_record, posted_date, department_id, amount_cents) VALUES
    (1, 'ledger',    'A', 2, '2025-01-09', 1, 10000),
    (1, 'ledger',    'B', 3, '2025-01-10', 1, -2525),
    (1, 'ledger',    'C', 4, '2025-01-11', 2,  4000),
    (1, 'ledger',    'E', 5, '2025-01-31', 1,  1000),
    (2, 'statement', 'A', 2, '2025-01-09', 1, 10000),
    (2, 'statement', 'B', 3, '2025-01-10', 1, -2025),
    (2, 'statement', 'D', 4, '2025-01-11', 2,  1200),
    (2, 'statement', 'E', 5, '2025-02-01', 2,  1000);
