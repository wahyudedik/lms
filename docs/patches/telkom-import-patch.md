# Paket Patch: Queue-Based User Import (telkom.test)

Port pola import user via **queue background** dari repo induk `e:/PROJEKU/lms`
ke project `e:\PROJEKU\telkom` (telkom.test). Semua edit di luar workspace
berhasil diterapkan langsung — folder ini disediakan sebagai fallback/referensi
bila perlu diterapkan manual (mis. ke environment lain).

> **Status**: sudah diterapkan di `e:\PROJEKU\telkom` lokal.
> **VPS/production TIDAK disentuh** (sesuai permintaan — VPS aman).

## Masalah yang diselesaikan

Import Excel 185+ baris di `SuperadminController::processUserImport` diproses
**sinkron di dalam HTTP request** (bcrypt + Spatie role per baris) → timeout 30 detik.

## Solusi

- File disimpan ke storage non-public (`local` disk, folder `imports/`)
- Record `user_imports` dibuat (status `pending`)
- `ImportUsersJob` di-dispatch ke **queue database** (`QUEUE_CONNECTION=database`)
- Worker memproses di background: upsert idempoten per baris, lalu update statistik
- Halaman user menampilkan kartu status import (auto-reload tiap 5 detik selama pending/processing)

## Route TIDAK berubah

- Nama: `admin.superadmin.users.processImport`
- URI: `POST /admin/superadmin/users/import`
- Middleware: `auth, verified, role:superadmin` + `throttle:10,1`

## File yang dibuat (baru)

| File | Fungsi |
|------|--------|
| `database/migrations/2026_10_05_073800_create_user_imports_table.php` | Tabel `user_imports` (ada guard `Schema::hasTable`) |
| `app/Models/UserImport.php` | Model record status import (pending/processing/completed/failed) |
| `app/Imports/UsersImport.php` | Import **baru** dengan upsert idempotent by email |
| `app/Jobs/ImportUsersJob.php` | Job queue `ShouldQueue`, `$tries=1`, `$timeout=240` |
| `tests/Feature/UserImportQueueTest.php` | 6 test kontrak alur queue import |

## File yang dimodifikasi

| File | Perubahan |
|------|-----------|
| `app/Http/Controllers/SuperadminController.php` | `processUserImport()` → simpan file + create record + dispatch job. `users()` → kirim `$latestImport` ke view. Hapus `use App\Imports\UserImport` (kelas lama) |
| `resources/views/superadmin/users/index.blade.php` | Kartu status import terakhir + Alpine auto-reload |

## Yang TIDAK diubah (penting)

- `app/Imports/UserImport.php` (kelas lama) — masih dipakai `BulkImportController` & `ProcessExcelImportJob`
- Model `User` — `$fillable` sudah mencakup `email_verified_at` & `is_verified_by_admin`
- `.env` — `QUEUE_CONNECTION=database` sudah terpasang
- Migration `0001_01_01_000002_create_jobs_table.php` — tabel jobs sudah ada

## Logic upsert (`UsersImport`)

- Lookup by **email** (lowercase + trim)
- **Ada** → update: nama, password (bila kolom diisi), `email_verified_at`,
  `is_verified_by_admin`, role via `syncRoles` (Spatie)
- **Belum ada** → create + `assignRole` (default `siswa` bila role kosong)
- Password default: `config('app.default_user_password', 'password123')`
- `email_verified_at`: serial Excel / DateTime / string format Indonesia → Carbon
- `is_verified_by_admin`: yes/y/1/true → true; no/n/0/false → false; kosong → default false (kolom NOT NULL)
- Baris invalid → dilewati dengan pesan per baris (bukan gagal seluruh file)
- Chunk reading 100 baris; file sementara dihapus setelah selesai/gagal

## Cara menerapkan manual

```bash
cd e:\PROJEKU\telkom
php artisan migrate --force
php artisan route:list --name=processImport   # harus tampil admin.superadmin.users.processImport
php artisan test --filter=UserImportQueueTest # harus 6 passed
php vendor/bin/pint app/Imports/UsersImport.php app/Jobs/ImportUsersJob.php app/Models/UserImport.php app/Http/Controllers/SuperadminController.php tests/Feature/UserImportQueueTest.php
```

## Menjalankan worker queue (WAJIB agar import diproses)

```bash
cd e:\PROJEKU\telkom
php artisan queue:work database --tries=1 --timeout=300
```

Tanpa worker, record akan tetap `pending` (kartu status di halaman user
menampilkan "Menunggu diproses" dan muat ulang otomatis).

## Hasil verifikasi (jujur)

- `php -l` semua file baru/diubah: **bersih**
- `php artisan migrate --force`: **OK** (tabel `user_imports` tercipta)
- `php artisan route:list --name=processImport`: **route tetap ada**
- `php artisan test --filter=UserImportQueueTest`: **6 passed (45 assertions)**
- `php vendor/bin/pint`: **OK** (1 style fix di controller)
- Full suite `php artisan test`: **142 passed, 92 failed, 1 skipped**
  — 92 failure tersebut **pre-existing** (tabel `siswas` tidak ada di test DB,
  kolom `user_type` sudah dihapus schema tapi masih di-assert beberapa test lama,
  dll). Test queue import lulus penuh di dalam full run tersebut.

## Bug yang ditemukan saat testing

Kolom `users.is_verified_by_admin` **NOT NULL** di schema telkom — baris Excel
tanpa kolom ini menyebabkan `Integrity constraint violation`. Diperbaiki dengan
default `false` saat create baru di `UsersImport::model()`.
