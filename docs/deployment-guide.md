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

Target acuan: **87 PC, 1 sesi ujian bersamaan**, di server Contabo 4 vCPU / 8 GB RAM
(Nginx + PHP-FPM, MySQL 8, Supervisor queue worker). Perkiraan beban puncak
~30 req/s dan ~150 query/s — aman **asalkan** setelan berikut diterapkan sebelum ujian.

### 1. PHP-FPM

Edit `/etc/php/8.2/fpm/pool.d/www.conf`:

```ini
pm = dynamic
pm.max_children = 80
pm.start_servers = 10
pm.min_spare_servers = 5
pm.max_spare_servers = 15
pm.max_requests = 500
```

Rumus `pm.max_children`:

```
(RAM tersedia untuk PHP − memori proses lain) / rata-rata RSS per worker
= (8 GB − ±2 GB untuk OS + MySQL + Redis + queue worker) / ±70 MB
≈ 80 worker
```

- `pm.max_children` terlalu kecil → request mengantre/504 saat 87 siswa submit bersamaan.
- Terlalu besar → OOM killer mematikan worker. Setelah ubah, cek `free -m` saat ujian berjalan.

### 2. Queue Worker (Supervisor)

File `/etc/supervisor/conf.d/lms-worker.conf` — naikkan proses saat ujian:

```ini
[program:lms-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/lms/artisan queue:work --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=4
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

### 3. MySQL

`max_connections` harus >= 150 (80 PHP-FPM worker + queue worker + cron + koneksi admin).
Cek dengan `SHOW VARIABLES LIKE 'max_connections';`. Bila kurang, set di
`/etc/mysql/mysql.conf.d/mysqld.cnf`:

```ini
[mysqld]
max_connections = 200
```

### 4. Checklist Pra-Ujian

```bash
# 1. Queue worker (harus 4 proses RUNNING saat ujian)
sudo supervisorctl status lms-worker:*

# 2. Cache konfigurasi & rute terbaru
cd /var/www/lms && php artisan config:cache && php artisan route:cache && php artisan view:cache

# 3. Bersihkan cache lama (wajib setelah CACHE_STORE=file)
php artisan cache:clear

# 4. Restart queue worker agar memakai kode & config terbaru
php artisan queue:restart

# 5. Restart PHP-FPM agar www.conf baru dipakai
sudo systemctl restart php8.2-fpm

# 6. Verifikasi OPcache aktif dan tidak memeriksa perubahan file (lebih cepat)
php -i | grep -E 'opcache.enable|opcache.validate_timestamps'
# harus: opcache.enable => On, opcache.validate_timestamps => Off
# (set opcache.validate_timestamps=0 di /etc/php/8.2/fpm/conf.d/10-opcache.ini lalu restart php8.2-fpm)

# 7. Pastikan .env produksi: CACHE_STORE=file, SESSION_LIFETIME=240, QUEUE_CONNECTION=database
grep -E '^(CACHE_STORE|SESSION_LIFETIME|QUEUE_CONNECTION)=' /var/www/lms/.env
```

Lalu lakukan **smoke test dari 2–3 PC** di lab: login, buka ujian, simpan jawaban,
submit, dan buka halaman review. Pastikan tidak ada 429/504 di `storage/logs/laravel.log`.

> Catatan kapasitas pada kode: limiter login gagal = 120/menit per IP
> (87 PC di belakang 1 IP NAT), token ujian guest = 60/menit per IP,
> endpoint anti-cheat = 60/menit per user dengan bucket `exam-anticheat` terpisah
> dari komentar materi, dan `TrackUserActivity` tidak lagi menulis log aktivitas
> untuk route ujian (hemat job queue + 2x tulis DB per request).

### 5. Pasca-Ujian

Kembalikan setelan ke kondisi normal agar memori lega di luar jam ujian:

```bash
# 1. Turunkan worker ke default 2 proses
sudo sed -i 's/^numprocs=4/numprocs=2/' /etc/supervisor/conf.d/lms-worker.conf
sudo supervisorctl reread && sudo supervisorctl update

# 2. Turunkan pm.max_children ke nilai normal (mis. 20-30), lalu
sudo systemctl restart php8.2-fpm
```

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
