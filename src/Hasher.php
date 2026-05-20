<?php

declare(strict_types=1);

namespace App;

use InvalidArgumentException;

/**
 * Wrapper password hashing untuk bcrypt dan Argon2id.
 *
 * Mengekspos API minimal untuk eksperimen: hash, verify, dan inspeksi metadata.
 * Verifikasi mendeteksi algoritma otomatis dari prefix hash, sehingga satu
 * basis data dapat menyimpan campuran hash bcrypt dan Argon2id.
 */
final class Hasher
{
    public const ALGO_BCRYPT = 'bcrypt';
    public const ALGO_ARGON2ID = 'argon2id';

    /**
     * Hash password menggunakan algoritma yang dipilih.
     *
     * @param array{cost?:int,memory_cost?:int,time_cost?:int,threads?:int} $options
     */
    public static function hash(string $password, string $algo, array $options = []): string
    {
        switch ($algo) {
            case self::ALGO_BCRYPT:
                $cost = $options['cost'] ?? Config::bcryptCost();
                self::assertBcryptCost($cost);
                $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => $cost]);
                break;

            case self::ALGO_ARGON2ID:
                $merged = array_merge(Config::argon2idOptions(), array_intersect_key($options, array_flip([
                    'memory_cost', 'time_cost', 'threads',
                ])));
                self::assertArgon2idOptions($merged);
                $hash = password_hash($password, PASSWORD_ARGON2ID, $merged);
                break;

            default:
                throw new InvalidArgumentException("Unknown algorithm: {$algo}");
        }

        if ($hash === false) {
            throw new \RuntimeException("password_hash returned false for algo={$algo}");
        }
        return $hash;
    }

    public static function verify(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    /**
     * Identifikasi algoritma dari string hash.
     */
    public static function detectAlgo(string $hash): string
    {
        if (str_starts_with($hash, '$2y$') || str_starts_with($hash, '$2a$') || str_starts_with($hash, '$2b$')) {
            return self::ALGO_BCRYPT;
        }
        if (str_starts_with($hash, '$argon2id$')) {
            return self::ALGO_ARGON2ID;
        }
        return 'unknown';
    }

    /**
     * Ekstrak parameter dari string hash.
     *
     * @return array<string,int|string>
     */
    public static function info(string $hash): array
    {
        $algo = self::detectAlgo($hash);
        $base = ['algo' => $algo];

        if ($algo === self::ALGO_BCRYPT) {
            // $2y$<cost>$<salt+hash>
            $parts = explode('$', $hash);
            $base['cost'] = isset($parts[2]) ? (int) $parts[2] : 0;
            return $base;
        }

        if ($algo === self::ALGO_ARGON2ID) {
            // $argon2id$v=19$m=<KiB>,t=<iter>,p=<threads>$<salt>$<hash>
            $parts = explode('$', $hash);
            if (isset($parts[3])) {
                foreach (explode(',', $parts[3]) as $kv) {
                    [$k, $v] = explode('=', $kv) + [null, null];
                    if ($k === 'm') {
                        $base['memory_cost'] = (int) $v;
                    } elseif ($k === 't') {
                        $base['time_cost'] = (int) $v;
                    } elseif ($k === 'p') {
                        $base['threads'] = (int) $v;
                    }
                }
            }
            return $base;
        }

        return $base;
    }

    private static function assertBcryptCost(int $cost): void
    {
        if ($cost < 4 || $cost > 31) {
            throw new InvalidArgumentException("bcrypt cost must be 4..31, got {$cost}");
        }
    }

    /** @param array{memory_cost:int,time_cost:int,threads:int} $options */
    private static function assertArgon2idOptions(array $options): void
    {
        if ($options['memory_cost'] < 8) {
            throw new InvalidArgumentException("Argon2id memory_cost too low: {$options['memory_cost']} KiB");
        }
        if ($options['time_cost'] < 1) {
            throw new InvalidArgumentException("Argon2id time_cost must be >= 1");
        }
        if ($options['threads'] < 1) {
            throw new InvalidArgumentException("Argon2id threads must be >= 1");
        }
    }
}
