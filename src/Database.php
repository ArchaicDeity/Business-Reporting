<?php

declare(strict_types=1);

namespace BusinessReporting;

use PDO;
use PDOException;
use RuntimeException;
use Throwable;

final class Database
{
    public const DEFAULT_PATH = __DIR__ . '/../.runtime/reporting.sqlite';
    private const APPLICATION_ID = 0x42525231;
    private const SCHEMA_VERSION = 2;

    public static function connect(string $path, bool $readOnly = false, bool $mustExist = false): PDO
    {
        $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
        if ($readOnly) {
            $options[PDO::SQLITE_ATTR_OPEN_FLAGS] = PDO::SQLITE_OPEN_READONLY;
        } elseif ($mustExist) {
            $options[PDO::SQLITE_ATTR_OPEN_FLAGS] = PDO::SQLITE_OPEN_READWRITE;
        }
        $database = new PDO('sqlite:' . $path, options: $options);
        $database->exec('PRAGMA foreign_keys = ON');
        $database->exec('PRAGMA busy_timeout = 5000');
        if ($readOnly) {
            $database->exec('PRAGMA query_only = ON');
        }

        return $database;
    }

    public static function initialize(PDO $database): bool
    {
        return self::write($database, static fn (): bool => self::initializeIfNeeded($database));
    }

    public static function requireCurrentSchema(PDO $database): void
    {
        if (self::schemaIdentity($database) !== [self::APPLICATION_ID, self::SCHEMA_VERSION]) {
            throw new \DomainException('Run database setup before confirming an import.');
        }
    }

    public static function write(PDO $database, callable $operation): mixed
    {
        $database->exec('BEGIN IMMEDIATE');

        try {
            $result = $operation();
            $database->exec('COMMIT');

            return $result;
        } catch (Throwable $error) {
            try {
                $database->exec('ROLLBACK');
            } catch (PDOException) {
                // SQLite can roll back automatically after an I/O error or a full disk.
            }

            throw $error;
        }
    }

    private static function initializeIfNeeded(PDO $database): bool
    {
        [$id, $version] = self::schemaIdentity($database);

        if ($id === self::APPLICATION_ID && $version === self::SCHEMA_VERSION) {
            return false;
        }

        if ($id === self::APPLICATION_ID && $version === 1) {
            self::upgradeToVersionTwo($database);
            return false;
        }

        if ($id === self::APPLICATION_ID) {
            throw new RuntimeException('Unsupported reporting database schema version.');
        }

        $hasObjects = (bool) $database->query('SELECT EXISTS (SELECT 1 FROM sqlite_schema)')->fetchColumn();
        if ($id !== 0 || $version !== 0 || $hasObjects) {
            throw new RuntimeException('The selected file belongs to another database.');
        }

        self::executeSqlFile($database, '001-baseline.sql');
        self::executeSqlFile($database, 'demo.sql');
        $database->exec('PRAGMA application_id = ' . self::APPLICATION_ID);
        self::upgradeToVersionTwo($database);

        return true;
    }

    private static function schemaIdentity(PDO $database): array
    {
        return [
            (int) $database->query('PRAGMA application_id')->fetchColumn(),
            (int) $database->query('PRAGMA user_version')->fetchColumn(),
        ];
    }

    private static function upgradeToVersionTwo(PDO $database): void
    {
        self::executeSqlFile($database, '002-confirmation.sql');
        $database->exec('PRAGMA user_version = ' . self::SCHEMA_VERSION);
    }

    private static function executeSqlFile(PDO $database, string $name): void
    {
        $sql = @file_get_contents(dirname(__DIR__) . '/database/' . $name);
        if ($sql === false || trim($sql) === '') {
            throw new RuntimeException('Cannot read SQL file ' . $name . '.');
        }

        $database->exec($sql);
    }
}
