# skripsi-bcrypt-vs-argon2id-php

Prototype pendamping skripsi **"Analisis Komparatif bcrypt vs Argon2id pada Aplikasi Web Berbasis PHP:
Ketahanan Password Cracking, Latensi Login, dan Konsumsi Memori"** — Ilham Unggul Pribadi
(22SA31A005), TI Amikom Purwokerto, 2026.

Tujuan prototype:
1. Mendemonstrasikan implementasi autentikasi dual-algoritma (bcrypt & Argon2id) di PHP.
2. Menyediakan CLI benchmark yang menjalankan grid parameter dan mengeluarkan CSV terstruktur.
3. Menyediakan eksport hash siap-`hashcat` untuk eksperimen offline password cracking.

> Prototype akademis. **Bukan untuk produksi.** Lihat bagian *Limitasi* di bawah.

## Daftar Isi
- [Fitur](#fitur)
- [Persyaratan](#persyaratan)
- [Setup](#setup)
- [Menjalankan Web App](#menjalankan-web-app)
- [Menjalankan Benchmark CLI](#menjalankan-benchmark-cli)
- [Eksport Hash untuk Hashcat](#eksport-hash-untuk-hashcat)
- [Struktur Repo](#struktur-repo)
- [Metodologi Pengukuran](#metodologi-pengukuran)
- [Matriks Parameter](#matriks-parameter)
- [Limitasi](#limitasi)
- [Referensi](#referensi)
- [Lisensi](#lisensi)

## Fitur
- Web app PHP vanilla: register + login + dashboard (tanpa framework, agar parameter eksplisit).
- Deteksi algoritma otomatis dari prefix hash (`$2y$` → bcrypt, `$argon2id$` → Argon2id).
- CLI benchmark dengan **worker subprocess per konfigurasi** sehingga peak RSS dapat diukur akurat
  meski libargon2 mengalokasikan memori di luar Zend Memory Manager.
- 5 grid bcrypt × 60 grid Argon2id × 6 profile preset (lihat <ref_file file="benchmark/grid.php"/>).
- Output CSV raw + summary (median, IQR, peak RSS) per konfigurasi.
- Eksport hash siap `hashcat -m 3200` (bcrypt) dan `hashcat -m 34000` (Argon2id).

## Persyaratan
- PHP **8.1+** dengan ekstensi: `sodium`, `pdo_sqlite`, `mbstring`.
- (Opsional) Composer untuk install PHPUnit dev.
- (Opsional) Hashcat 6.2.6+ (mode 34000 untuk Argon2id butuh build dengan PR
  [fse-a/argon2id](https://github.com/hashcat/hashcat/pull/4284) — saat ini belum mainstream).

Verifikasi PHP siap:
```bash
php --version
php -m | grep -iE "argon|sodium|pdo_sqlite|mbstring"
php -r "echo defined('PASSWORD_ARGON2ID') ? 'ARGON2ID OK' : 'NO ARGON2ID'; echo PHP_EOL;"
```

## Setup
```bash
git clone https://github.com/issecrux/skripsi-bcrypt-vs-argon2id-php.git
cd skripsi-bcrypt-vs-argon2id-php

# Opsional: install dev dependencies (PHPUnit) — abaikan kalau tidak butuh test.
composer install
```

SQLite database otomatis dibuat di `data/app.sqlite` saat web app/benchmark pertama jalan.

## Menjalankan Web App
```bash
php -S 127.0.0.1:8080 -t public
# Buka http://127.0.0.1:8080/
```

Alur:
1. `/register.php` → pilih algoritma (bcrypt/Argon2id) + tentukan parameter (cost untuk bcrypt;
   memory_cost/time_cost/threads untuk Argon2id) → submit.
2. `/login.php` → masukkan username + password → halaman dashboard menampilkan algoritma, parameter
   hash, dan latensi `password_verify()`.
3. Login dengan password salah tetap mengeksekusi verify dummy untuk **menghindari timing attack
   user enumeration**.

Reset database (hapus semua user):
```bash
rm data/app.sqlite
```

## Menjalankan Benchmark CLI
```bash
# Default: jalankan semua subset (bcrypt grid + argon2id grid + profiles) dengan 30 run/config.
php benchmark/run_benchmark.php

# Subset profile preset saja (cepat, ideal untuk smoke test):
php benchmark/run_benchmark.php --runs=10 --subset=profiles

# bcrypt-only:
php benchmark/run_benchmark.php --runs=30 --subset=bcrypt

# Argon2id grid lengkap (60 konfigurasi):
php benchmark/run_benchmark.php --runs=30 --subset=argon2id
```

Argumen yang didukung:

| Flag | Default | Keterangan |
|---|---|---|
| `--runs=N` | 30 | Jumlah iterasi hash+verify per konfigurasi |
| `--password=STR` | `CorrectHorseBattery!42` | Password uji (≤72 byte untuk kompatibilitas bcrypt) |
| `--subset=NAME` | `all` | `bcrypt`, `argon2id`, `profiles`, atau `all` |

Output:
- `benchmark/results/raw_<timestamp>.csv` — satu baris per iterasi.
- `benchmark/results/summary_<timestamp>.csv` — agregat per konfigurasi (median, IQR, peak RSS).

## Eksport Hash untuk Hashcat
```bash
# Default: 20 password sampel built-in.
php benchmark/export_hashcat.php

# Dari file dictionary (mis. subset RockYou).
php benchmark/export_hashcat.php --count=100 --dictionary=path/ke/rockyou.txt
```

Output:
- `benchmark/results/hashes_bcrypt.txt` — siap `hashcat -m 3200`.
- `benchmark/results/hashes_argon2id.txt` — siap `hashcat -m 34000`.
- `benchmark/results/plaintexts.txt` — untuk validasi hasil crack.

Detail penggunaan Hashcat (mode, wordlist, opsi `-O`, dsb.) ada di <ref_file file="docs/HASHCAT.md"/>.

## Struktur Repo
```
skripsi-bcrypt-vs-argon2id-php/
├── composer.json
├── phpunit.xml
├── public/                # Web app (document root)
├── src/                   # Hasher, Bench, User, Config, Database, bootstrap
├── benchmark/             # CLI: grid, run_benchmark, export_hashcat + results/
├── sql/schema.sql         # CREATE TABLE users
├── tests/HasherTest.php
└── docs/                  # EXPERIMENT.md, HASHCAT.md
```

## Metodologi Pengukuran
- **Waktu hash & verify** diukur dengan `hrtime(true)` (resolusi nanosecond) → dilaporkan dalam ms.
- **Peak memory** diukur per-konfigurasi via subprocess worker yang membaca
  `getrusage()['ru_maxrss']`. Pendekatan subprocess diperlukan karena Argon2id mengalokasikan memori
  di luar Zend Memory Manager (lewat libargon2), sehingga `memory_get_peak_usage()` saja tidak
  mencerminkan konsumsi memori riil algoritma.
- Setiap konfigurasi dijalankan **N=30 iterasi** (default) — dilaporkan median, Q1, Q3, min, max.
- Ketahanan cracking diukur eksternal via Hashcat (lihat <ref_file file="docs/EXPERIMENT.md"/>).

Detail lengkap rancangan eksperimen, definisi variabel, dan replikasi: <ref_file file="docs/EXPERIMENT.md"/>.

## Matriks Parameter
Lihat <ref_file file="benchmark/grid.php"/>. Default grid (cocok untuk RAM 8 GB):

**bcrypt**: cost ∈ {10, 11, 12, 13, 14}.

**Argon2id** (cartesian product):
- memory_cost (KiB): 19456, 47104, 65536, 131072, 262144 (= 19, 46, 64, 128, 256 MiB)
- time_cost: 1, 2, 3, 4
- parallelism: 1, 2, 4

**Profile preset**:
- `owasp_min`: m=19 MiB, t=2, p=1 (OWASP minimum)
- `owasp_balanced`: m=46 MiB, t=1, p=1 (OWASP balanced)
- `rfc9106_low`: m=64 MiB, t=3, p=4 (RFC 9106 Second Recommended)
- `rfc9106_high`: m=2 GiB, t=1, p=4 (RFC 9106 First Recommended) — butuh RAM ≥4 GB free
- `bcrypt_min`: cost=10 (OWASP minimum)
- `bcrypt_default`: cost=12 (default PHP)

## Limitasi
- **RAM 8 GB** pada hardware target skripsi membatasi pengujian Argon2id m=2 GiB; di
  laptop dengan RAM rendah, profile `rfc9106_high` mungkin mengakibatkan swap / OOM.
- Pengukuran latensi di laptop yang juga menjalankan editor + dev server fluktuatif; gunakan
  N=30 minimum dan laporkan **median + IQR**, bukan rata-rata.
- Hashcat **mode 34000 (Argon2id)** baru di-merge ke build eksperimental (PR fse-a, Juli 2025);
  butuh GPU NVIDIA CUDA atau AMD HIP. Fallback CPU sangat lambat.
- Tidak mengukur kondisi concurrent login (1 request vs N request simultan).
- Pepper tidak diimplementasikan di prototype ini (di-skip secara sadar agar parameter
  algoritma jadi satu-satunya variabel bebas).

## Referensi
- OWASP Foundation, *Password Storage Cheat Sheet*, 2024 — <https://cheatsheetseries.owasp.org/cheatsheets/Password_Storage_Cheat_Sheet.html>
- Biryukov, Dinu, Khovratovich, Josefsson, *RFC 9106: Argon2 Memory-Hard Function for Password
  Hashing and Proof-of-Work Applications*, 2021 — <https://www.rfc-editor.org/rfc/rfc9106.html>
- Provos & Mazières, *A Future-Adaptable Password Scheme*, USENIX 1999 (bcrypt).
- PHP Manual, `password_hash()` — <https://www.php.net/manual/en/function.password-hash.php>
- Hashcat hash modes — <https://hashcat.net/wiki/doku.php?id=example_hashes>

## Lisensi
MIT. Lihat <ref_file file="LICENSE"/>.
