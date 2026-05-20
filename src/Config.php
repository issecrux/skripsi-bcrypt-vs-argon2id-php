<?php

declare(strict_types=1);

namespace App;

/**
 * Konfigurasi aplikasi.
 *
 * Default value bisa di-override lewat environment variable.
 * Tujuan: parameter eksperimen tetap deterministik per-run,
 * tetapi mudah diubah dari CLI/web tanpa edit kode.
 */
final class Config
{
    /** Default cost untuk bcrypt (OWASP minimum = 10). */
    public const DEFAULT_BCRYPT_COST = 12;

    /** Default Argon2id parameters (OWASP recommendation). */
    public const DEFAULT_ARGON2ID_MEMORY_COST = 47104; // KiB ≈ 46 MiB (OWASP balanced)
    public const DEFAULT_ARGON2ID_TIME_COST = 1;
    public const DEFAULT_ARGON2ID_THREADS = 1;

    public static function databasePath(): string
    {
        $env = getenv('APP_DB_PATH');
        if ($env !== false && $env !== '') {
            return $env;
        }

        $dataDir = dirname(__DIR__) . '/data';
        if (!is_dir($dataDir)) {
            mkdir($dataDir, 0755, true);
        }

        return $dataDir . '/app.sqlite';
    }

    public static function bcryptCost(): int
    {
        $env = getenv('APP_BCRYPT_COST');
        return $env !== false && $env !== '' ? (int) $env : self::DEFAULT_BCRYPT_COST;
    }

    /** @return array{memory_cost:int,time_cost:int,threads:int} */
    public static function argon2idOptions(): array
    {
        $memory = getenv('APP_ARGON2ID_MEMORY_COST');
        $time = getenv('APP_ARGON2ID_TIME_COST');
        $threads = getenv('APP_ARGON2ID_THREADS');

        return [
            'memory_cost' => $memory !== false && $memory !== '' ? (int) $memory : self::DEFAULT_ARGON2ID_MEMORY_COST,
            'time_cost'   => $time !== false && $time !== '' ? (int) $time : self::DEFAULT_ARGON2ID_TIME_COST,
            'threads'     => $threads !== false && $threads !== '' ? (int) $threads : self::DEFAULT_ARGON2ID_THREADS,
        ];
    }

    public static function sessionName(): string
    {
        return 'BCRYPT_ARGON2_SID';
    }
}
