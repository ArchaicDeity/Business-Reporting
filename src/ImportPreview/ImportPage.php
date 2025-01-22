<?php

declare(strict_types=1);

namespace BusinessReporting\ImportPreview;

use BusinessReporting\Database;
use DomainException;
use InvalidArgumentException;
use LengthException;
use PDOException;

require_once __DIR__ . '/Preview.php';
require_once __DIR__ . '/UploadedCsv.php';
require_once __DIR__ . '/ReviewedImport.php';
require_once __DIR__ . '/ConfirmImport.php';

final class ImportPage
{
    public static function show(string $path, string $method): void
    {
        $csrf = null;
        $feed = 'ledger';
        $rows = $receipt = $error = $reviewToken = null;
        try {
            ReviewedImport::startSession();
            if ($method === 'POST') {
                if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 3 * 1024 * 1024) {
                    throw new LengthException('Choose a CSV file no larger than 2 MiB.');
                }
                if (!ReviewedImport::checkCsrf($_POST['csrf'] ?? null)) {
                    http_response_code(403);
                    $error = 'This form expired. Reload the page and try again.';
                } elseif (($_POST['action'] ?? null) === 'confirm') {
                    $receipt = self::confirm($path, $_POST['review'] ?? null);
                    $feed = $receipt['feed'];
                } else {
                    ReviewedImport::discard();
                    $feed = self::selectedFeed($_POST['feed'] ?? null);
                    $rows = self::preview($path, $feed);
                    $reviewToken = ReviewedImport::stage($feed, $rows);
                }
            }
            $csrf = ReviewedImport::csrfToken();
        } catch (LengthException $issue) {
            http_response_code(413);
            $error = $issue->getMessage();
        } catch (InvalidArgumentException $issue) {
            http_response_code(422);
            $error = $issue->getMessage();
        } catch (DomainException $issue) {
            http_response_code(409);
            $error = $issue->getMessage();
        } catch (PDOException) {
            http_response_code(503);
            $error = 'The reporting database is unavailable. Run database setup and try again.';
        } catch (\RuntimeException) {
            http_response_code(503);
            $error = 'The preview session is unavailable. Try again.';
        } finally {
            if (session_status() === PHP_SESSION_ACTIVE) {
                $csrf ??= ReviewedImport::csrfToken();
                session_write_close();
            }
        }

        require __DIR__ . '/view.php';
    }

    private static function selectedFeed(mixed $feed): string
    {
        if (!in_array($feed, ['ledger', 'statement'], true)) {
            throw new InvalidArgumentException('Choose the ledger or statement feed.');
        }
        return $feed;
    }

    private static function preview(string $path, string $feed): array
    {
        $csv = UploadedCsv::read($_FILES['csv'] ?? [], (int) ($_SERVER['CONTENT_LENGTH'] ?? 0));
        return Preview::analyze(Database::connect($path, readOnly: true), $feed, $csv);
    }

    private static function confirm(string $path, mixed $token): array
    {
        $review = ReviewedImport::find($token);
        if ($review === null) {
            throw new DomainException('This preview has expired or was replaced. Preview the file again.');
        }
        if (!isset($review['rows'])) {
            return ConfirmImport::findReceipt(Database::connect($path, readOnly: true), $review['token'])
                ?? throw new DomainException('This receipt is unavailable. Preview the file again.');
        }

        $database = Database::connect($path, mustExist: true);
        $receipt = ConfirmImport::save($database, $review['token'], $review['feed'], $review['rows']);
        ReviewedImport::complete($review);

        return $receipt;
    }
}
