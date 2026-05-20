<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use App\Bench;
use App\Hasher;

/**
 * CLI benchmark runner.
 *
 * Mode 1 — parent (default):
 *   php benchmark/run_benchmark.php [--runs=N] [--password=STR] [--subset=bcrypt|argon2id|profiles|all]
 *
 * Mode 2 — worker (dipanggil otomatis oleh parent untuk isolasi pengukuran):
 *   php benchmark/run_benchmark.php --worker --algo=ALGO --options=JSON_BASE64 --runs=N --password=STR
 *
 * Output (parent mode):
 *   benchmark/results/raw_<timestamp>.csv     — pengukuran per-run + per-config
 *   benchmark/results/summary_<timestamp>.csv — agregat (median, IQR, peak memory RSS)
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Skrip ini hanya boleh dijalankan dari CLI.\n");
    exit(1);
}

$args = parseArgs($argv);

if (isset($args['worker'])) {
    runWorker($args);
    exit(0);
}

runParent($args);

// ---------------------------------------------------------------------------

/**
 * @param array<string,string> $args
 */
function runParent(array $args): void
{
    $runs = (int) ($args['runs'] ?? 30);
    $password = (string) ($args['password'] ?? 'CorrectHorseBattery!42');
    $subset = (string) ($args['subset'] ?? 'all');

    if ($runs < 1) {
        fwrite(STDERR, "--runs harus >= 1\n");
        exit(1);
    }
    if (strlen($password) > 72) {
        fwrite(STDERR, "Password contoh dibatasi 72 byte (limit bcrypt).\n");
        exit(1);
    }

    $grid = require __DIR__ . '/grid.php';
    $selected = selectSubset($grid, $subset);

    $timestamp = date('Ymd_His');
    $resultsDir = __DIR__ . '/results';
    if (!is_dir($resultsDir)) {
        mkdir($resultsDir, 0755, true);
    }

    $rawFile = "{$resultsDir}/raw_{$timestamp}.csv";
    $summaryFile = "{$resultsDir}/summary_{$timestamp}.csv";

    $rawHandle = fopen($rawFile, 'w');
    $summaryHandle = fopen($summaryFile, 'w');
    if ($rawHandle === false || $summaryHandle === false) {
        fwrite(STDERR, "Gagal membuka file output.\n");
        exit(1);
    }

    fputcsv($rawHandle, ['config_id', 'algo', 'params', 'run', 'hash_ms', 'verify_ms']);
    fputcsv($summaryHandle, [
        'config_id', 'algo', 'params', 'runs',
        'hash_ms_median', 'hash_ms_q1', 'hash_ms_q3', 'hash_ms_min', 'hash_ms_max',
        'verify_ms_median', 'verify_ms_q1', 'verify_ms_q3',
        'peak_rss_kib', 'theoretical_kib', 'overhead_kib',
        'hashcat_mode',
    ]);

    printf("Benchmark dimulai. runs=%d subset=%s konfigurasi=%d\n", $runs, $subset, count($selected));
    printf("PHP %s, OS %s, %d MB total memory limit\n",
        PHP_VERSION, PHP_OS, (int) (ini_get('memory_limit') === '-1' ? -1 : preg_replace('/[^0-9]/', '', (string) ini_get('memory_limit'))));

    foreach ($selected as $configId => $config) {
        $algo = $config['algo'];
        $options = $config['options'];
        $paramsLabel = describeParams($algo, $options);
        $hashcatMode = $algo === Hasher::ALGO_BCRYPT ? 3200 : 34000;
        $theoreticalKib = estimateTheoreticalMemoryKib($algo, $options);

        $workerOutput = spawnWorker($algo, $options, $runs, $password);
        if ($workerOutput === null) {
            fwrite(STDERR, "[{$configId}] worker gagal — skip\n");
            continue;
        }

        $hashTimes = $workerOutput['hash_ms'];
        $verifyTimes = $workerOutput['verify_ms'];
        $peakRssKib = $workerOutput['peak_rss_kib'];

        foreach ($hashTimes as $i => $h) {
            fputcsv($rawHandle, [
                $configId,
                $algo,
                $paramsLabel,
                $i + 1,
                number_format($h, 4, '.', ''),
                number_format($verifyTimes[$i] ?? 0.0, 4, '.', ''),
            ]);
        }

        $hashIqr = Bench::iqr($hashTimes);
        $verifyIqr = Bench::iqr($verifyTimes);

        fputcsv($summaryHandle, [
            $configId,
            $algo,
            $paramsLabel,
            count($hashTimes),
            number_format(Bench::median($hashTimes), 3, '.', ''),
            number_format($hashIqr['q1'], 3, '.', ''),
            number_format($hashIqr['q3'], 3, '.', ''),
            number_format(min($hashTimes), 3, '.', ''),
            number_format(max($hashTimes), 3, '.', ''),
            number_format(Bench::median($verifyTimes), 3, '.', ''),
            number_format($verifyIqr['q1'], 3, '.', ''),
            number_format($verifyIqr['q3'], 3, '.', ''),
            $peakRssKib,
            $theoreticalKib,
            max(0, $peakRssKib - $theoreticalKib),
            $hashcatMode,
        ]);

        printf(
            "[%s] algo=%s %s hash_median=%.2fms verify_median=%.2fms peak_rss=%s (theor=%s)\n",
            $configId,
            $algo,
            $paramsLabel,
            Bench::median($hashTimes),
            Bench::median($verifyTimes),
            formatKib($peakRssKib),
            formatKib($theoreticalKib)
        );
    }

    fclose($rawHandle);
    fclose($summaryHandle);

    printf("Selesai. Raw: %s\n         Summary: %s\n", $rawFile, $summaryFile);
}

