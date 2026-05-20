<?php

declare(strict_types=1);

namespace App;

use PDO;
use RuntimeException;

/**
 * Repository sederhana untuk user.
 *
 * Tabel `users` (lihat sql/schema.sql) menyimpan username + password hash +
 * metadata algoritma. Metadata berguna untuk audit eksperimen (algoritma yang
 * dipakai, kapan dibuat, parameter apa).
 */
final class User
{
    public static function register(string $username, string $password, string $algo, array $options = []): int
    {
        $username = trim($username);
        if ($username === '' || strlen($username) > 64) {
            throw new RuntimeException('Username harus 1-64 karakter.');
        }
        if (strlen($password) < 8) {
            throw new RuntimeException('Password minimal 8 karakter.');
        }
        if ($algo === Hasher::ALGO_BCRYPT && strlen($password) > 72) {
            throw new RuntimeException('bcrypt membatasi password maksimal 72 byte.');
        }

        $hash = Hasher::hash($password, $algo, $options);
        $info = Hasher::info($hash);

        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO users (username, password_hash, algo, params, created_at) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $username,
            $hash,
            $info['algo'] ?? $algo,
            json_encode($info, JSON_UNESCAPED_SLASHES),
            date('c'),
        ]);
        return (int) $pdo->lastInsertId();
    }

    /**
     * @return array{id:int,username:string,password_hash:string,algo:string,params:string,created_at:string}|null
     */
    public static function findByUsername(string $username): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM users WHERE username = ?');
        $stmt->execute([$username]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public static function deleteAll(): void
    {
        Database::connection()->exec('DELETE FROM users');
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public static function all(): array
    {
        $stmt = Database::connection()->query('SELECT id, username, algo, params, created_at FROM users ORDER BY id ASC');
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
