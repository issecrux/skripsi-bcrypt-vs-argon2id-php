# Metodologi Eksperimen

Dokumen ini menjabarkan rancangan eksperimen yang diturunkan dari Bab 3 skripsi, dilengkapi
definisi operasional variabel dan prosedur replikasi.

## 1. Jenis Penelitian
Kuantitatif eksperimental — deskriptif komparatif. Ada perlakuan (variasi parameter algoritma)
yang efeknya pada metrik performa & keamanan diamati dan dibandingkan.

## 2. Variabel

### 2.1 Variabel Bebas
| Algoritma | Parameter | Domain |
|---|---|---|
| bcrypt | `cost` | 10, 11, 12, 13, 14 |
| Argon2id | `memory_cost` (KiB) | 19456, 47104, 65536, 131072, 262144 |
| Argon2id | `time_cost` (iterasi) | 1, 2, 3, 4 |
| Argon2id | `parallelism` (threads) | 1, 2, 4 |

### 2.2 Variabel Terikat
| Variabel | Definisi Operasional | Satuan | Sumber |
|---|---|---|---|
| Waktu hashing | Selisih `hrtime(true)` sebelum-sesudah `password_hash()` | ms | `App\Bench::measure()` |
| Latensi login | Selisih `hrtime(true)` sebelum-sesudah `password_verify()` | ms | `App\Bench::measure()` |
| Peak memory | `getrusage()['ru_maxrss']` worker subprocess setelah N iterasi | KiB | benchmark/run_benchmark.php |
| Throughput cracking | Hashcat reported `H/s` (mode 3200 / 34000) | hash/detik | Hashcat |
| Success rate cracking | Persentase hash ter-crack dalam time budget tertentu | % | Hashcat |

### 2.3 Variabel Kontrol
- Hardware (mesin uji konsisten antara run).
- PHP version (catat versi).
- Library versions (libargon2).
- Beban sistem (idealnya tutup aplikasi lain saat ukur).
- Password uji (dikunci untuk seluruh grid agar variasi hanya dari parameter).

## 3. Hipotesis Kerja
- **H1**: Latensi `password_verify()` Argon2id meningkat ~linear dengan `memory_cost × time_cost`.
- **H2**: Pada latensi setara, Argon2id memerlukan memori jauh lebih banyak daripada bcrypt
  (sehingga ASIC/FPGA cost penyerang lebih tinggi).
- **H3**: bcrypt dengan cost ≥12 memiliki latensi setara Argon2id dengan m≥46 MiB & t=1
  pada PHP 8.x di laptop kelas i5.
- **H4**: Throughput cracking Hashcat (H/s) untuk Argon2id < bcrypt pada konfigurasi
  rekomendasi OWASP — selisih bertambah ketika `memory_cost` Argon2id dinaikkan.

## 4. Prosedur

### 4.1 Pengukuran Latensi dan Memori (CLI)
1. Pastikan tidak ada workload lain (`htop`, tutup browser/editor opsional).
2. Jalankan smoke test profile preset terlebih dahulu untuk validasi pipeline:
   ```bash
   php benchmark/run_benchmark.php --runs=5 --subset=profiles
   ```
3. Jalankan grid lengkap:
   ```bash
   php benchmark/run_benchmark.php --runs=30 --subset=all
   ```
4. Output: `benchmark/results/raw_<timestamp>.csv` (per-iterasi) dan
   `summary_<timestamp>.csv` (per-konfigurasi).
5. Pelaporan: median + IQR (Q1, Q3) untuk hash_ms dan verify_ms; nilai tunggal peak_rss_kib
   per konfigurasi (sudah merupakan high-water mark proses).

> **Mengapa subprocess?** libargon2 mengalokasikan memori di luar Zend Memory Manager, sehingga
> `memory_get_peak_usage()` selalu melaporkan 0 untuk pool Argon2id. Worker subprocess per
> konfigurasi memungkinkan pengukuran RSS yang akurat lewat `getrusage()`.

### 4.2 Pengujian Cracking (Hashcat)
1. Eksport hash:
   ```bash
   php benchmark/export_hashcat.php --count=50 --dictionary=path/ke/rockyou-subset.txt
   ```
2. Jalankan Hashcat (lihat <ref_file file="docs/HASHCAT.md"/> untuk detail):
   ```bash
   hashcat -m 3200  -a 0 benchmark/results/hashes_bcrypt.txt   wordlist.txt
   hashcat -m 34000 -a 0 benchmark/results/hashes_argon2id.txt wordlist.txt
   ```
3. Catat: hashes/sec, jumlah hash yang dipecahkan vs time budget yang ditetapkan
   (mis. 1 jam, 8 jam, 24 jam).

### 4.3 Replikasi
Konfigurasi minimum untuk replikasi:
- Catat versi PHP (`php -v`), versi libargon2 (`php -i | grep -i argon`), kernel/OS,
  CPU model, RAM total, dan beban sistem saat run.
- Jalankan benchmark **paling tidak 3× pada sesi terpisah** dan pastikan median antar sesi
  konsisten (selisih <10%) sebelum mengambil kesimpulan.

## 5. Pelaporan
Untuk setiap konfigurasi laporkan:
- `algo`, `params`, `runs`, `hash_ms_median`, `verify_ms_median`, `hash_ms_q1`, `hash_ms_q3`,
  `verify_ms_q1`, `verify_ms_q3`, `peak_rss_kib`.

Visualisasi yang disarankan:
- Bar chart: median latensi per konfigurasi.
- Scatter plot: peak_rss vs verify_ms (trade-off memori vs waktu).
- Heatmap (Argon2id): memory_cost × time_cost dengan warna = verify_ms.

## 6. Ancaman terhadap Validitas
- **Validitas internal**: noise dari OS scheduler & cache. Mitigasi: N tinggi + median.
- **Validitas eksternal**: hasil di laptop tidak otomatis generalisasi ke server produksi. Catat
  hardware target di Bab 4.
- **Validitas konstruk**: "konsumsi memori" diukur sebagai RSS proses worker; tidak
  membedakan alokasi PHP interpreter vs libargon2 — tetapi karena worker hanya menjalankan
  hashing, kontribusi PHP relatif konstan (≈18 MiB pada PHP 8.1) dan dapat dijadikan
  baseline (kolom `overhead_kib` di summary).
- **Hashcat 34000**: belum mainstream — versi/build harus dicatat agar reproducible.