/**
 * @param array<string,string> $args
 */
function runWorker(array $args): void
{
    $algo = (string) ($args['algo'] ?? '');
    $runs = (int) ($args['runs'] ?? 1);
    $password = (string) ($args['password'] ?? 'CorrectHorseBattery!42');
    $optionsRaw = (string) ($args['options'] ?? 'e30=');
    $options = json_decode((string) base64_decode($optionsRaw, true), true);
    if (!is_array($options)) {
        $options = [];
    }

    $hashTimes = [];
    $verifyTimes = [];

    for ($i = 0; $i < $runs; $i++) {
        $hashMeasure = Bench::measure(static fn () => Hasher::hash($password, $algo, $options));
        $hash = $hashMeasure['result'];
        $verifyMeasure = Bench::measure(static fn () => Hasher::verify($password, $hash));

        $hashTimes[] = $hashMeasure['duration_ms'];
        $verifyTimes[] = $verifyMeasure['duration_ms'];
    }

    $rusage = function_exists('getrusage') ? getrusage() : ['ru_maxrss' => 0];
    $peakRssKib = (int) ($rusage['ru_maxrss'] ?? 0);
    if (PHP_OS_FAMILY === 'Darwin') {
        // macOS melaporkan ru_maxrss dalam byte, bukan KiB.
        $peakRssKib = (int) ($peakRssKib / 1024);
    }

    echo json_encode([
        'hash_ms' => $hashTimes,
        'verify_ms' => $verifyTimes,
        'peak_rss_kib' => $peakRssKib,
    ], JSON_THROW_ON_ERROR);
}

/**
 * @param array<string,int> $options
 * @return array{hash_ms:array<int,float>,verify_ms:array<int,float>,peak_rss_kib:int}|null
 */
function spawnWorker(string $algo, array $options, int $runs, string $password): ?array
{
    $php = PHP_BINARY;
    $script = __FILE__;
    $optionsB64 = base64_encode(json_encode($options, JSON_THROW_ON_ERROR));

    $cmd = sprintf(
        '%s %s --worker --algo=%s --runs=%d --password=%s --options=%s',
        escapeshellarg($php),
        escapeshellarg($script),
        escapeshellarg($algo),
        $runs,
        escapeshellarg($password),
        escapeshellarg($optionsB64)
    );

    $output = shell_exec($cmd);
    if ($output === null || $output === '' || $output === false) {
        return null;
    }
    $data = json_decode((string) $output, true);
    if (!is_array($data) || !isset($data['hash_ms'], $data['verify_ms'], $data['peak_rss_kib'])) {
        return null;
    }
    return [
        'hash_ms' => array_map('floatval', $data['hash_ms']),
        'verify_ms' => array_map('floatval', $data['verify_ms']),
        'peak_rss_kib' => (int) $data['peak_rss_kib'],
    ];
}

// ---------------------------------------------------------------------------

/**
 * @param array<int,string> $argv
 * @return array<string,string>
 */
function parseArgs(array $argv): array
{
    $out = [];
    foreach (array_slice($argv, 1) as $arg) {
        if (str_starts_with($arg, '--')) {
            $kv = explode('=', substr($arg, 2), 2);
            $out[$kv[0]] = $kv[1] ?? '1';
        }
    }
    return $out;
}

/**
 * @param array<string,mixed> $grid
 * @return array<string,array{algo:string,options:array<string,int>}>
 */
function selectSubset(array $grid, string $subset): array
{
    $selected = [];
    if ($subset === 'bcrypt' || $subset === 'all') {
        foreach ($grid['bcrypt'] as $i => $cfg) {
            $selected["bcrypt_{$i}"] = $cfg;
        }
    }
    if ($subset === 'argon2id' || $subset === 'all') {
        foreach ($grid['argon2id'] as $i => $cfg) {
            $selected["argon2id_{$i}"] = $cfg;
        }
    }
    if ($subset === 'profiles' || $subset === 'all') {
        foreach ($grid['profiles'] as $name => $cfg) {
            $selected["profile_{$name}"] = $cfg;
        }
    }
    return $selected;
}

/**
 * @param array<string,int> $options
 */
function describeParams(string $algo, array $options): string
{
    if ($algo === 'bcrypt') {
        return 'cost=' . ($options['cost'] ?? '?');
    }
    return sprintf(
        'm=%d t=%d p=%d',
        $options['memory_cost'] ?? 0,
        $options['time_cost'] ?? 0,
        $options['threads'] ?? 0
    );
}

/**
 * Estimasi memori teoretis berdasarkan parameter.
 *
 * - bcrypt: footprint tetap kecil (~4 KiB).
 * - Argon2id: memory_cost (KiB) langsung.
 *
 * @param array<string,int> $options
 */
function estimateTheoreticalMemoryKib(string $algo, array $options): int
{
    if ($algo === 'bcrypt') {
        return 4;
    }
    return (int) ($options['memory_cost'] ?? 0);
}

function formatKib(int $kib): string
{
    if ($kib >= 1048576) {
        return sprintf('%.2f GiB', $kib / 1048576);
    }
    if ($kib >= 1024) {
        return sprintf('%.2f MiB', $kib / 1024);
    }
    return sprintf('%d KiB', $kib);
}
