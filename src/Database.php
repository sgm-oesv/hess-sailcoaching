<?php

declare(strict_types=1);

namespace HessSailcoaching;

use PDO;
use RuntimeException;

final class Database
{
    private static ?PDO $connection = null;

    public static function connection(): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $driver = strtolower((string) Config::get('db.driver', 'mysql'));
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        if ($driver === 'sqlite') {
            $path = (string) Config::get('db.sqlite_path', 'storage/database.sqlite');
            if (!str_starts_with($path, '/') && !preg_match('/^[A-Za-z]:[\\\\\/]/', $path)) {
                $path = ROOT_PATH . '/' . $path;
            }
            $directory = dirname($path);
            if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
                throw new RuntimeException('Datenbankverzeichnis konnte nicht erstellt werden.');
            }
            self::$connection = new PDO('sqlite:' . $path, null, null, $options);
            self::$connection->exec('PRAGMA foreign_keys = ON');
            self::$connection->exec('PRAGMA busy_timeout = 5000');
        } elseif ($driver === 'mysql') {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                Config::get('db.host', 'localhost'),
                (int) Config::get('db.port', 3306),
                Config::get('db.name', 'hess_sailcoaching'),
                Config::get('db.charset', 'utf8mb4')
            );
            self::$connection = new PDO(
                $dsn,
                (string) Config::get('db.user', 'root'),
                (string) Config::get('db.password', ''),
                $options
            );
        } else {
            throw new RuntimeException('Nicht unterstützter Datenbanktreiber: ' . $driver);
        }

        return self::$connection;
    }

    public static function setConnection(?PDO $connection): void
    {
        self::$connection = $connection;
    }

    public static function driver(): string
    {
        return strtolower((string) Config::get('db.driver', 'mysql'));
    }

    public static function migrate(): void
    {
        $driver = self::driver();
        if (!in_array($driver, ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('Migration für diesen Treiber nicht verfügbar.');
        }

        $file = ROOT_PATH . '/database/schema-' . $driver . '.sql';
        $sql = file_get_contents($file);
        if ($sql === false) {
            throw new RuntimeException('Schema-Datei nicht lesbar: ' . $file);
        }

        $statements = preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [];
        $pdo = self::connection();
        foreach ($statements as $statement) {
            $statement = trim($statement);
            if ($statement !== '') {
                $pdo->exec($statement);
            }
        }
        self::ensurePdfColumn($pdo, $driver);
    }

    private static function ensurePdfColumn(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $statement = $pdo->query("SHOW COLUMNS FROM page_translations LIKE 'pdf_file'");
            if ($statement->fetch() === false) {
                $pdo->exec('ALTER TABLE page_translations ADD COLUMN pdf_file VARCHAR(255) NULL AFTER header_image');
            }
            return;
        }

        $columns = $pdo->query('PRAGMA table_info(page_translations)')->fetchAll();
        foreach ($columns as $column) {
            if (strtolower((string) $column['name']) === 'pdf_file') {
                return;
            }
        }
        $pdo->exec('ALTER TABLE page_translations ADD COLUMN pdf_file TEXT NULL');
    }
}
