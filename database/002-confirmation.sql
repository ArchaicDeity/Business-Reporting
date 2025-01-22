ALTER TABLE import_batches ADD COLUMN request_token TEXT CHECK (length(request_token) = 64);
ALTER TABLE import_batches ADD COLUMN inserted_count INTEGER CHECK (inserted_count >= 0);
ALTER TABLE import_batches ADD COLUMN duplicate_count INTEGER CHECK (duplicate_count >= 0);
ALTER TABLE import_batches ADD COLUMN confirmed_at TEXT;

CREATE UNIQUE INDEX import_batches_request_token
    ON import_batches (request_token) WHERE request_token IS NOT NULL;
