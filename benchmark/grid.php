<?php

declare(strict_types=1);

/**
 * Definisi grid parameter eksperimen.
 *
 * Disusun konservatif untuk RAM 8 GB. Untuk hardware yang lebih besar, ubah
 * array memory_cost di bawah ini (mis. tambahkan 2_097_152 untuk RFC 9106
 * First Recommended 2 GiB).
 */

return [
    // bcrypt: variasi cost.
    'bcrypt' => array_map(
        static fn (int $cost): array => ['algo' => 'bcrypt', 'options' => ['cost' => $cost]],
        [10, 11, 12, 13, 14]
    ),

    // Argon2id: cartesian product memory_cost x time_cost x parallelism.
    'argon2id' => (static function (): array {
        $configs = [];
        $memories = [19456, 47104, 65536, 131072, 262144]; // KiB: 19, 46, 64, 128, 256 MiB
        $times = [1, 2, 3, 4];
        $threads = [1, 2, 4];
        foreach ($memories as $m) {
            foreach ($times as $t) {
                foreach ($threads as $p) {
                    $configs[] = [
                        'algo' => 'argon2id',
                        'options' => [
                            'memory_cost' => $m,
                            'time_cost' => $t,
                            'threads' => $p,
                        ],
                    ];
                }
            }
        }
        return $configs;
    })(),

    // Profile preset siap pakai untuk reporting di skripsi.
    'profiles' => [
        'owasp_min' => [
            'algo' => 'argon2id',
            'options' => ['memory_cost' => 19456, 'time_cost' => 2, 'threads' => 1],
        ],
        'owasp_balanced' => [
            'algo' => 'argon2id',
            'options' => ['memory_cost' => 47104, 'time_cost' => 1, 'threads' => 1],
        ],
        'rfc9106_low' => [
            'algo' => 'argon2id',
            'options' => ['memory_cost' => 65536, 'time_cost' => 3, 'threads' => 4],
        ],
        'rfc9106_high' => [
            'algo' => 'argon2id',
            'options' => ['memory_cost' => 2_097_152, 'time_cost' => 1, 'threads' => 4],
        ],
        'bcrypt_min' => [
            'algo' => 'bcrypt',
            'options' => ['cost' => 10],
        ],
        'bcrypt_default' => [
            'algo' => 'bcrypt',
            'options' => ['cost' => 12],
        ],
    ],
];
