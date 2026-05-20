<?php

declare(strict_types=1);

namespace App;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Factory PDO untuk SQLite.
 *
 * Dipakai oleh web app dan benchmark CLI. Default-nya SQLite supaya prototype
 * portable; untuk MySQL/MariaDB, set APP_DB_DSN secara manual.
 */
final class Database
{
    private static ?PDO $instance = null;

    public static function connection(): PDO
    {
        if (self::$instance instanceof PDO) {
            return self::$instance;
        }

        $dsn = getenv('APP_DB_DSN');
        $user = getenv('APP_DB_USER') ?: null;
        $pass = getenv('APP_DB_PASS') ?: null;

        if ($dsn === false || $dsn === '') {
            $dsn = 'sqlite:' . Config::databasePath();
        }

        try {
            $pdo = new PDO($dsn, $user ?: null, $pass ?: null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            throw new RuntimeException('Database connection failed: ' . $e->getMessage(), 0, $e);
        }

        if (str_starts_with($dsn, 'sqlite:')) {
            $pdo->exec('PRAGMA journal_mode = WAL;');
            $pdo->exec('PRAGMA foreign_keys = ON;');
        }

        self::ensureSchema($pdo);

        self::$instance = $pdo;
        return $pdo;
    }

    private static function ensureSchema(PDO $pdo): void
    {
        $schemaFile = dirname(__DIR__) . '/sql/schema.sql';
        if (!is_file($schemaFile)) {
            return;
        }
        $sql = (string) file_get_contents($schemaFile);
        if ($sql !== '') {
            $pdo->exec($sql);
        }
    }

    public static function reset(): void
    {
        self::$instance = null;
    }
}
