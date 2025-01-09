CREATE TABLE departments (
    id INTEGER PRIMARY KEY,
    code TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL
) STRICT;

CREATE TABLE import_batches (
    id INTEGER PRIMARY KEY,
    feed TEXT NOT NULL CHECK (feed IN ('ledger', 'statement')),
    UNIQUE (id, feed)
) STRICT;

CREATE TABLE source_entries (
    id INTEGER PRIMARY KEY,
    batch_id INTEGER NOT NULL,
    feed TEXT NOT NULL,
    reference TEXT NOT NULL CHECK (
        length(reference) BETWEEN 1 AND 40
        AND reference GLOB '[A-Z0-9]*'
        AND reference NOT GLOB '*[^A-Z0-9._-]*'
    ),
    source_record INTEGER NOT NULL CHECK (source_record >= 2),
    posted_date TEXT NOT NULL CHECK (
        posted_date BETWEEN '2000-01-01' AND '2099-12-31'
        AND date(posted_date, '+0 days') IS posted_date
    ),
    department_id INTEGER NOT NULL REFERENCES departments (id),
    amount_cents INTEGER NOT NULL CHECK (amount_cents BETWEEN -999999999 AND 999999999),
    FOREIGN KEY (batch_id, feed) REFERENCES import_batches (id, feed),
    UNIQUE (feed, reference),
    UNIQUE (batch_id, source_record)
) STRICT;

CREATE INDEX source_entries_feed_date_department
    ON source_entries (feed, posted_date, department_id);
