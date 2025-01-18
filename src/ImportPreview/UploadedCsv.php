<?php

declare(strict_types=1);

namespace BusinessReporting\ImportPreview;

use InvalidArgumentException;
use LengthException;

final class UploadedCsv
{
    public static function read(array $upload, int $requestBytes): string
    {
        $status = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
        // Leave room for multipart framing, including when PHP discarded a large request.
        if ($requestBytes > 3 * 1024 * 1024
            || in_array($status, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            || (int) ($upload['size'] ?? 0) > Preview::MAX_FILE_BYTES) {
            throw new LengthException('Choose a CSV file no larger than 2 MiB.');
        }

        $temporaryFile = $upload['tmp_name'] ?? null;
        if ($status !== UPLOAD_ERR_OK || !is_string($temporaryFile) || !is_uploaded_file($temporaryFile)) {
            throw new InvalidArgumentException('Choose a CSV file to preview. If the upload was interrupted, try again.');
        }

        $csv = @file_get_contents($temporaryFile, false, null, 0, Preview::MAX_FILE_BYTES + 1);
        if ($csv === false) {
            throw new InvalidArgumentException('The upload could not be read. Choose the file again.');
        }
        if (strlen($csv) > Preview::MAX_FILE_BYTES) {
            throw new LengthException('Choose a CSV file no larger than 2 MiB.');
        }

        return $csv;
    }
}
