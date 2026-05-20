<?php

declare(strict_types=1);

namespace App;

/**
 * Utility pengukuran waktu dan memori untuk eksperimen.
 *
 * Catatan: pengukuran memori per-operasi paling akurat bila dijalankan dalam
 * proses PHP terpisah (lihat benchmark/run_benchmark.php). Helper ini dipakai
 * baik dalam web app (latensi login) maupun dalam benchmark CLI.
 */
final class Bench
{
    /**
     * @template T
     * @param callable():T $fn
     * @return array{result:T,duration_ms:float,peak_memory_bytes:int}
     */
    public static function measure(callable $fn): array
    {
        // memory_reset_peak_usage() tersedia mulai PHP 8.3; di versi lebih lama
        // kita pakai delta peak vs baseline supaya pengukuran ZMM per-operasi tetap bermakna.
        $resetAvailable = function_exists('memory_reset_peak_usage');
        if ($resetAvailable) {
            memory_reset_peak_usage();
            $baselinePeak = 0;
        } else {
            $baselinePeak = memory_get_peak_usage(true);
        }

        $rusageBefore = function_exists('getrusage') ? getrusage() : null;

        $start = hrtime(true);
        $result = $fn();
        $end = hrtime(true);

        $peakZmm = memory_get_peak_usage(true);
        $effectiveZmm = $resetAvailable ? $peakZmm : max(0, $peakZmm - $baselinePeak);

        $rusageAfter = function_exists('getrusage') ? getrusage() : null;
        $rusageMaxRssKib = $rusageAfter !== null ? (int) ($rusageAfter['ru_maxrss'] ?? 0) : 0;

        return [
            'result' => $result,
            'duration_ms' => ($end - $start) / 1_000_000.0,
            // Catatan: untuk Argon2id, memori dialokasikan oleh libargon2 di luar
            // Zend Memory Manager. peak_memory_bytes hanya merefleksikan alokasi
            // ZMM (PHP-level). Untuk mengukur konsumsi memori riil algoritma,
            // pakai rusage_maxrss_kib atau jalankan via subprocess (lihat
            // benchmark/run_benchmark.php yang memakai worker per-config).
            'peak_memory_bytes' => $effectiveZmm,
            'rusage_maxrss_kib' => $rusageMaxRssKib,
        ];
    }

    /**
     * Hitung median dari array float.
     *
     * @param array<int,float> $values
     */
    public static function median(array $values): float
    {
        if ($values === []) {
            return 0.0;
        }
        sort($values);
        $n = count($values);
        $mid = (int) ($n / 2);
        if ($n % 2 === 1) {
            return $values[$mid];
        }
        return ($values[$mid - 1] + $values[$mid]) / 2.0;
    }

    /**
     * @param array<int,float> $values
     * @return array{q1:float,q3:float,iqr:float}
     */
    public static function iqr(array $values): array
    {
        if ($values === []) {
            return ['q1' => 0.0, 'q3' => 0.0, 'iqr' => 0.0];
        }
        sort($values);
        $n = count($values);
        $q1 = $values[(int) max(0, floor($n * 0.25))];
        $q3 = $values[(int) min($n - 1, floor($n * 0.75))];
        return ['q1' => $q1, 'q3' => $q3, 'iqr' => $q3 - $q1];
    }
}
