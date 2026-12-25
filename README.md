# CBT Pro — Laravel + MySQL (Kapasitas 1.000 Peserta Bersamaan)

Aplikasi **Computer-Based Test (CBT)** berbasis **Laravel 13 + MySQL 8.0 + Redis 7 + Nginx** yang dirancang agar tetap ringan, cepat, dan tahan banting saat **1.000 peserta** memulai ujian, melakukan auto-save jawaban, dan mengumpulkan ujian secara bersamaan.

---

## Arsitektur 1.000 Concurrent Users

```text
1.000 Browser Peserta (localStorage backup + batch auto-save)
        │
        ▼
   Nginx 1.27 (gzip, aset statis immutable, fastcgi keepalive)
        │
        ▼
   PHP 8.3-FPM (OPcache + pool static 64 workers)
     ├──► Redis 7 (cache paket soal, kunci jawaban, sesi, statistik monitor 5 dtk)
     └──► MySQL 8.0 InnoDB (composite index, UNIQUE constraint, bulk UPSERT)
```

### Optimasi Utama yang Sudah Terpasang
1. **Cache paket soal & kunci jawaban di Redis** (`ExamCacheService`): Saat 1.000 peserta menekan *Mulai Ujian* bersamaan, soal dibaca dari memori Redis — **bukan** 1.000 × 50 query ke MySQL.
2. **Bulk UPSERT auto-save** (`POST /ujian/sesi/{id}/sync`): Browser menyimpan cadangan jawaban di `localStorage` dulu, lalu menyinkronkan batch perubahan ke server dalam **1 query SQL `INSERT ... ON DUPLICATE KEY UPDATE`**.
3. **Zero answer leak**: Kolom `correct_option` selalu dihapus sebelum paket soal di-cache dan dikirim ke peserta.
4. **Anti double-session**: `UNIQUE(exam_id, user_id)` pada `exam_sessions` mencegah sesi ganda walau peserta klik *Mulai* berkali-kali.
5. **Single-device login lock**: `active_token` mengunci sesi ke satu perangkat; pengawas bisa klik **Reset Login** jika perangkat peserta mati.
6. **Timer tervalidasi server**: Dihitung dari `server_now` dan `expires_at` di server dengan grace window jaringan 20 detik.
7. **Monitor pengawas di-cache 5 detik**: Banyak pengawas memantau bersamaan tidak membebani MySQL.

---

## Fitur Utama
- **Portal Peserta (`/ujian`)**
  - Login dengan NISN / Username + password
  - Token ujian 6 karakter
  - Pilihan Ganda (A–E) + gambar pendukung + Esai
  - Acak urutan soal & acak pilihan jawaban
  - Navigasi nomor soal (Terjawab / Ragu-ragu / Kosong / Dibuka)
  - Pintasan keyboard: `A–E` pilih jawaban, `←/→` pindah soal, `R` ragu-ragu
  - Deteksi pindah tab (*anti-cheat*) dengan batas otomatis
  - Auto-save tahan putus koneksi + konfirmasi kumpul ujian
- **Panel Admin & Pengawas (`/admin`)**
  - Dashboard ringkasan & Monitor Pengawas *real-time*
  - Kontrol pengawas: **Reset Login**, **+10 Menit**, **Paksa Selesai**, **Buka Ulang**
  - CRUD Paket Ujian, acak ulang token, tombol **Warm Cache**
  - Bank Soal + unggah gambar + **Impor Soal Massal CSV** + template
  - Manajemen Peserta + **Impor 1.000+ Peserta CSV** (chunked upsert cepat)
  - Koreksi Esai manual dengan hitung ulang nilai akhir (skala 0–100)
  - Ekspor hasil ujian ke **CSV kompatibel Excel (UTF-8 BOM + proteksi formula injection)**

---

## Akun Demo (Setelah Seed)

| Peran | Username | Password |
| :--- | :--- | :--- |
| Admin | `admin` | `admin123` |
| Pengawas | `pengawas` | `pengawas123` |
| Peserta | `2026001` .. `2026005` | `siswa123` |

Token ujian aktif demo: **`CBT202`**

---

## Menjalankan dengan Docker Compose (Produksi / VPS)

```bash
cp .env.example .env
php artisan key:generate   # atau generate manual di .env

docker compose up -d --build
docker compose exec app php artisan migrate --force
docker compose exec app php artisan db:seed --force
docker compose exec app php artisan storage:link
```

Akses aplikasi di `http://IP_SERVER:8080`.

### Rekomendasi Spesifikasi VPS untuk 1.000 Peserta Bersamaan
- **Minimum**: 4 vCPU, 8 GB RAM, SSD NVMe (Ubuntu 24.04)
- **Nyaman / Disarankan**: 8 vCPU, 16 GB RAM, SSD NVMe
- Sesuaikan `pm.max_children` di `docker/php/www.conf` dan `innodb_buffer_pool_size` di `docker/mysql/my.cnf` dengan kapasitas RAM VPS.

---

## Menjalankan Secara Lokal (Pengembangan)

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite   # atau atur DB_CONNECTION=mysql di .env
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

---

## Simulasi Load Test 1.000 Peserta (`k6`)

1. Generate 1.000 akun peserta uji (`LT0001`–`LT1000`, password `loadtest123`) & paket 50 soal (token `LOAD99`):
   ```bash
   php artisan cbt:seed-loadtest --users=1000 --questions=50
   ```
2. Jalankan skrip uji beban:
   ```bash
   k6 run -e BASE_URL=http://localhost:8080 -e EXAM_ID=2 -e TOKEN=LOAD99 loadtest/cbt-1000.js
   ```
   *(Sesuaikan `EXAM_ID` sesuai output perintah `cbt:seed-loadtest`.)*

---

## Tips Hari-H Ujian 1.000 Peserta
1. **15 menit sebelum mulai**, klik tombol **Warm Cache** pada menu *Paket Ujian* agar semua soal sudah ada di RAM Redis.
2. Pastikan **`APP_DEBUG=false`**, **`CACHE_STORE=redis`**, dan **`SESSION_DRIVER=redis`**.
3. Gunakan **Cloudflare / CDN** di depan Nginx jika peserta mengakses dari luar jaringan sekolah.
4. Uji kapasitas server dengan `k6` minimal 1 hari sebelum ujian sebenarnya.
