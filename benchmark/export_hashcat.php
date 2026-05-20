<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use App\Hasher;

/**
 * Generate file hash siap-Hashcat untuk eksperimen offline password cracking.
 *
 * Usage:
 *   php benchmark/export_hashcat.php [--count=N] [--dictionary=path/to/passwords.txt]
 *
 * Default: ambil N=20 password dari built-in sample.
 * Output:
 *   benchmark/results/hashes_bcrypt.txt   — siap untuk `hashcat -m 3200`
 *   benchmark/results/hashes_argon2id.txt — siap untuk `hashcat -m 34000`
 *   benchmark/results/plaintexts.txt      — daftar plaintext (untuk validasi)
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Skrip ini hanya boleh dijalankan dari CLI.\n");
    exit(1);
}

$args = [];
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--')) {
        $kv = explode('=', substr($arg, 2), 2);
        $args[$kv[0]] = $kv[1] ?? '1';
    }
}

$count = (int) ($args['count'] ?? 20);
$dictionaryFile = $args['dictionary'] ?? null;

$passwords = $dictionaryFile !== null
    ? loadDictionary($dictionaryFile, $count)
    : sampleSet($count);

if (count($passwords) === 0) {
    fwrite(STDERR, "Tidak ada password yang dimuat.\n");
    exit(1);
}

$resultsDir = __DIR__ . '/results';
if (!is_dir($resultsDir)) {
    mkdir($resultsDir, 0755, true);
}

$bcryptFile = "{$resultsDir}/hashes_bcrypt.txt";
$argonFile = "{$resultsDir}/hashes_argon2id.txt";
$plaintextFile = "{$resultsDir}/plaintexts.txt";

$bcryptHandle = fopen($bcryptFile, 'w');
$argonHandle = fopen($argonFile, 'w');
$plainHandle = fopen($plaintextFile, 'w');

if ($bcryptHandle === false || $argonHandle === false || $plainHandle === false) {
    fwrite(STDERR, "Gagal membuka file output.\n");
    exit(1);
}

// Pakai parameter konservatif yang masih realistis untuk crack di laptop.
$bcryptOptions = ['cost' => 10];
$argonOptions = ['memory_cost' => 19456, 'time_cost' => 2, 'threads' => 1];

foreach ($passwords as $pw) {
    if (strlen($pw) > 72) {
        // Skip password panjang yang melebihi limit bcrypt agar hasil konsisten.
        continue;
    }
    $bHash = Hasher::hash($pw, Hasher::ALGO_BCRYPT, $bcryptOptions);
    $aHash = Hasher::hash($pw, Hasher::ALGO_ARGON2ID, $argonOptions);

    fwrite($bcryptHandle, $bHash . "\n");
    fwrite($argonHandle, $aHash . "\n");
    fwrite($plainHandle, $pw . "\n");
}

fclose($bcryptHandle);
fclose($argonHandle);
fclose($plainHandle);

printf("Selesai. %d hash bcrypt → %s\n         %d hash Argon2id → %s\n         Plaintext (untuk validasi) → %s\n",
    count($passwords), $bcryptFile, count($passwords), $argonFile, $plaintextFile);

printf("\nContoh perintah Hashcat:\n");
printf("  hashcat -m 3200  -a 0 %s wordlist.txt\n", $bcryptFile);
printf("  hashcat -m 34000 -a 0 %s wordlist.txt\n", $argonFile);

// ---------------------------------------------------------------------------

/**
 * @return array<int,string>
 */
function sampleSet(int $count): array
{
    $base = [
        'password', '123456', 'qwerty', 'letmein', 'football',
        'monkey123', 'iloveyou', 'admin2024', 'Welcome1!', 'Pa55w0rd!',
        'sunshine', 'dragon99', 'master2025', 'trustno1', 'superman7',
        'CorrectHorseBattery!', 'P@ssword123', 'amikom2026', 'purwokerto1',
        'skripsi!Argon',
    ];
    if ($count <= count($base)) {
        return array_slice($base, 0, $count);
    }
    while (count($base) < $count) {
        $base[] = 'extra-' . bin2hex(random_bytes(4));
    }
    return $base;
}

/**
 * @return array<int,string>
 */
function loadDictionary(string $file, int $limit): array
{
    if (!is_file($file)) {
        fwrite(STDERR, "Dictionary tidak ditemukan: {$file}\n");
        exit(1);
    }
    $out = [];
    $fh = fopen($file, 'r');
    if ($fh === false) {
        fwrite(STDERR, "Gagal membuka dictionary: {$file}\n");
        exit(1);
    }
    while (!feof($fh) && count($out) < $limit) {
        $line = rtrim((string) fgets($fh), "\r\n");
        if ($line !== '') {
            $out[] = $line;
        }
    }
    fclose($fh);
    return $out;
}
