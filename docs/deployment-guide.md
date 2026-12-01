# Panduan Deployment

Panduan lengkap untuk deploy dan update aplikasi Laravel LMS di VPS (Virtual Private Server).

## Persyaratan Server

- Ubuntu 20.04/22.04/24.04 LTS
- PHP 8.2+ dengan ekstensi: mysql, zip, gd, mbstring, curl, xml, bcmath, intl
- Composer 2.x
- Node.js 24 (sesuai `.nvmrc`)
- MySQL 8.0+
- Nginx atau Apache
- SSL Certificate (Let's Encrypt)
- Minimum 2GB RAM (4GB+ direkomendasikan)

## Setup Awal di VPS

### 1. Clone Repository

```bash
cd /var/www
git clone <repository-url> lms
cd lms
```

### 2. Install Dependencies

```bash
composer install --no-dev --optimize-autoloader
npm ci
npm run build
```

### 3. Konfigurasi Environment

```bash
cp .env.example .env
php artisan key:generate
```

Edit file `.env` dan sesuaikan:
- `APP_URL` — domain kamu
- `DB_*` — kredensial database
- `MAIL_*` — konfigurasi email
- `AI_*` — API key AI (opsional)

### 4. Setup Database

```bash
php artisan migrate --force
php artisan db:seed
php artisan storage:link
```

### 5. Optimasi

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
```

### 6. Permission

```bash
chmod -R 775 storage bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
```

## Deploy Update

Gunakan script `deploy.sh` yang sudah tersedia di root project:

```bash
chmod +x deploy.sh
./deploy.sh
```

Script ini otomatis melakukan:
1. Aktifkan maintenance mode
2. Reset perubahan lokal (`git checkout -- .` & `git clean -fd`) lalu pull dari git
3. Install dependencies PHP dan Node.js
4. Build assets (Vite)
5. Jalankan migrasi database
6. Cache config, route, view, event
7. Restart queue worker
8. Set permission
9. Nonaktifkan maintenance mode

## Konfigurasi Nginx

```nginx
server {
    listen 80;
    server_name yourdomain.com;
    return 301 https://$server_name$request_uri;
}

server {
    listen 443 ssl;
    server_name yourdomain.com;
    root /var/www/lms/public;

    ssl_certificate /etc/letsencrypt/live/yourdomain.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/yourdomain.com/privkey.pem;

    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.2-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

## Queue Worker (Supervisor) — WAJIB

> ⚠️ **WAJIB.** Tanpa queue worker, seluruh background job (notifikasi push/database & email, job import Excel, job analytics) **tidak pernah diproses** — job hanya menumpuk di tabel `jobs` dan aplikasi tampak normal tetapi fitur-fitur tersebut diam-diam gagal.

Buat file `/etc/supervisor/conf.d/lms-worker.conf`:

```ini
[program:lms-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/lms/artisan queue:work --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/www/lms/storage/logs/worker.log
stopwaitsecs=3600
```

Kemudian:

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start lms-worker:*
```

## Scheduler (Cron) — WAJIB

> ⚠️ **WAJIB.** Tanpa baris cron ini, **tidak ada** task terjadwal yang berjalan: sertifikat tidak auto-generate, reminder deadline tugas tidak terkirim, user terblokir tidak di-unblock, dan laporan analytics tidak dikirim.

Tambahkan ke crontab (`crontab -e`):

```
* * * * * cd /var/www/lms && php artisan schedule:run >> /dev/null 2>&1
```

Scheduler menjalankan (lihat `routes/console.php`):
- `certificates:generate` — sertifikat auto-generate untuk enrollment selesai (harian 02:00)
- `assignments:send-deadline-reminders` — reminder deadline tugas H-24 (setiap jam)
- `cheating:auto-unblock --days=7` — auto-unblock user setelah 7 hari (harian 01:00)
- `notifications:cleanup-subscriptions` — cleanup push subscription (mingguan)
- Laporan analytics harian (08:00), mingguan (Senin 09:00), bulanan (tanggal 1 10:00)

### Daftar Fitur yang Bergantung pada Queue/Cron

Seluruh fitur otomatis berikut **tidak akan berfungsi** tanpa queue worker + cron:
sertifikat auto-generate, reminder deadline tugas H-24, notifikasi push/database & email,
auto-unblock user setelah 7 hari, laporan analytics harian/mingguan/bulanan, dan cleanup
push subscription.

### Verifikasi Cepat Queue & Scheduler

```bash
# Queue worker: 2 proses RUNNING?
sudo supervisorctl status lms-worker:*

# Uji proses 1 job secara manual
cd /var/www/lms && php artisan queue:work --once

# Scheduler: semua task terdaftar?
cd /var/www/lms && php artisan schedule:list

# Cron schedule:run terpasang (harus tepat 1 baris)?
crontab -l | grep schedule:run

# Cek error
tail -n 50 /var/www/lms/storage/logs/laravel.log
tail -n 50 /var/www/lms/storage/logs/worker.log
```

Untuk troubleshooting rinci langkah demi langkah, lihat [`docs/vps-supervisor-cron-guide.md`](vps-supervisor-cron-guide.md:1).

## Kapasitas Ujian Massal (87+ PC)

> **Koreksi penting (hasil verifikasi langsung di VPS produksi).**
> Spesifikasi server produksi yang terverifikasi adalah **2 core CPU, 1.9 GiB RAM, dan
> awalnya 0 B swap** (swap 2 GiB ditambahkan kemudian). Angka pada versi sebelumnya dokumen
> ini (Contabo 4 vCPU / 8 GB RAM, `pm.max_children = 80`) **tidak berlaku untuk server ini**
> dan berbahaya bila diterapkan apa adanya — lihat bagian **Peringatan: OOM Killer**.

Target acuan: **87 PC, 1 sesi ujian bersamaan**, ~30 req/s dan ~150 query/s.
Kunci utamanya: **`pm.max_children` ditentukan oleh RAM yang tersedia, BUKAN oleh jumlah PC.**
Jumlah PC menentukan berapa request yang datang; RAM menentukan berapa request yang boleh
dilayani serentak tanpa membuat server kehabisan memori.

### 1. Fakta Server Produksi (Hasil Verifikasi)

| Item | Nilai aktual |
|---|---|
| RAM total | **1.9 GiB** |
| Swap | **2 GiB** `/swapfile` (`vm.swappiness=10`) — sebelumnya **0 B** |
| CPU | **2 core** |
| PHP | 8.3.36, FPM pool `www` (`/etc/php/8.3/fpm/pool.d/www.conf`) |
| MySQL `max_connections` | 151 (cukup) |
| MySQL `thread_cache_size` | 151 |
| OPcache | default: `memory_consumption=128`, `max_accelerated_files=10000`, `validate_timestamps=On` — **sengaja dibiarkan default** |
| Nginx | 1.24.0 (Ubuntu) |

### 2. Anggaran RAM — Dasar Penentuan `pm.max_children`

Setiap worker PHP-FPM adalah **proses PHP tersendiri** dengan memori sendiri (RSS). Karena itu
jumlah worker dibatasi oleh sisa RAM setelah OS, Nginx, MySQL, dan Supervisor mengambil bagiannya:

```
pm.max_children ≈ (RAM_total − RAM_OS − RAM_nginx − RAM_MySQL − RAM_supervisor) / RSS_per_worker
```

dengan `RSS_per_worker ≈ 35–45 MB` untuk Laravel 12 + OPcache (pakai **45 MB** agar konservatif).

Contoh perhitungan untuk server produksi (RAM 1.9 GiB ≈ 1946 MB):

| Komponen | Perkiraan RAM |
|---|---|
| OS + sistem dasar | ± 300 MB |
| Nginx | ± 40 MB |
| MySQL 8 | ± 350–400 MB |
| Supervisor + queue worker (2 proses × ±60 MB) | ± 120 MB |
| **Sisa untuk PHP-FPM** | **± 1080 MB** |
| 1080 MB ÷ 45 MB per worker | **≈ 24 worker** → dibulatkan aman ke **20** |

Angka **20** memberi margin untuk lonjakan (buffer query, kompilasi Blade, upload file) dan
mencegah `pm.max_children` menghabiskan RAM sehingga MySQL yang dibunuh OOM killer.
Ini sebabnya rekomendasi lama `pm.max_children = 80` (yang mengasumsikan server 8 GB) **salah**
untuk server ini.

- `pm.max_children` terlalu kecil → request mengantre / 504 saat 87 siswa submit bersamaan.
- `pm.max_children` terlalu besar → RAM habis, OOM killer mematikan MySQL atau worker FPM.

### 3. Tabel Rekomendasi per Ukuran RAM

| RAM server | `pm.max_children` | `pm.start_servers` | `pm.min_spare_servers` | `pm.max_spare_servers` | Swap wajib |
|---|---|---|---|---|---|
| 2 GB | **20** | 6 | 4 | 10 | **2 GB** |
| 4 GB | 40 | 10 | 6 | 20 | 2 GB |
| 8 GB | 80 | 16 | 10 | 30 | 2 GB |
| 16 GB | 120 | 24 | 16 | 40 | opsional |

Aturan konsistensi: `pm.min_spare_servers` ≤ `pm.start_servers` ≤ `pm.max_spare_servers`
≤ `pm.max_children`. Selalu cocokkan dengan hasil `free -h` di server, bukan hanya tabel ini.

> **Server produksi saat ini (2 GB) → `pm.max_children = 20`, `pm.start_servers = 6`,
> `pm.min_spare_servers = 4`, `pm.max_spare_servers = 10`.**
> Setelan ini **sudah diterapkan** di `/etc/php/8.3/fpm/pool.d/www.conf` (backup: `www.conf.bak`).

### 4. Peringatan: OOM Killer

**Jangan pernah** memakai `pm.max_children = 80` di server 2 GB:

```
80 worker × ±35 MB = ±2.8 GB  >  1.9 GB RAM
```

Karena swap awalnya **0 B**, kernel Linux langsung memicu **OOM killer** dan membunuh proses
dengan memori terbesar — biasanya **MySQL** atau sebagian worker PHP-FPM. Gejala khas:

- MySQL mati mendadak (proses `mysqld` hilang dari `ps`, `systemctl status mysql` gagal).
- Halaman menampilkan **`502 Bad Gateway`** (Nginx tidak bisa menghubungi PHP-FPM).
- **`Connection refused`** di `storage/logs/laravel.log`
  (mis. `SQLSTATE[HY000] [2002] Connection refused` atau `[1040] Too many connections`).
- `dmesg` / `journalctl -k` mencatat `Out of memory: Killed process ... (mysqld|php-fpm)`.

Cek cepat bila dicurigai OOM:

```bash
sudo dmesg -T | grep -i -E 'out of memory|killed process' | tail -n 20
sudo journalctl -k -g 'Out of memory' --no-pager | tail -n 20
```

### 5. Tambah Swap 2 GB

Swap **bukan pengganti RAM**, tetapi mencegah OOM killer mematikan MySQL saat ada lonjakan
singkat (mis. 87 siswa submit hampir bersamaan). Langkah siap pakai:

```bash
sudo fallocate -l 2G /swapfile
sudo chmod 600 /swapfile
sudo mkswap /swapfile
sudo swapon /swapfile
grep -q '/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab
sudo sysctl vm.swappiness=10
grep -q 'vm.swappiness' /etc/sysctl.conf || echo 'vm.swappiness=10' | sudo tee -a /etc/sysctl.conf
free -h
```

`vm.swappiness=10` membuat kernel hanya memakai swap saat benar-benar terpaksa, sehingga latensi
tetap rendah. Verifikasi: `free -h` harus menampilkan baris `Swap: 2.0Gi`.

### 6. Tuning PHP-FPM

File `www.conf` memakai format `key = value` — boleh ada spasi di sekitar `=` dan awalan `;`
pada baris nonaktif. Perintah `sed` berikut dibuat **toleran spasi** dan aman dijalankan ulang:

```bash
sudo cp /etc/php/8.3/fpm/pool.d/www.conf /etc/php/8.3/fpm/pool.d/www.conf.bak
sudo sed -i -E 's/^;?\s*pm\.max_children\s*=.*/pm.max_children = 20/' /etc/php/8.3/fpm/pool.d/www.conf
sudo sed -i -E 's/^;?\s*pm\.start_servers\s*=.*/pm.start_servers = 6/' /etc/php/8.3/fpm/pool.d/www.conf
sudo sed -i -E 's/^;?\s*pm\.min_spare_servers\s*=.*/pm.min_spare_servers = 4/' /etc/php/8.3/fpm/pool.d/www.conf
sudo sed -i -E 's/^;?\s*pm\.max_spare_servers\s*=.*/pm.max_spare_servers = 10/' /etc/php/8.3/fpm/pool.d/www.conf
grep -qE '^;?\s*pm\.max_requests' /etc/php/8.3/fpm/pool.d/www.conf \
  && sudo sed -i -E 's/^;?\s*pm\.max_requests\s*=.*/pm.max_requests = 500/' /etc/php/8.3/fpm/pool.d/www.conf \
  || echo 'pm.max_requests = 500' | sudo tee -a /etc/php/8.3/fpm/pool.d/www.conf
sudo php-fpm8.3 -t && sudo systemctl restart php8.3-fpm
```

Untuk server 4/8/16 GB, ganti angka `20/6/4/10` sesuai tabel pada bagian **3**. Perintah
`php-fpm8.3 -t` (syntax check) **wajib sukses** sebelum FPM di-restart.

### 7. OPcache

Nilai **default sudah memadai** untuk aplikasi ini dan **sengaja dipertahankan** apa adanya:

| Parameter | Nilai default | Keterangan |
|---|---|---|
| `opcache.memory_consumption` | 128 MB | cukup untuk jumlah file PHP aplikasi ini |
| `opcache.max_accelerated_files` | 10000 | di atas jumlah file PHP proyek |
| `opcache.validate_timestamps` | **On** | PHP memeriksa apakah file berubah |

`validate_timestamps=On` **sengaja dipertahankan** agar hasil deploy baru **langsung terpakai
tanpa harus me-restart PHP-FPM**. Biayanya hanya pengecekan timestamp file (sangat murah).

> **Peringatan eksplisit.** Jika suatu saat `opcache.validate_timestamps` diubah ke `Off` untuk
> performa maksimal, maka **wajib** menjalankan `sudo systemctl restart php8.3-fpm` **setiap kali
> deploy**. Tanpa restart, PHP akan terus mengeksekusi bytecode lama sehingga perubahan kode
> **tidak muncul sama sekali** sampai FPM di-restart. Pastikan langkah restart ini ada di
> `deploy.sh` sebelum mematikan `validate_timestamps`.

OPcache memakai shared memory 128 MB yang dihitung **di luar** RSS per worker — sudah tercakup
oleh margin pada anggaran RAM (bagian 2).

### 8. Queue Worker (Supervisor) vs PHP-FPM

`numprocs` pada Supervisor adalah jumlah **queue worker** (`queue:work`), **bukan** worker HTTP/FPM.
Keduanya adalah proses PHP terpisah yang **berbagi RAM yang sama**, sehingga keduanya harus
dihitung terpisah di dalam anggaran RAM:

- **Worker FPM** — melayani request HTTP browser siswa. Jumlahnya = `pm.max_children`.
- **Queue worker** — memproses job latar (import, notifikasi, sertifikat). Jumlahnya = `numprocs`.

Untuk **server 2 GB**: `numprocs=2` per program sudah cukup. **`numprocs=4` hanya untuk server
≥ 4 GB** — perlu diingat 4 proses queue ≈ 240 MB (vs 2 proses ≈ 120 MB) yang harus dikurangkan
dari sisa RAM untuk FPM.

File `/etc/supervisor/conf.d/lms-worker.conf`:

```ini
[program:lms-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/lms/artisan queue:work --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/www/lms/storage/logs/worker.log
stopwaitsecs=3600
```

Lalu:

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl status lms-worker:*
```

### 9. MySQL

`max_connections` harus ≥ jumlah worker FPM + queue worker + cron + koneksi admin.
Server ini: `max_connections = 151` dan `thread_cache_size = 151` → **cukup** untuk
20 worker FPM + 2 queue worker + cron. **Tidak perlu dinaikkan.**

Cek:

```bash
mysql -e "SHOW VARIABLES LIKE 'max_connections';"
```

Bila kelak `pm.max_children` dinaikkan (server RAM lebih besar), pastikan
`max_connections` > `max_children + numprocs + 20` (margin). Set di
`/etc/mysql/mysql.conf.d/mysqld.cnf`:

```ini
[mysqld]
max_connections = 200
```

> Menaikkan `max_connections` **menambah** pemakaian RAM MySQL. Naikkan hanya bila RAM server
> juga dinaikkan, agar tidak memicu OOM killer.

### 10. Checklist Pra-Ujian

```bash
# 1. Pastikan swap aktif (harus ada baris Swap: 2.0Gi)
free -h

# 2. Pastikan pm.max_children sesuai tabel ukuran RAM (2 GB -> 20)
grep -E "^(pm|pm\.)" /etc/php/8.3/fpm/pool.d/www.conf

# 3. Queue worker RUNNING (2 proses untuk server 2 GB)
sudo supervisorctl status lms-worker:*

# 4. Cache konfigurasi & rute terbaru
cd /var/www/lms && php artisan config:cache && php artisan route:cache && php artisan view:cache

# 5. Bersihkan cache lama (wajib setelah CACHE_STORE=file)
php artisan cache:clear

# 6. Restart queue worker agar memakai kode & config terbaru
php artisan queue:restart

# 7. Restart PHP-FPM agar www.conf baru dipakai
sudo systemctl restart php8.3-fpm

# 8. Pastikan .env produksi: CACHE_STORE=file, SESSION_LIFETIME=240, QUEUE_CONNECTION=database
grep -E '^(CACHE_STORE|SESSION_LIFETIME|QUEUE_CONNECTION)=' /var/www/lms/.env
```

Lalu lakukan **smoke test dari 2–3 PC** di lab: login, buka ujian, simpan jawaban, submit, dan
buka halaman review. Pastikan tidak ada 429/504 di `storage/logs/laravel.log`.
Saat ujian berjalan, pantau `free -h` / `htop`: RAM terpakai harus menyisakan **≥ 200 MB bebas**.
Bila tidak, turunkan `pm.max_children` (mis. 20 → 16) dan restart FPM.

> Catatan kapasitas pada kode: limiter login gagal = 120/menit per IP
> (87 PC di belakang 1 IP NAT), token ujian guest = 60/menit per IP,
> endpoint anti-cheat = 60/menit per user dengan bucket `exam-anticheat` terpisah
> dari komentar materi, dan `TrackUserActivity` tidak lagi menulis log aktivitas
> untuk route ujian (hemat job queue + 2x tulis DB per request).

### 11. Perintah Verifikasi Setelah Tuning

```bash
grep -E "^(pm|pm\.)" /etc/php/8.3/fpm/pool.d/www.conf
free -h
ps -eo rss,comm --no-headers | grep "php-fpm" | awk '{s+=$1} END {printf "Total RSS php-fpm: %.1f MB\n", s/1024}'
curl -s -o /dev/null -w "HTTP %{http_code}\n" https://<domain>/
```

Hasil yang diharapkan:

- `pm.max_children = 20` (untuk server 2 GB), beserta `pm.start_servers = 6`,
  `pm.min_spare_servers = 4`, `pm.max_spare_servers = 10`, `pm.max_requests = 500`.
- `free -h` menampilkan `Swap: 2.0Gi` dan `available` ≥ 200 MB.
- **Total RSS php-fpm** jauh di bawah RAM total (idealnya < 1 GB untuk 20 worker).
- `HTTP 200` dari domain produksi.

### 12. Checklist Pasca-Ujian

Kembalikan setelan ke kondisi normal agar memori lega di luar jam ujian:

```bash
# 1. Turunkan queue worker ke default 2 proses (server 2 GB tetap 2)
sudo sed -i -E 's/^;?\s*numprocs\s*=.*/numprocs=2/' /etc/supervisor/conf.d/lms-worker.conf
sudo supervisorctl reread && sudo supervisorctl update
sudo supervisorctl status lms-worker:*

# 2. Pastikan pm.max_children kembali ke nilai normal (2 GB -> 20)
sudo sed -i -E 's/^;?\s*pm\.max_children\s*=.*/pm.max_children = 20/' /etc/php/8.3/fpm/pool.d/www.conf
sudo php-fpm8.3 -t && sudo systemctl restart php8.3-fpm

# 3. Bersihkan cache & restart queue worker
cd /var/www/lms && php artisan cache:clear && php artisan queue:restart

# 4. Verifikasi akhir
grep -E "^(pm|pm\.)" /etc/php/8.3/fpm/pool.d/www.conf
free -h
curl -s -o /dev/null -w "HTTP %{http_code}\n" https://<domain>/
```

Jangan biarkan `pm.max_children` atau `numprocs` dalam nilai ujian tanpa dikembalikan — server
2 GB akan terus berisiko OOM saat beban normal.

## Troubleshooting

### Halaman Blank / Error 500
```bash
php artisan optimize:clear
chmod -R 775 storage bootstrap/cache
```

### Fitur Otomatis Tidak Jalan (Sertifikat / Reminder / Notifikasi / Auto-unblock)
```bash
# Cek Supervisor (queue worker) & cron
sudo supervisorctl status
crontab -l | grep schedule:run
php artisan schedule:list
```
Bila worker tidak RUNNING atau cron tidak terpasang → ikuti bagian **Queue Worker (Supervisor)** dan **Scheduler (Cron)** di atas.

### Queue Tidak Jalan
```bash
sudo supervisorctl status
sudo supervisorctl restart lms-worker:*
```

### Asset Tidak Muncul
```bash
npm run build
php artisan storage:link
```
