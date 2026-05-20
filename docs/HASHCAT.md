# Panduan Hashcat untuk Eksperimen Cracking

Dokumen ini berisi instruksi praktis menjalankan Hashcat terhadap hash yang dihasilkan oleh
prototype, termasuk catatan tentang dukungan mode Argon2id yang masih eksperimental.

## 1. Persyaratan
- **Hashcat** versi **6.2.6 atau lebih baru** (mode 34000 Argon2id di-merge via
  [PR #4284](https://github.com/hashcat/hashcat/pull/4284) Juli 2025; pada banyak distro masih
  butuh build dari sumber).
- **GPU driver yang sesuai**:
  - NVIDIA → CUDA Toolkit.
  - AMD (Linux) → ROCm.
  - AMD (Windows) → AMD Adrenalin + HIP SDK.
  - Intel GPU → Intel Graphics Compute Runtime (NEO).
  - CPU only → OpenCL CPU runtime (sangat lambat untuk Argon2id; hanya untuk smoke test).

Verifikasi instalasi:
```bash
hashcat --version
hashcat -I            # List available backend devices
hashcat -m 3200 -b    # Benchmark bcrypt
hashcat -m 34000 -b   # Benchmark Argon2id
```

## 2. Mode Hashcat
| Algoritma | Mode | Catatan |
|---|---|---|
| bcrypt | **3200** | Stabil, didukung sejak Hashcat lama |
| Argon2id | **34000** | Baru (Juli 2025); butuh build versi terbaru |
| Argon2i | 34001 (planned, ikut PR) | Tidak digunakan dalam skripsi ini |
| Argon2d | 34002 (planned, ikut PR) | Tidak digunakan dalam skripsi ini |

## 3. Eksport Hash dari Prototype
```bash
# Default: 20 password sampel built-in.
php benchmark/export_hashcat.php

# Dari file dictionary (mis. subset RockYou).
php benchmark/export_hashcat.php --count=100 --dictionary=/path/ke/rockyou.txt
```

Output:
- `benchmark/results/hashes_bcrypt.txt`
- `benchmark/results/hashes_argon2id.txt`
- `benchmark/results/plaintexts.txt` (untuk validasi)

Format setiap baris sudah sesuai konvensi Hashcat — langsung pakai tanpa konversi.

## 4. Menjalankan Cracking

### 4.1 Dictionary Attack (mode -a 0)
```bash
# bcrypt
hashcat -m 3200 -a 0 \
    benchmark/results/hashes_bcrypt.txt \
    /path/ke/wordlist.txt \
    --status --status-timer=10 \
    -o cracked_bcrypt.txt

# Argon2id
hashcat -m 34000 -a 0 \
    benchmark/results/hashes_argon2id.txt \
    /path/ke/wordlist.txt \
    --status --status-timer=10 \
    -o cracked_argon2id.txt
```

### 4.2 Benchmark Throughput Saja (-b)
```bash
hashcat -m 3200  -b
hashcat -m 34000 -b
```

Catat hashes/sec (H/s) — ini metrik utama untuk perbandingan ketahanan cracking dengan asumsi
attacker memiliki hash database.

### 4.3 Mask Attack (eksperimen pola password)
```bash
# Coba semua password 8 karakter alfanumerik (durasi sangat lama untuk Argon2id).
hashcat -m 3200 -a 3 benchmark/results/hashes_bcrypt.txt '?a?a?a?a?a?a?a?a' --increment
```

## 5. Time Budget Eksperimen
Karena Argon2id memory-hard, cracking bisa sangat lama. Disarankan menetapkan time budget eksplisit:

```bash
hashcat -m 34000 -a 0 hashes.txt wordlist.txt --runtime=3600   # 1 jam
hashcat -m 34000 -a 0 hashes.txt wordlist.txt --runtime=28800  # 8 jam
```

Bandingkan dua angka:
1. **Throughput peak** (`-b` benchmark mode).
2. **Kapasitas attacker realistis**: jumlah hash yang berhasil dipecahkan dalam time budget.

## 6. Cek Hasil & Validasi
```bash
hashcat -m 3200 hashes_bcrypt.txt --show
```

Bandingkan password yang ditemukan dengan `plaintexts.txt` untuk memverifikasi accuracy.

## 7. Tips Reproduksi
- **Catat versi Hashcat & driver** (`hashcat -V`, `hashcat -I`).
- **Catat suhu GPU** — thermal throttling mempengaruhi throughput.
- **Jalankan setiap mode pada GPU yang sama** agar perbandingan adil.
- **Hashcat workfactor** (--workload-profile=3) → tetapkan konsisten.
- **Wordlist** — pakai subset yang sama persis antara kedua algoritma untuk apple-to-apple.

## 8. Troubleshooting
- *"Kernel self-test failed"* → kemungkinan driver/runtime tidak cocok dengan mode. Cek
  `hashcat -I` dan update driver.
- *"No devices found"* → install runtime (CUDA/ROCm/HIP/NEO) sesuai vendor GPU.
- *Hashcat mode 34000 tidak dikenal* → Hashcat masih versi lama; build dari sumber atau pakai
  John the Ripper sebagai alternatif (`john --format=argon2id`).
