# Spesifikasi Teknis — Anti-Cheat "Opsi C" (Hybrid Pause + Block) & UI Info Aturan Ujian

> **Status**: Spesifikasi siap eksekusi (belum ada kode aplikasi yang diubah).
> **Basis commit**: `214c66e`
> **Stack**: Laravel 12, PHP 8.3, MySQL, Blade + Alpine.js + Tailwind, Pest/PHPUnit.
> **Baseline test**: 554 passed, 17.292 assertions.
> **Production**: `/var/www/koneksi` — `koneksi.smktelekomunikasidu.sch.id`
> **Dokumen ini menggantikan** perilaku anti-cheat saat ini (auto-submit tanpa pause) dengan **Opsi C**.

---

## 1. Ringkasan Keputusan & Tujuan

### 1.1 Keputusan final user

| # | Keputusan | Implikasi teknis |
|---|-----------|------------------|
| 1 | **Auto-block AKTIF** untuk pelanggaran berat | Tipe berat **selalu** memanggil pause + `User::blockLogin()` tanpa bergantung pada setting global |
| 2 | Attempt terblokir **di-PAUSE** dan **bisa dilanjutkan** setelah admin unblock | Butuh kolom `paused_at`, `paused_seconds`, `resume_count`, `blocked_incident_id`; `getTimeRemaining()` harus mengurangi waktu pause |
| 3 | Pelanggaran ringan (key-block, fullscreen exit, copy-paste) hanya **warning + counter** | Tidak memanggil `submit()` dan tidak memanggil `blockLogin()`; hanya menaikkan counter + incident `reviewing` |
| 4 | Ambang **guest = siswa** (satu sumber logika) | Satu method `ExamAttempt::effectiveThreshold()` dan satu dispatcher `ExamAttempt::recordViolation()` dipakai kedua controller |
| 5 | **Panel info aturan** di form create/edit (guru & admin) + halaman show | Komponen Blade reusable + payload `$antiCheatPolicy` dari controller |

### 1.1.1 Transisi status attempt — definisi final (tidak boleh menyimpang)

```
in_progress ──pelanggaran berat (user terdaftar)──▶ paused ──resume (admin)──▶ in_progress
in_progress ──pelanggaran berat (guest, autosubmit=1)─▶ submitted
in_progress ──pelanggaran berat (guest, autosubmit=0)─▶ paused ──resume (pengawas)──▶ in_progress
in_progress ──waktu habis / submit manual─────────────▶ submitted
```

Konsekuensi yang mengikat implementasi:

1. **`paused` adalah status hidup (bukan final)**: attempt paused tetap menyimpan jawaban, tetap muncul di daftar attempt aktif, dan `getTimeRemaining()` tetap mengembalikan sisa waktu beku (tidak `null`, tidak `0`).
2. **Guest tidak boleh tertahan permanen**: karena guest tidak punya akun untuk di-unblock, guest **wajib** berakhir di `submitted` pada alur default. Status `paused` untuk guest hanya sah bila `anti_cheat_guest_pause_autosubmit = 0` (mode pengawas manual).
3. **Semua pelanggaran berat pada siswa berakhir `paused`**, bukan `submitted`. Submit untuk attempt paused hanya boleh terjadi via `submitAsAuto()` (guest/waktu habis) atau aksi admin eksplisit.

### 1.2 Tujuan

1. Menghentikan kehilangan jawaban siswa akibat `EnsureUserNotBlocked` yang memaksa logout saat pelanggaran (lihat [`EnsureUserNotBlocked.php:35`](app/Http/Middleware/EnsureUserNotBlocked.php:35)).
2. Menjadikan pelanggaran berat **reversible** (bisa dilanjutkan) sehingga guru punya ruang review, bukan auto-submit permanen.
3. Menyeragamkan ambang siswa vs guest yang saat ini berbeda: siswa memakai floor `max(5, ...)` ([`ExamAttempt.php:521`](app/Models/ExamAttempt.php:521), [`ExamAttempt.php:632`](app/Models/ExamAttempt.php:632)) sedangkan guest memakai nilai mentah `exam->max_tab_switches` tanpa floor ([`GuestExamController.php:401`](app/Http/Controllers/GuestExamController.php:401)).
4. Memberi guru transparansi aturan efektif (gabungan setting global + per-ujian) sebelum ujian dipublikasikan.

### 1.3 Tabel perubahan perilaku sebelum → sesudah

| Kejadian | Perilaku SEKARANG | Perilaku OPSI C |
|---|---|---|
| Tab switch mencapai ambang | `submit()` + incident `reviewing` + akun tidak diblokir ([`ExamAttempt.php:536`](app/Models/ExamAttempt.php:536)) | Attempt `status=paused`, timer berhenti, `CheatingIncident` status `blocked`, `User::blockLogin()` |
| Window blur mencapai ambang | `submit()` + incident ([`ExamAttempt.php:646`](app/Models/ExamAttempt.php:646)) | Sama: pause + block |
| Multiple screen mencapai ambang | `submit()` + incident ([`ExamAttempt.php:691`](app/Models/ExamAttempt.php:691)) | Sama: pause + block |
| Inaktivitas mencapai ambang | `submit()` + incident ([`ExamAttempt.php:736`](app/Models/ExamAttempt.php:736)) | Sama: pause + block |
| Fullscreen exit | `increment` + log saja ([`ExamAttempt.php:586`](app/Models/ExamAttempt.php:586)) | Tetap warning, **ditambah threshold** (default 3) + incident `reviewing` per kelipatan, tanpa pause |
| Key block / copy-paste | `increment` + log saja ([`ExamAttempt.php:751`](app/Models/ExamAttempt.php:751)) | Tetap warning, **ditambah threshold** (default 5) + incident `reviewing`, tanpa pause |
| User diblokir membuka halaman ujian | Middleware logout + invalidate session → jawaban hilang ([`EnsureUserNotBlocked.php:35`](app/Http/Middleware/EnsureUserNotBlocked.php:35)) | Diarahkan ke halaman `blocked` (attempt tetap hidup, timer beku) |
| Admin resolve incident | `resetLoginBlock()` saja ([`CheatingIncidentController.php:109`](app/Http/Controllers/Admin/CheatingIncidentController.php:109)) | `resetLoginBlock()` + `attempt->resumeFromPause()` |
| Guest pelanggaran | Endpoint siswa dipanggil dari view guest (BUG), ambang beda | Endpoint guest dipakai, ambang identik, pause + auto-submit (tanpa blokir akun) |
| Guru melihat aturan | Show hanya fullscreen + tab switch ([`guru/exams/show.blade.php:172`](resources/views/guru/exams/show.blade.php:172)) | Daftar lengkap semua aturan + threshold efektif |

---

## 2. Matriks Aturan Anti-Cheat Final

### 2.1 Satu sumber kebenaran threshold — `effectiveThreshold(string $type): int`

Rumus final (dipakai siswa **dan** guest). Floor dibuat *konfigurabel*, bukan hardcode:

| Key internal | Sumber nilai per-ujian | Fallback global (`settings`) | Floor minimum | Rumus final |
|---|---|---|---|---|
| `tab_switch` | `exams.max_tab_switches` | `anti_cheat_tab_switch_threshold` (3) | 3 | `max(3, exam.max_tab_switches ?? setting(3))` |
| `window_blur` | `exams.max_window_blurs` | `anti_cheat_window_blur_threshold` (3) | 3 | `max(3, exam.max_window_blurs ?? setting(3))` |
| `multiple_screen` | `exams.max_multiple_screens` (**kolom baru**) | `max_multiple_screens` (2) | 2 | `max(2, exam.max_multiple_screens ?? setting(2))` |
| `inactivity` | `exams.max_inactivity_minutes` (dipakai untuk durasi deteksi di klien) | `max_inactivity_triggers` (3) | 2 | `max(2, setting('max_inactivity_triggers', 3))` |
| `fullscreen_exit` | `exams.require_fullscreen` (gerbang aktif/tidak) | `anti_cheat_fullscreen_threshold` (3) | 2 | `max(2, setting('anti_cheat_fullscreen_threshold', 3))` |
| `key_block` | `exams.block_keys_and_copy` (gerbang aktif/tidak) | `anti_cheat_key_block_threshold` (5) | 3 | `max(3, setting('anti_cheat_key_block_threshold', 5))` |

> Catatan `inactivity`: `max_inactivity_minutes` tetap dipakai klien untuk menentukan *kapan* mengirim trigger; `max_inactivity_triggers` menentukan *berapa kali* trigger sebelum pause. Keduanya tidak saling menggantikan.

### 2.2 Rekomendasi soal floor `max(5, ...)` — **diubah, bukan dihapus**

**Rekomendasi: ganti floor hardcode `5` menjadi floor `3` (tab switch & window blur).**

Alasan:
1. Floor `5` saat ini **membuat setting guru tidak berefek** ketika guru memilih 3 — padahal default kolom `max_tab_switches` adalah 3 ([`create_exams_table.php:37`](database/migrations/2025_10_21_120739_create_exams_table.php:37)) dan UI form mengizinkan nilai 3. Ini bug kepercayaan (guru mengira 3, sistem memakai 5).
2. Floor `5` adalah kompensasi karena aksi lamanya **destruktif** (auto-submit permanen). Pada Opsi C aksi berat menjadi **reversible** (pause), sehingga risiko false-positive jauh lebih murah — floor 3 aman.
3. Guest tidak memakai floor ([`GuestExamController.php:401`](app/Http/Controllers/GuestExamController.php:401)) → menghasilkan ambang berbeda untuk ujian yang sama. Menyeragamkan ke 3 menghilangkan inkonsistensi tanpa harus menaikkan guest ke 5 (yang akan membuat deteksi guest lebih longgar daripada siswa — tidak diinginkan).
4. Floor tetap dipertahankan (bukan dihapus) agar guru tidak bisa menyetel `1` yang menyebabkan pause pada satu alt-tab tidak sengaja.

### 2.3 Matriks aksi

| Jenis pelanggaran | Kolom gerbang (exam) | Counter (`exam_attempts`) | Threshold efektif | Aksi | Incident `type` | Pesan ke siswa |
|---|---|---|---|---|---|---|
| Pindah tab | `detect_tab_switch` | `tab_switches` | `max(3, max_tab_switches)` | **PAUSE + BLOCK** | `tab_switch_threshold` | `Pindah tab terdeteksi (2/3). 1× lagi ujian dijeda dan akun diblokir sementara.` |
| Window blur / buka aplikasi lain | `detect_window_blur` | `window_blurs` | `max(3, max_window_blurs)` | **PAUSE + BLOCK** | `window_blur_threshold` | `Jendela ujian kehilangan fokus (1/3). 2× lagi ujian dijeda.` |
| Monitor ganda | `detect_multiple_screens` | `multiple_screen_detections` | `max(2, max_multiple_screens)` | **PAUSE + BLOCK** | `multiple_screens_detection` | `Terdeteksi layar tambahan (1/2). Ujian akan dijeda.` |
| Inaktivitas | `detect_inactivity` | `inactivity_triggers` | `max(2, max_inactivity_triggers)` | **PAUSE + BLOCK** | `inactivity_threshold` | `Tidak ada aktivitas (1/3). 2× lagi ujian dijeda.` |
| Keluar fullscreen | `require_fullscreen` | `fullscreen_exits` | `max(2, setting 3)` | WARNING saja (tiap kelipatan threshold → incident `reviewing`) | `fullscreen_exit_warning` | `Mode fullscreen dimatikan (1/3). Kembali ke fullscreen.` |
| Shortcut terlarang / klik kanan / copy-paste | `block_keys_and_copy` | `key_blocks` | `max(3, setting 5)` | WARNING saja (tiap kelipatan → incident `reviewing`) | `key_block_warning` | `Aksi diblokir (1/5). Shortcut & copy-paste tidak diizinkan.` |

Aturan dedup tetap berlaku: `FOCUS_VIOLATION_DEDUP_SECONDS = 2` ([`ExamAttempt.php:480`](app/Models/ExamAttempt.php:480)) — tab switch dan blur dalam 2 detik dihitung satu aksi.

**Catatan guest (mengikat)**: untuk guest tidak ada `blockLogin()`. Baris "PAUSE + BLOCK" dibaca sebagai:
- `anti_cheat_guest_pause_autosubmit = 1` (default) → attempt `paused` lalu **langsung** `submitted`; incident dibuat dengan `status=reviewing`, `user_id=null`.
- `anti_cheat_guest_pause_autosubmit = 0` → attempt tetap `paused`, menunggu pengawas memanggil resume.
Guest **tidak pernah** menghasilkan incident `status=blocked` karena tidak ada akun untuk diblokir (§1.1.1 aturan 2).

**Keputusan penutup soal `anti_cheat_auto_block` (menghilangkan kontradiksi §4)**: keputusan user #3 bersifat mutlak — pelanggaran **ringan tidak pernah** memblokir akun dan tidak pernah menghentikan ujian. Karena itu:

| Tipe | Efek setting `anti_cheat_auto_block` |
|---|---|
| Berat (`tab_switch_threshold`, `window_blur_threshold`, `multiple_screens_detection`, `inactivity_threshold`) | **Diabaikan** — selalu pause + block |
| Ringan (`fullscreen_exit_warning`, `key_block_warning`) | **Diabaikan** — selalu warning + incident `reviewing`, tidak pernah `blocked`, tidak pernah pause |

Setting tersebut **tetap ada** di seeder & dibaca (untuk kompatibilitas konfigurasi lama dan ditampilkan sebagai badge informatif di panel admin), tetapi **bukan** penentu perilaku pada jalur `recordViolation()`. Ini interpretasi tunggal yang dipakai seluruh dokumen dan seluruh pseudocode di §4.

### 2.4 Peta incident type → counter yang di-reset saat resume

| `cheating_incidents.type` pemicu | Kolom counter yang di-reset ke 0 |
|---|---|
| `tab_switch_threshold` | `tab_switches` |
| `window_blur_threshold` | `window_blurs` |
| `multiple_screens_detection` | `multiple_screen_detections` |
| `inactivity_threshold` | `inactivity_triggers` |

Tanpa reset, satu pelanggaran baru setelah resume langsung memicu pause lagi (counter sudah di ambang). Nilai sebelum reset disimpan di `cheating_incidents.details.pre_resume_counters` untuk audit.

### 2.5 Catatan guest & keputusan penutup `anti_cheat_auto_block`

**Guest**: tidak ada `blockLogin()`. Baris "PAUSE + BLOCK" di §2.3 dibaca sebagai:
- `anti_cheat_guest_pause_autosubmit = 1` (default) → attempt `paused` lalu **langsung** `submitted`; incident dibuat `status=reviewing`, `user_id=null`.
- `anti_cheat_guest_pause_autosubmit = 0` → attempt tetap `paused` menunggu pengawas.

Guest **tidak pernah** menghasilkan incident `status=blocked` (tidak ada akun untuk diblokir).

**Keputusan penutup (mengikat, menghilangkan kontradiksi §4)**: keputusan user #3 bersifat mutlak — pelanggaran ringan tidak pernah memblokir dan tidak pernah menghentikan ujian.

| Tipe | Efek setting `anti_cheat_auto_block` |
|---|---|
| Berat (`tab_switch_threshold`, `window_blur_threshold`, `multiple_screens_detection`, `inactivity_threshold`) | **Diabaikan** — selalu pause + block |
| Ringan (`fullscreen_exit_warning`, `key_block_warning`) | **Diabaikan** — selalu warning + incident `reviewing` |

Setting tetap diseed & ditampilkan sebagai badge informatif, tetapi **bukan** penentu perilaku di jalur `recordViolation()`. Ini satu-satunya interpretasi yang dipakai seluruh dokumen dan pseudocode §4.

---

## 3. Skema Database (Migrasi Baru)

### 3.1 Daftar file migrasi

Timestamp harus **setelah** `2026_12_02_000002` ([`2026_12_02_000002_fix_question_options_double_encode_and_answers.php`](database/migrations/2026_12_02_000002_fix_question_options_double_encode_and_answers.php:1)):

1. `database/migrations/2026_12_03_000001_add_pause_resume_fields_to_exam_attempts_table.php`
2. `database/migrations/2026_12_03_000002_add_max_multiple_screens_and_policy_to_exams_table.php`
3. `database/migrations/2026_12_03_000003_add_pause_audit_to_cheating_incidents_table.php`
4. `database/seeders/AntiCheatSettingSeeder.php` (seeder, bukan migrasi)

### 3.2 Migrasi 1 — `exam_attempts`

| Kolom | Tipe | Null | Default | Posisi | Keterangan |
|---|---|---|---|---|---|
| `paused_at` | `timestamp` | ya | `null` | setelah `submitted_at` | Waktu mulai pause; `null` = tidak sedang pause |
| `paused_seconds` | `unsignedInteger` | tidak | `0` | setelah `paused_at` | Akumulasi total detik pause yang sudah selesai |
| `resume_count` | `unsignedTinyInteger` | tidak | `0` | setelah `paused_seconds` | Berapa kali dilanjutkan |
| `blocked_incident_id` | `foreignId nullable` → `cheating_incidents.id` `nullOnDelete` | ya | `null` | setelah `resume_count` | Incident pemicu pause aktif |
| `auto_submitted_reason` | `string(64)` | ya | `null` | setelah `blocked_incident_id` | Nilai: `time_up`, `violation:tab_switch`, `violation:key_block`, `guest_violation`, `admin_force` |
| `status` (enum) | tambah nilai `paused` | tidak | `in_progress` | — | Ubah enum dari `in_progress,submitted,graded` ([`create_exam_attempts_table.php:30`](database/migrations/2025_10_21_120742_create_exam_attempts_table.php:30)) |

**Perubahan enum `status` — wajib driver-aware** karena test suite memakai driver selain MySQL:

```php
// up(): tambah 'paused' tanpa menghapus nilai lama & default
if (DB::getDriverName() === 'mysql') {
    $row = DB::selectOne("SHOW COLUMNS FROM exam_attempts WHERE Field = 'status'");
    $type = $row->Type ?? '';                 // enum('in_progress','submitted','graded')
    if ($type !== '' && ! str_contains($type, "'paused'")) {
        $newType = str_replace("enum('", "enum('paused','", $type); // prepend
        DB::statement("ALTER TABLE exam_attempts MODIFY status {$newType} NOT NULL DEFAULT 'in_progress'");
    }
} else {
    // sqlite/pgsql (dipakai test): jadikan string agar nilai 'paused' sah
    Schema::table('exam_attempts', function (Blueprint $table) {
        $table->string('status', 20)->default('in_progress')->change();
    });
}
```

```php
// down(): netralkan dulu baris paused, baru cabut nilainya
ExamAttempt::where('status', 'paused')->update(['status' => 'in_progress']); // guard data
if (DB::getDriverName() === 'mysql') {
    $row = DB::selectOne("SHOW COLUMNS FROM exam_attempts WHERE Field = 'status'");
    $type = str_replace("'paused',", '', $row->Type ?? '');
    if ($type !== '') {
        DB::statement("ALTER TABLE exam_attempts MODIFY status {$type} NOT NULL DEFAULT 'in_progress'");
    }
}
```

**Catatan FK**: `cheating_incidents` sudah ada sejak [`2025_11_14_160000_create_cheating_incidents_table.php:14`](database/migrations/2025_11_14_160000_create_cheating_incidents_table.php:14), sehingga FK aman. Bungkus pembuatan FK dengan `Schema::hasColumn('exam_attempts', 'blocked_incident_id')` agar idempoten, dan di `down()` drop FK dulu (`dropForeign(['blocked_incident_id'])`) baru `dropColumn`.

### 3.3 Migrasi 2 — `exams`

| Kolom | Tipe | Null | Default | Posisi | Keterangan |
|---|---|---|---|---|---|
| `max_multiple_screens` | `unsignedTinyInteger` | tidak | `2` | setelah `detect_multiple_screens` | Menutup bug: dibaca di [`ExamAttempt.php:684`](app/Models/ExamAttempt.php:684) tetapi kolom tidak ada → selalu fallback ke setting yang juga tidak ada |
| `anti_cheat_policy` | `json` | ya | `null` | setelah `block_keys_and_copy` | **Opsional, disarankan diisi**: override granular (`{"tab_switch":{"enabled":true,"threshold":4}}`). Bila `null` → seluruh nilai diambil dari kolom individual (perilaku default, backward-compatible) |

`anti_cheat_policy` **tidak wajib dipakai** pada iterasi pertama. Rekomendasi: buat kolomnya sekarang (murah) tetapi **jangan** dipakai sebagai sumber utama sampai `AntiCheatPolicy` stabil; dokumentasikan sebagai *future override*.

### 3.4 Migrasi 3 — `cheating_incidents`

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `paused_at` | `timestamp` | ya | `null` | Kapan pause dimulai (mirror attempt, snapshot audit) |
| `resumed_at` | `timestamp` | ya | `null` | Kapan resume dilakukan |
| `resumed_by` | `foreignId nullable` → `users.id` `nullOnDelete` | ya | `null` | Admin/guru yang melakukan resume |

Semua kolom wajib masuk `$fillable` dan `$casts` (`paused_at`/`resumed_at` → `datetime`) di [`CheatingIncident.php:69`](app/Models/CheatingIncident.php:69).

### 3.5 Seeder setting global — `database/seeders/AntiCheatSettingSeeder.php`

Daftarkan di [`DatabaseSeeder.php:17`](database/seeders/DatabaseSeeder.php:17) (setelah `SettingSeeder::class`). Gunakan `Setting::updateOrCreate(['key' => ...])` seperti pola [`SettingSeeder.php:64`](database/seeders/SettingSeeder.php:64).

| key | value | type | group | Dipakai di |
|---|---|---|---|---|
| `anti_cheat_auto_block` | `1` | boolean | anti_cheat | [`ExamAttempt.php:831`](app/Models/ExamAttempt.php:831) — kini **hanya** relevan untuk tipe ringan |
| `max_inactivity_triggers` | `3` | integer | anti_cheat | [`ExamAttempt.php:729`](app/Models/ExamAttempt.php:729) |
| `max_multiple_screens` | `2` | integer | anti_cheat | [`ExamAttempt.php:684`](app/Models/ExamAttempt.php:684) |
| `anti_cheat_tab_switch_threshold` | `3` | integer | anti_cheat | fallback `effectiveThreshold('tab_switch')` |
| `anti_cheat_window_blur_threshold` | `3` | integer | anti_cheat | fallback `effectiveThreshold('window_blur')` |
| `anti_cheat_fullscreen_threshold` | `3` | integer | anti_cheat | fallback `effectiveThreshold('fullscreen_exit')` |
| `anti_cheat_key_block_threshold` | `5` | integer | anti_cheat | fallback `effectiveThreshold('key_block')` |
| `anti_cheat_self_resume` | `0` | boolean | anti_cheat | gerbang route `POST attempts/{attempt}/resume` |
| `anti_cheat_guest_pause_autosubmit` | `1` | boolean | anti_cheat | guest: pause lalu auto-submit |

> Semua key di atas adalah **daftar lengkap** key yang dibaca kode setelah Opsi C. Tidak ada key lain yang boleh dibaca lewat `Setting::get()` di jalur anti-cheat (hindari magic string baru).

---

## 4. Perubahan Model `ExamAttempt`

Semua perubahan pada [`app/Models/ExamAttempt.php`](app/Models/ExamAttempt.php:1).

### 4.1 Konstanta & properti baru

```php
/** Pelanggaran berat → SELALU pause + block (tidak bergantung setting). */
public const HEAVY_VIOLATIONS = [
    'tab_switch_threshold',
    'window_blur_threshold',
    'multiple_screens_detection',
    'inactivity_threshold',
];

/** Pelanggaran ringan → warning + counter, tidak pause, tidak submit. */
public const LIGHT_VIOLATIONS = ['fullscreen_exit_warning', 'key_block_warning'];

/** Peta incident type → kolom counter yang di-reset saat resume. */
public const COUNTER_BY_INCIDENT_TYPE = [
    'tab_switch_threshold' => 'tab_switches',
    'window_blur_threshold' => 'window_blurs',
    'multiple_screens_detection' => 'multiple_screen_detections',
    'inactivity_threshold' => 'inactivity_triggers',
];
```

Tambahan pada `$fillable` ([`ExamAttempt.php:80`](app/Models/ExamAttempt.php:80)): `paused_at`, `paused_seconds`, `resume_count`, `blocked_incident_id`, `auto_submitted_reason`.
Tambahan pada `$casts` ([`ExamAttempt.php:107`](app/Models/ExamAttempt.php:107)): `'paused_at' => 'datetime'`, `'paused_seconds' => 'integer'`, `'resume_count' => 'integer'`, `'blocked_incident_id' => 'integer'`.

### 4.2 `isPaused(): bool`

```php
public function isPaused(): bool
{
    return $this->status === 'paused' && $this->paused_at !== null;
}
```

### 4.3 `effectiveThreshold(string $type): int` — satu sumber kebenaran

```php
public function effectiveThreshold(string $type): int
{
    $exam = $this->exam; // relasi; null-safe

    return match ($type) {
        'tab_switch' => max(3, (int) ($exam?->max_tab_switches
            ?? Setting::get('anti_cheat_tab_switch_threshold', 3))),
        'window_blur' => max(3, (int) ($exam?->max_window_blurs
            ?? Setting::get('anti_cheat_window_blur_threshold', 3))),
        'multiple_screen' => max(2, (int) ($exam?->max_multiple_screens
            ?? Setting::get('max_multiple_screens', 2))),
        'inactivity' => max(2, (int) Setting::get('max_inactivity_triggers', 3)),
        'fullscreen_exit' => max(2, (int) Setting::get('anti_cheat_fullscreen_threshold', 3)),
        'key_block' => max(3, (int) Setting::get('anti_cheat_key_block_threshold', 5)),
        default => PHP_INT_MAX, // tipe tak dikenal → tidak pernah trigger
    };
}
```

### 4.4 `getTimeRemaining(): ?int` — versi baru (memperhitungkan pause)

```php
public function getTimeRemaining(): ?int
{
    if (! $this->started_at || ! $this->exam) {
        return null;
    }
    if (! in_array($this->status, ['in_progress', 'paused'], true)) {
        return null; // submitted/graded → tidak diketahui (BUKAN 0)
    }

    $durationInSeconds = (int) $this->exam->duration_minutes * 60;

    // Saat paused: bekukan waktu berjalan tepat di paused_at.
    $elapsedSeconds = $this->isPaused()
        ? $this->started_at->diffInSeconds($this->paused_at)
        : $this->started_at->diffInSeconds(now());

    // paused_seconds sudah final (pause yang selesai). Pause aktif belum
    // masuk paused_seconds, dan elapsed sudah dibekukan → tidak dobel.
    $elapsedSeconds -= max(0, (int) $this->paused_seconds);

    return max(0, $durationInSeconds - $elapsedSeconds);
}
```

### 4.5 `hasTimeExpired()` / `isTimeUp()`

```php
public function hasTimeExpired(): bool
{
    $remaining = $this->getTimeRemaining();
    return $remaining !== null && $remaining <= 0 && ! $this->isPaused();
}

public function isTimeUp(): bool
{
    return $this->getTimeRemaining() === 0 && ! $this->isPaused();
}
```

`isPaused()` di kedua method adalah **guard wajib**: attempt yang pause tepat pada detik terakhir tidak boleh di-auto-submit saat admin sedang meninjau.

### 4.6 `pauseForCheating(CheatingIncident $incident): bool`

```php
public function pauseForCheating(CheatingIncident $incident): bool
{
    // Guard atomik: hanya in_progress yang boleh dipause.
    $updated = static::where('id', $this->id)
        ->where('status', 'in_progress')
        ->update([
            'status'              => 'paused',
            'paused_at'           => now(),
            'blocked_incident_id' => $incident->id,
            'updated_at'          => now(),
        ]);

    if (! $updated) {
        return false; // sudah pause / sudah submit di worker lain
    }

    $this->refresh();

    // Blokir login hanya untuk user terdaftar (guest tidak punya akun).
    if (! $this->is_guest && $this->user) {
        $this->user->blockLogin($incident->reason ?? 'Kecurangan ujian terdeteksi');
    }

    $incident->notifyStakeholders();

    Log::warning('anti_cheat.paused', [
        'attempt_id' => $this->id,
        'incident_id' => $incident->id,
        'type' => $incident->type,
    ]);

    return true;
}
```

### 4.7 `resumeFromPause(?User $resumer = null, ?string $notes = null): bool`

```php
public function resumeFromPause(?User $resumer = null, ?string $notes = null): bool
{
    if (! $this->isPaused()) {
        return false;
    }

    return DB::transaction(function () use ($resumer, $notes) {
        $locked = static::whereKey($this->id)->lockForUpdate()->first();
        if (! $locked || ! $locked->isPaused()) {
            return false;
        }

        $pausedFor = max(0, (int) $locked->paused_at->diffInSeconds(now()));
        $incident  = $locked->blockedIncident; // relasi belongsTo

        $counterColumn = self::COUNTER_BY_INCIDENT_TYPE[$incident?->type ?? ''] ?? null;
        $preResume = $counterColumn ? [$counterColumn => (int) $locked->{$counterColumn}] : [];

        $payload = [
            'status'              => 'in_progress',
            'paused_seconds'      => (int) $locked->paused_seconds + $pausedFor,
            'paused_at'           => null,
            'resume_count'        => (int) $locked->resume_count + 1,
            'blocked_incident_id' => null,
        ];
        if ($counterColumn) {
            $payload[$counterColumn] = 0; // reset counter pemicu (lihat §2.4)
        }

        static::whereKey($locked->id)->update($payload);
        // Sinkronkan instance in-memory dengan DB (paused_at sudah null,
        // sehingga incident->paused_at harus diambil SEBELUM refresh).
        $pausedAtBeforeResume = $locked->paused_at;
        $this->refresh();

        if ($incident) {
            $incident->update([
                'paused_at'      => $incident->paused_at ?? $pausedAtBeforeResume,
                'resumed_at'     => now(),
                'resumed_by'     => $resumer?->id,
                'details'        => array_merge($incident->details ?? [], [
                    'pre_resume_counters' => $preResume,
                    'paused_seconds'      => $pausedFor,
                    'resume_notes'        => $notes,
                ]),
            ]);
        }

        return true;
    });
}
```

Relasi baru: `blockedIncident(): BelongsTo` → `CheatingIncident::class, 'blocked_incident_id'`.

### 4.8 Dispatcher `recordViolation(string $type): array` (dipakai siswa & guest)

```php
/**
 * @return array{type:string,count:int,threshold:int,action:string,remaining:int,status:string}
 *         action ∈ warning|paused|submitted
 */
public function recordViolation(string $type): array
{
    $map = [
        'tab_switch'      => 'recordTabSwitch',
        'window_blur'     => 'recordWindowBlur',
        'multiple_screen' => 'recordMultipleScreenDetection',
        'inactivity'      => 'recordInactivity',
        'fullscreen_exit' => 'recordFullscreenExit',
        'key_block'       => 'recordKeyBlock',
    ];

    if (! isset($map[$type])) {
        return ['type' => $type, 'count' => 0, 'threshold' => 0,
                'action' => 'ignored', 'remaining' => 0, 'status' => $this->status];
    }

    $this->{$map[$type]}();   // increment + incident sudah di dalam
    $this->refresh();

    $counter = [
        'tab_switch' => 'tab_switches',
        'window_blur' => 'window_blurs',
        'multiple_screen' => 'multiple_screen_detections',
        'inactivity' => 'inactivity_triggers',
        'fullscreen_exit' => 'fullscreen_exits',
        'key_block' => 'key_blocks',
    ][$type];

    $count = (int) $this->{$counter};
    $threshold = $this->effectiveThreshold($type);

    return [
        'type' => $type,
        'count' => $count,
        'threshold' => $threshold,
        'remaining' => max(0, $threshold - ($count % max(1, $threshold))),
        'action' => $this->isPaused() ? 'paused'
            : ($this->status !== 'in_progress' ? 'submitted' : 'warning'),
        'status' => $this->status,
    ];
}
```

### 4.9 Perubahan method pencatat pelanggaran

| Method | Baris lama | Perubahan |
|---|---|---|
| `recordTabSwitch()` | [`ExamAttempt.php:486`](app/Models/ExamAttempt.php:486) | Blok trigger di :521/:524-543 diganti: `$threshold = $this->effectiveThreshold('tab_switch')`; bila `$this->tab_switches >= $threshold` **dan** `exam->detect_tab_switch` → `$this->applyHeavyViolation('tab_switch_threshold', 'Terdeteksi perpindahan tab berulang', ['threshold' => $threshold])`. Return `bool` = "attempt berhenti dikerjakan (paused atau submitted)" |
| `recordFullscreenExit()` | [`ExamAttempt.php:586`](app/Models/ExamAttempt.php:586) | Signature jadi `void` → `bool`. Bila `exam->require_fullscreen` dan `count % threshold === 0` → `$this->applyLightViolation('fullscreen_exit_warning', ..., ['threshold'=>])`. **Tidak** pause, **tidak** submit |
| `recordWindowBlur()` | [`ExamAttempt.php:603`](app/Models/ExamAttempt.php:603) | Sama seperti tab switch; hapus `max(5,...)` di :632 |
| `recordMultipleScreenDetection()` | [`ExamAttempt.php:660`](app/Models/ExamAttempt.php:660) | Pakai `effectiveThreshold('multiple_screen')`; hapus fallback dobel di :684; ganti `submit()` → `applyHeavyViolation(...)` |
| `recordInactivity()` | [`ExamAttempt.php:705`](app/Models/ExamAttempt.php:705) | Pakai `effectiveThreshold('inactivity')`; ganti `submit()` → `applyHeavyViolation(...)` |
| `recordKeyBlock()` | [`ExamAttempt.php:751`](app/Models/ExamAttempt.php:751) | Signature `void` → `bool`. Bila `exam->block_keys_and_copy` dan `count % threshold === 0` → `$this->applyLightViolation('key_block_warning', ...)`. Tidak pause |

**Aturan gating yang mengikat** — flag ujian (`detect_tab_switch`, `detect_window_blur`, `detect_multiple_screens`, `detect_inactivity`, `require_fullscreen`, `block_keys_and_copy`) diperiksa **sebelum** memanggil helper aksi. Counter tetap bertambah walau flag mati (konsisten dengan perilaku lama: `increment()` dijalankan duluan), tetapi tidak ada incident/pause/warning bila flag mati. Ini mencegah ujian tanpa anti-cheat menghasilkan pause.

Helper baru (dua method, dipakai bersama oleh keenam pencatat):

```php
/**
 * Pelanggaran BERAT → pause (+ block untuk user terdaftar) atau
 * pause + auto-submit untuk guest.
 *
 * @return bool true bila attempt tidak lagi in_progress (paused/submitted)
 */
protected function applyHeavyViolation(string $incidentType, string $reason, array $details = []): bool
{
    $this->refresh();
    if ($this->status !== 'in_progress') {
        return false;
    }

    if ($this->is_guest) {
        $this->pauseAndSubmitGuest($incidentType, $reason, $details);
        $this->refresh();

        return $this->status !== 'in_progress'; // true baik paused maupun submitted
    }

    $incident = $this->recordCheatingIncident($incidentType, $reason, $details);
    if ($incident === null) {
        return false;
    }

    // pauseForCheating() sudah memanggil notifyStakeholders(); jangan dobel.
    return $this->pauseForCheating($incident);
}

/**
 * Pelanggaran RINGAN → incident peringatan saja (tanpa pause/submit).
 * Menghasilkan incident hanya pada kelipatan threshold (1×, 2×, 3× …)
 * agar counter 7 tidak membanjiri tabel insiden.
 */
protected function applyLightViolation(string $incidentType, string $reason, array $details = []): bool
{
    $this->refresh();
    if ($this->status !== 'in_progress') {
        return false;
    }

    $threshold = max(1, (int) ($details['threshold'] ?? 1));
    $counterColumn = $this->counterColumnFor($incidentType); // 'fullscreen_exits' | 'key_blocks'
    $count = (int) $this->{$counterColumn};

    if ($count <= 0 || $count % $threshold !== 0) {
        return false;
    }

    $this->recordCheatingIncident($incidentType, $reason, $details + [
        'threshold' => $threshold,
        'count' => $count,
    ]);

    return true;
}

protected function counterColumnFor(string $incidentType): string
{
    return match ($incidentType) {
        'fullscreen_exit_warning' => 'fullscreen_exits',
        'key_block_warning' => 'key_blocks',
        'tab_switch_threshold' => 'tab_switches',
        'window_blur_threshold' => 'window_blurs',
        'multiple_screens_detection' => 'multiple_screen_detections',
        'inactivity_threshold' => 'inactivity_triggers',
        default => '',
    };
}
```

`recordViolation()` (§4.8) menurunkan `action` dari **state setelah refresh**, sehingga otomatis benar untuk ketiga kemungkinan: `warning`, `paused`, `submitted`. Jangan mengubahnya menjadi nilai balik `applyHeavyViolation()`.

### 4.10 `recordCheatingIncident()` — versi baru

Perubahan dari [`ExamAttempt.php:780`](app/Models/ExamAttempt.php:780):

```php
/**
 * @return CheatingIncident|null  null untuk guest / user tidak ada
 */
public function recordCheatingIncident(string $type, string $reason, array $details = []): ?CheatingIncident
{
    if ($this->is_guest) {
        return null; // guest: tanpa akun, incident tidak bisa ditautkan ke user
    }
    $user = $this->user;
    if (! $user) {
        return null;
    }

    $isHeavy = in_array($type, self::HEAVY_VIOLATIONS, true);
    $priorIncidents = CheatingIncident::where('user_id', $user->id)
        ->where('exam_id', $this->exam_id)
        ->whereNull('resolved_at')
        ->count();

    // Keputusan #1 & #3 (§2.5): BERAT → selalu blocked; RINGAN → selalu
    // reviewing. Setting anti_cheat_auto_block TIDAK dievaluasi di sini.
    $blocked = $isHeavy;

    return CheatingIncident::create([
        'user_id'          => $user->id,
        'exam_id'          => $this->exam_id,
        'exam_attempt_id'  => $this->id,
        'type'             => $type,
        'warning_count'    => $priorIncidents + 1,
        'reason'           => $reason,
        'details'          => array_merge([
            'tab_switches' => $this->tab_switches,
            'fullscreen_exits' => $this->fullscreen_exits,
            'window_blurs' => $this->window_blurs,
            'multiple_screens' => $this->multiple_screen_detections,
            'inactivity_triggers' => $this->inactivity_triggers,
            'key_blocks' => $this->key_blocks,
            'heavy' => $isHeavy,
            'auto_block' => $blocked,
        ], $details),
        'blocked_at' => $blocked ? now() : null,
        'paused_at'  => $isHeavy ? now() : null, // hanya berat yang mem-pause attempt
        // Mitigasi §11: jaring pengaman bila admin lupa me-resume.
        'auto_unblock_at' => $blocked ? now()->addDays(7) : null,
        'status'     => $blocked ? CheatingIncident::STATUS_BLOCKED : CheatingIncident::STATUS_REVIEWING,
    ]);
}
```

**Ketergantungan lama yang dihapus**: `shouldAutoBlockCheating()` dan graduated-response `blockUserForCheating()` tidak lagi dipanggil dari jalur pelanggaran mana pun.

- `blockUserForCheating()` → anotasi `@deprecated`; dipertahankan sebagai prosedur manual admin, tidak dipanggil `recordViolation()`.
- `shouldAutoBlockCheating()` → anotasi `@deprecated`; tidak dipakai `recordCheatingIncident()` (tetap ada agar test lama tidak fatal).
- Graduated response lama ("peringatan pertama tidak block, block pada pelanggaran kedua") **diganti** oleh pause pada ambang pertama. Karena counter di-reset saat resume (§2.4), pelanggaran berat berikutnya memerlukan siklus penuh ambang lagi.
- `auto_unblock_at = now()->addDays(7)` **wajib** untuk incident `blocked` agar [`AutoUnblockUsers.php:26`](app/Console/Commands/AutoUnblockUsers.php:26) dapat me-resume attempt tanpa intervensi manual.

### 4.11 Guest: `pauseAndSubmitGuest()`

```php
protected function pauseAndSubmitGuest(string $incidentType, string $reason, array $details): bool
{
    $this->refresh();
    if ($this->status !== 'in_progress') {
        return false;
    }

    $autoSubmit = filter_var(
        Setting::get('anti_cheat_guest_pause_autosubmit', true),
        FILTER_VALIDATE_BOOLEAN
    );

    // Jejak untuk guru: incident tanpa user_id (guest tidak punya akun).
    $incident = CheatingIncident::create([
        'user_id' => null,
        'exam_id' => $this->exam_id,
        'exam_attempt_id' => $this->id,
        'type' => $incidentType,
        'reason' => $reason . ' (guest)',
        'details' => array_merge($details, [
            'guest_autosubmit' => $autoSubmit,
            'is_guest' => true,
        ]),
        'blocked_at' => null,   // guest tidak pernah "blocked" (tidak ada akun)
        'paused_at' => now(),
        'status' => CheatingIncident::STATUS_REVIEWING,
    ]);

    if ($autoSubmit) {
        // Alur default: guest langsung dihentikan. status final = submitted,
        // TIDAK pernah tertahan di `paused` (§1.1.1 aturan 2).
        $this->submitAsAuto("violation:{$incidentType}");
    } else {
        // Mode pengawas manual: kekalkan paused agar pengawas bisa melanjutkan.
        $this->forceFill([
            'status'              => 'paused',
            'paused_at'           => now(),
            'blocked_incident_id' => $incident->id,
        ])->save();
    }

    return true;
}
```

### 4.12 `submitAsAuto(string $reason)` dan penyesuaian `submit()`

`submitAsAuto()` **wajib** melakukan transisi atomik dari `in_progress` **atau** `paused` → `submitted` dalam satu query, karena dipanggil tepat setelah force `paused` pada guest dan setelah `waktu habis` pada attempt paused.

```php
public function submitAsAuto(string $reason): void
{
    $updated = static::whereKey($this->id)
        ->whereIn('status', ['in_progress', 'paused'])
        ->update([
            'status'                => 'submitted',
            'submitted_at'          => now(),
            'paused_at'             => null,
            'auto_submitted_reason' => $reason,
            'updated_at'            => now(),
        ]);

    if (! $updated) {
        return; // sudah submitted/graded di worker lain
    }

    $this->refresh();

    if ($this->started_at && $this->submitted_at) {
        $this->time_spent = max(0,
            $this->started_at->diffInSeconds($this->submitted_at) - (int) $this->paused_seconds);
        $this->save();
    }

    $this->autoGrade();
}
```

`submit()` ([`ExamAttempt.php:297`](app/Models/ExamAttempt.php:297)) disesuaikan:
- Guard di awal: `if ($this->status === 'paused') { return; }` — submit manual tidak boleh membajak attempt yang sedang dijeda.
- Perhitungan `time_spent` dikurangi pause:
  `$this->time_spent = max(0, $this->started_at->diffInSeconds($this->submitted_at) - (int) $this->paused_seconds);`
- Jangan menambahkan penulisan `auto_submitted_reason` di `submit()`; kolom itu eksklusif milik `submitAsAuto()` agar submit manual tetap `null`.
- `autoSubmit()` ([`ExamAttempt.php:1019`](app/Models/ExamAttempt.php:1019)) diubah menjadi delegasi ke `submitAsAuto('time_up')` untuk mempertahankan jejak alasan auto-submit waktu habis.

### 4.13 `getStatusBadgeAttribute()`

Tambah cabang ([`ExamAttempt.php:1062`](app/Models/ExamAttempt.php:1062)):

```php
'paused' => '<span class="px-2 py-1 text-xs font-semibold rounded bg-amber-200 text-amber-800">Dijeda — Menunggu Guru</span>',
```

---

## 5. Perubahan Controller

### 5.1 `ExamAttemptController` ([`App\Http\Controllers\ExamAttemptController.php`](app/Http/Controllers/ExamAttemptController.php:1))

| Method | Baris | Perubahan |
|---|---|---|
| `take()` | [`ExamAttemptController.php:78`](app/Http/Controllers/ExamAttemptController.php:78) | Setelah cek kepemilikan: bila `$attempt->isPaused()` → `return redirect()->route("{$prefix}.exams.blocked", $attempt)` (bukan `review-attempt`). Setelah itu baru cek `status !== 'in_progress'` → review, lalu `hasTimeExpired()` |
| `saveAnswer()` | [`ExamAttemptController.php:112`](app/Http/Controllers/ExamAttemptController.php:112) | Tambahkan **sebelum** cek `status`: `if ($attempt->isPaused()) return response()->json(['success'=>false,'paused'=>true,'message'=>'Ujian sedang dijeda.','blocked_url'=>route(...blocked...)], 423);` |
| `submit()` | [`ExamAttemptController.php:198`](app/Http/Controllers/ExamAttemptController.php:198) | Tambahkan guard: bila `$attempt->isPaused()` → `back()->with('error', 'Ujian sedang dijeda...')` (web) / 423 (JSON) |
| `getTimeRemaining()` | [`ExamAttemptController.php:418`](app/Http/Controllers/ExamAttemptController.php:418) | Respons sukses tambah `'paused' => $attempt->isPaused()`. Bila paused → tetap kirim `seconds_remaining` (beku) + `isTimeUp=false` + `paused=true` + `blocked_url`. Jangan pernah mengirim `redirect_url` review untuk attempt paused |
| `trackTabSwitch()` dst. | [`ExamAttemptController.php:244`](app/Http/Controllers/ExamAttemptController.php:244), [`:277`](app/Http/Controllers/ExamAttemptController.php:277), [`:300`](app/Http/Controllers/ExamAttemptController.php:300), [`:333`](app/Http/Controllers/ExamAttemptController.php:333), [`:364`](app/Http/Controllers/ExamAttemptController.php:364), [`:395`](app/Http/Controllers/ExamAttemptController.php:395) | Ganti pemanggilan `recordXxx()` + `autoSubmitted` dengan `$result = $attempt->recordViolation($type);` lalu balas payload seragam: `{success, type, count, threshold, remaining, action, paused, status, blocked_url}`. Hapus pesan `auto-submitted` (tidak ada lagi auto-submit untuk pelanggaran) |
| `blocked()` (BARU) | — | `abort_unless($attempt->user_id === auth()->id(), 403)`; bila attempt tidak paused → redirect `take`; ambil `$incident = $attempt->blockedIncident`; `return view('siswa.exams.blocked', compact('attempt','incident'))` |
| `resume()` (BARU, opsional) | — | Hanya jalan bila `Setting::get('anti_cheat_self_resume', false)` **dan** `! $user->is_login_blocked` **dan** attempt paused & dimiliki user; panggil `$attempt->resumeFromPause($user, 'Self-resume')`; redirect `take`. Default: **disabled** (harus admin) |

### 5.2 `GuestExamController::logViolation()` ([`GuestExamController.php:362`](app/Http/Controllers/GuestExamController.php:362))

Rewrite penuh:

```php
$request->validate([
    'type' => 'required|in:tab_switch,fullscreen_exit,window_blur,multiple_screen,inactivity,key_block',
]);

// ... validasi sesi guest + status in_progress tetap (baris 366-376)

$result = $attempt->recordViolation($request->type);   // ambang identik siswa

return response()->json([
    'success' => true,
    'type' => $result['type'],
    'count' => $result['count'],
    'threshold' => $result['threshold'],
    'remaining' => $result['remaining'],
    'action' => $result['action'],          // warning|paused|submitted
    'paused' => $attempt->fresh()->isPaused(),
    'auto_submitted' => $result['action'] === 'submitted',
    'message' => $result['action'] === 'submitted'
        ? 'Ujian dihentikan karena pelanggaran berulang.'
        : 'Pelanggaran tercatat.',
]);
```

Hapus blok lama :382-409 (increment manual + perbandingan `>= $exam->max_tab_switches` **tanpa floor**). `logViolation()` sekarang **tidak** memanggil `autoSubmit()` langsung; auto-submit guest ditangani `pauseAndSubmitGuest()`.

### 5.3 `Admin\CheatingIncidentController::resolve()` ([`CheatingIncidentController.php:79`](app/Http/Controllers/Admin/CheatingIncidentController.php:79))

Setelah `resetLoginBlock(...)` di :109-113, tambahkan:

```php
$attempt = $cheatingIncident->examAttempt;
$resumed = false;

if ($attempt && in_array($attempt->status, ['paused', 'in_progress'], true)) {
    $resumed = $attempt->resumeFromPause($request->user(), $request->resolution_notes);
}
```

Ubah `resolveFlashMessage()` ([`CheatingIncidentController.php:129`](app/Http/Controllers/Admin/CheatingIncidentController.php:129)) agar menerima `$resumed` dan menambahkan sufiks: `' Ujian dilanjutkan dengan sisa waktu terkunci.'` atau `' Ujian sudah tidak aktif (tidak ada yang dilanjutkan).'`.

`bulkResolve()` ([`CheatingIncidentController.php:145`](app/Http/Controllers/Admin/CheatingIncidentController.php:145)): di dalam `DB::transaction`, untuk setiap incident dengan `exam_attempt_id` panggil `resumeFromPause($resolver, $notes)` bila attempt paused. Tambahkan hitungan `$resumedCount` pada flash message.

### 5.4 `AutoUnblockUsers` ([`AutoUnblockUsers.php:18`](app/Console/Commands/AutoUnblockUsers.php:18))

Perubahan query + aksi:

1. Perluas filter status: `whereIn('status', ['blocked', 'reviewing'])`.
2. Tambahkan kondisi `auto_unblock_at` untuk `reviewing`: `->whereNotNull('auto_unblock_at')->where('auto_unblock_at','<=',now())`.
3. Saat resolve, **wajib** resume attempt:

```php
foreach ($expiredIncidents as $incident) {
    $attempt = $incident->examAttempt;
    if ($attempt?->isPaused()) {
        $attempt->resumeFromPause(null, "Auto-resume terjadwal (insiden #{$incident->id})");
        $resumed++;
    }
}
```

4. `--dry-run` harus menampilkan kolom `Attempt ID` + `Paused At`.
5. Jadwal harian 01:00 di [`routes/console.php:30`](routes/console.php:30) tidak berubah.

### 5.5 `Guru\ExamController` & `Admin\ExamController`

| Lokasi | Perubahan |
|---|---|
| Guru `create()` [`Guru/ExamController.php:53`](app/Http/Controllers/Guru/ExamController.php:53) | `$antiCheatPolicy = AntiCheatPolicy::forExam(null);` lalu `compact('courses','antiCheatPolicy')` |
| Guru `store()` [:62](app/Http/Controllers/Guru/ExamController.php:62) | Validasi tambah `'max_multiple_screens' => 'nullable|integer|min:2|max:10'`; assignment tambah `$validated['max_multiple_screens'] = (int) ($request->input('max_multiple_screens', 2));`; reset default bila `detect_multiple_screens` false → `2` (pola sama seperti :104-109) |
| Guru `edit()` [:159](app/Http/Controllers/Guru/ExamController.php:159) | `$antiCheatPolicy = AntiCheatPolicy::forExam($exam);` |
| Guru `update()` [:171](app/Http/Controllers/Guru/ExamController.php:171) | Sama seperti `store()`; **pertahankan** reset default yang sudah ada |
| Admin `create()` [`Admin/ExamController.php:49`](app/Http/Controllers/Admin/ExamController.php:49), `store()` [:58](app/Http/Controllers/Admin/ExamController.php:58), `edit()` [:170](app/Http/Controllers/Admin/ExamController.php:170), `update()` [:179](app/Http/Controllers/Admin/ExamController.php:179) | Idempoten dengan guru. **Rekomendasi**: ekstrak `App\Http\Controllers\Concerns\ValidatesExamAntiCheat` (trait) berisi aturan validasi + normalisasi `max_multiple_screens`, dipakai 4 method untuk menghilangkan duplikasi |
| `show()` (guru & admin) | Kirim juga `$antiCheatPolicy = AntiCheatPolicy::forExam($exam);` |

### 5.6 Class baru `App\Support\AntiCheatPolicy`

```php
final class AntiCheatPolicy
{
    public static function thresholds(?Exam $exam): array
    {
        // HARUS identik dengan ExamAttempt::effectiveThreshold()
        return [
            'tab_switch'      => max(3, (int) ($exam?->max_tab_switches ?? Setting::get('anti_cheat_tab_switch_threshold', 3))),
            'window_blur'     => max(3, (int) ($exam?->max_window_blurs ?? Setting::get('anti_cheat_window_blur_threshold', 3))),
            'multiple_screen' => max(2, (int) ($exam?->max_multiple_screens ?? Setting::get('max_multiple_screens', 2))),
            'inactivity'      => max(2, (int) Setting::get('max_inactivity_triggers', 3)),
            'fullscreen_exit' => max(2, (int) Setting::get('anti_cheat_fullscreen_threshold', 3)),
            'key_block'       => max(3, (int) Setting::get('anti_cheat_key_block_threshold', 5)),
        ];
    }

    /** @return array{rules: array<int, array<string, mixed>>, auto_block: bool, thresholds: array<string,int>, defaults: array<string,int>} */
    public static function forExam(?Exam $exam): array
    {
        $t = self::thresholds($exam);

        $rules = [
            ['key' => 'tab_switch', 'label' => 'Pindah tab / aplikasi lain',
             'enabled' => (bool) $exam?->detect_tab_switch,
             'threshold' => $t['tab_switch'], 'action' => 'pause_block',
             'action_label' => 'Ujian dijeda + akun diblokir sementara'],
            ['key' => 'window_blur', 'label' => 'Jendela ujian kehilangan fokus',
             'enabled' => (bool) $exam?->detect_window_blur,
             'threshold' => $t['window_blur'], 'action' => 'pause_block',
             'action_label' => 'Ujian dijeda + akun diblokir sementara'],
            ['key' => 'multiple_screen', 'label' => 'Monitor / layar tambahan',
             'enabled' => (bool) $exam?->detect_multiple_screens,
             'threshold' => $t['multiple_screen'], 'action' => 'pause_block',
             'action_label' => 'Ujian dijeda + akun diblokir sementara'],
            ['key' => 'inactivity', 'label' => 'Tidak ada aktivitas',
             'enabled' => (bool) $exam?->detect_inactivity,
             'threshold' => $t['inactivity'], 'action' => 'pause_block',
             'action_label' => 'Ujian dijeda + akun diblokir sementara',
             'minutes' => (int) ($exam?->max_inactivity_minutes ?? 3)],
            ['key' => 'fullscreen_exit', 'label' => 'Keluar mode fullscreen',
             'enabled' => (bool) $exam?->require_fullscreen,
             'threshold' => $t['fullscreen_exit'], 'action' => 'warning',
             'action_label' => 'Peringatan saja — ujian tidak dihentikan'],
            ['key' => 'key_block', 'label' => 'Shortcut terlarang / klik kanan / copy-paste',
             'enabled' => (bool) $exam?->block_keys_and_copy,
             'threshold' => $t['key_block'], 'action' => 'warning',
             'action_label' => 'Peringatan saja — ujian tidak dihentikan'],
        ];

        return [
            'rules' => $rules,
            'auto_block' => (bool) filter_var(Setting::get('anti_cheat_auto_block', true), FILTER_VALIDATE_BOOLEAN),
            'thresholds' => $t,
            'defaults' => self::thresholds(null),
        ];
    }
}
```

> **Aturan keras**: `AntiCheatPolicy::thresholds()` dan `ExamAttempt::effectiveThreshold()` harus menghasilkan angka identik. Dijaga oleh `ThresholdConsistencyTest` (§9).

---

## 6. Perubahan Middleware `EnsureUserNotBlocked`

File: [`app/Http/Middleware/EnsureUserNotBlocked.php`](app/Http/Middleware/EnsureUserNotBlocked.php:17)

```php
public function handle(Request $request, Closure $next): Response
{
    $user = Auth::user();

    if (! $user || ! $user->is_login_blocked) {
        return $next($request);
    }

    // OPSI C: blokir karena ujian → JANGAN logout. Attempt tetap hidup.
    $pausedAttempt = ExamAttempt::query()
        ->where('user_id', $user->id)
        ->where('status', 'paused')
        ->latest('paused_at')
        ->first();

    if ($pausedAttempt) {
        $prefix = method_exists($user, 'getRolePrefix') ? $user->getRolePrefix() : 'siswa';
        $blockedUrl = route("{$prefix}.exams.blocked", $pausedAttempt);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => false,
                'message' => 'Ujian Anda sedang dijeda karena pelanggaran. Hubungi guru/admin.',
                'blocked' => true,
                'paused' => true,
                'attempt_id' => $pausedAttempt->id,
                'blocked_url' => $blockedUrl,
            ], 423); // 423 Locked
        }

        // Halaman blocked itu sendiri harus bisa diakses.
        if ($request->routeIs("{$prefix}.exams.blocked", '*.exams.blocked')) {
            return $next($request);
        }

        return redirect()->to($blockedUrl);
    }

    // Blokir non-ujian: perilaku lama dipertahankan (logout + invalidate).
    $message = $user->login_blocked_reason
        ? 'Akun Anda diblokir: ' . $user->login_blocked_reason . '. Hubungi admin untuk reset.'
        : 'Akun Anda diblokir. Hubungi admin untuk reset.';

    if ($request->expectsJson()) {
        return response()->json(['success' => false, 'message' => $message, 'blocked' => true], 403);
    }

    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect()->route('login')->with('error', $message);
}
```

Catatan implementasi:
- Middleware terdaftar global di [`bootstrap/app.php:77`](bootstrap/app.php:77) → berlaku juga untuk route admin/guru. **Wajib** batasi redirect hanya untuk role siswa/mahasiswa (`role` prefix tersedia) agar guru/admin yang kebetulan punya attempt paused tidak terkurung. Guard: `if (in_array($user->role, ['siswa','mahasiswa'], true))` sebelum redirect; role lain → perilaku lama.
- Route `blocked` harus dikecualikan dari middleware ini, atau cukup pakai `routeIs()` seperti di atas (lebih aman karena global).
- Query `where('user_id')->where('status','paused')` dijalankan pada **setiap request** oleh middleware global → wajib diindeks. Tambahkan di migrasi 1 (bukan `secondIn`, itu bukan API Laravel): `$table->index(['user_id', 'status'], 'exam_attempts_user_status_idx');` dibungkus `Schema::hasColumn()` check dan diletakkan di blok `Schema::table('exam_attempts', ...)` yang sama dengan kolom baru. Di `down()`, `dropIndex('exam_attempts_user_status_idx')` sebelum `dropColumn`.

---

## 7. Route Baru

Semua route siswa **wajib didaftarkan di DUA grup** (siswa & mahasiswa) agar konsisten dengan pola duplikat yang ada di [`routes/web.php:470`](routes/web.php:470) dan [`routes/web.php:547`](routes/web.php:547). Bila memakai route berprefix role, cukup satu definisi dalam grup masing-masing.

| Method | URI | Name (prefix `siswa.` / `mahasiswa.`) | Controller@method | Middleware | Throttle |
|---|---|---|---|---|---|
| GET | `attempts/{attempt}/blocked` | `exams.blocked` | `ExamAttemptController@blocked` | `auth`, `verified`, `role:siswa` / `role:mahasiswa` | — (halaman, tanpa throttle) |
| POST | `attempts/{attempt}/resume` | `exams.resume` | `ExamAttemptController@resume` | idem | `throttle:6,1` |
| POST | `exam/attempt/{attempt}/violation` (existing [`web.php:42`](routes/web.php:42)) | `guest.exams.log-violation` | `GuestExamController@logViolation` | — (public + session guest) | **`throttle:exam-anticheat`** (tambahkan) |

Catatan penamaan URI: spesifikasi user menyebut `siswa/exams/{attempt}/blocked`. **Rekomendasi** memakai `siswa/attempts/{attempt}/blocked` karena:
1. Konsisten dengan seluruh route attempt yang sudah ada (`attempts/{attempt}/take`, `attempts/{attempt}/save-answer`, `attempts/{attempt}/time-remaining`).
2. `exams/` pada grup yang sama sudah dipakai untuk resource ujian (`exams/{exam}` di [`web.php:466`](routes/web.php:466)) — memakai `exams/{attempt}/blocked` mencampur dua model binding pada satu segmen URI (`Exam` vs `ExamAttempt`), rawan salah binding.

Bila user tetap ingin `exams/{attempt}/blocked`, deklarasikan **setelah** `exams/{exam}` dan pastikan parameter di-binding eksplisit: `Route::get('exams/{attempt}/blocked', ...)->whereNumber('attempt')` — tetap tidak disarankan.

Tambahan route admin (opsional, untuk aksi cepat pada halaman insiden):

| Method | URI | Name | Controller@method | Middleware |
|---|---|---|---|---|
| POST | `cheating-incidents/{cheatingIncident}/resume-attempt` | `cheating-incidents.resume-attempt` | `CheatingIncidentController@resumeAttempt` | `role:admin` (grup [`web.php:101`](routes/web.php:101)) |

---

## 8. UI / UX

### 8.1 Komponen Blade reusable — `resources/views/components/anti-cheat-info.blade.php`

**Kontrak props**

```php
@props([
    'policy' => ['rules' => [], 'auto_block' => true, 'thresholds' => [], 'defaults' => []],
    'live' => true, // true di form create/edit, false di halaman show
])
```

**Struktur visual**

1. Card `bg-white border border-gray-200 rounded-xl shadow-sm`.
2. Header: ikon `fa-shield-halved` + judul `Aturan Anti-Cheat yang Akan Berlaku` + badge global. **Teks badge harus akurat** karena setting `anti_cheat_auto_block` kini hanya menggerbangi tipe ringan:
   - `auto_block` true → merah `Auto-block: AKTIF (berat & ringan)`;
   - `auto_block` false → kuning `Auto-block: PARSIAL — pelanggaran berat tetap dijeda & diblokir, pelanggaran ringan hanya peringatan`.
   Jangan memakai label `Nonaktif`/`hanya peringatan` — itu akan menyesatkan guru (§1 keputusan #1).
3. Untuk setiap rule:
   - Nama aturan + badge `Aktif` (hijau) / `Nonaktif` (abu-abu) berdasarkan `enabled`.
   - Teks threshold besar: `{{ $rule['threshold'] }}×` dengan label satuan (`kali` / `menit` untuk inactivity).
   - Badge aksi: `pause_block` → merah `Dijeda + Diblokir sementara`; `warning` → kuning `Peringatan saja`.
   - Kalimat konsekuensi yang dihasilkan dari template:
     `"{threshold}× {label} → ujian dijeda & akun diblokir sementara. Sisa waktu tetap tersimpan dan dapat dilanjutkan setelah guru/admin membuka blokir."`
     atau `"... → peringatan & tercatat, ujian tidak dihentikan."`
4. Footer (dua baris wajib):
   - `Ambang minimum sistem (tidak bisa lebih rendah): tab/window 3×, monitor 2×, inaktivitas 2×, fullscreen 2×, shortcut 3×.`
   - `4 pelanggaran berat (tab, window, monitor, inaktivitas) → ujian DIJEDA & akun diblokir sementara. 2 pelanggaran ringan (fullscreen, shortcut) → peringatan saja.`

**Reaktivitas Alpine.js (live mode)**

Karena form create/edit memakai JS toggle biasa (bukan Alpine store), komponen memasang listener sendiri:

```blade
<div
    x-data="antiCheatInfo(@js($policy), {{ $live ? 'true' : 'false' }})"
    x-init="init()"
    class="bg-white border border-gray-200 rounded-xl shadow-sm p-5"
>
    <template x-for="(rule, i) in rules" :key="rule.key">
        <div class="flex items-start gap-3 py-3 border-b last:border-0">
            <span :class="rule.enabled ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500'"
                  class="px-2 py-0.5 text-xs font-semibold rounded"
                  x-text="rule.enabled ? 'Aktif' : 'Nonaktif'"></span>
            <div class="flex-1">
                <p class="text-sm font-semibold text-gray-900" x-text="rule.label"></p>
                <p class="text-xs text-gray-600 mt-1" x-text="consequence(rule)"></p>
            </div>
            <span class="text-lg font-bold text-gray-900" x-text="rule.threshold + '×'"></span>
            <span :class="rule.action === 'pause_block'
                        ? 'bg-red-100 text-red-700' : 'bg-yellow-100 text-yellow-800'"
                  class="px-2 py-0.5 text-xs font-semibold rounded"
                  x-text="rule.action === 'pause_block' ? 'Dijeda + Blokir' : 'Peringatan'"></span>
        </div>
    </template>
</div>

<script>
function antiCheatInfo(initialPolicy, live) {
    return {
        rules: initialPolicy.rules ?? [],
        autoBlock: initialPolicy.auto_block ?? true,
        defaults: initialPolicy.defaults ?? {},
        floors: { tab_switch: 3, window_blur: 3, multiple_screen: 2,
                  inactivity: 2, fullscreen_exit: 2, key_block: 3 },

        init() {
            if (!this.live) return;
            // Form memakai checkbox/number biasa → pasang listener ke input bertanda.
            document.querySelectorAll('[data-anti-cheat-input]').forEach(el => {
                el.addEventListener('change', () => this.sync());
                el.addEventListener('input', () => this.sync());
            });
            this.sync();
        },

        // MIRROR dari AntiCheatPolicy::thresholds() — lihat catatan sinkronisasi.
        sync() {
            const val = (name, fallback) => {
                const el = document.querySelector(`[data-anti-cheat-input="${name}"]`);
                return el ? Number(el.value || fallback) : fallback;
            };
            const on = (name) => {
                const el = document.querySelector(`[data-anti-cheat-input="${name}"]`);
                return el ? el.checked : false;
            };
            const floors = this.floors;

            this.rules = this.rules.map(r => {
                const enabled = {
                    tab_switch: on('detect_tab_switch'),
                    window_blur: on('detect_window_blur'),
                    multiple_screen: on('detect_multiple_screens'),
                    inactivity: on('detect_inactivity'),
                    fullscreen_exit: on('require_fullscreen'),
                    key_block: on('block_keys_and_copy'),
                }[r.key] ?? r.enabled;

                const threshold = {
                    tab_switch: Math.max(floors.tab_switch, val('max_tab_switches', r.threshold)),
                    window_blur: Math.max(floors.window_blur, val('max_window_blurs', r.threshold)),
                    multiple_screen: Math.max(floors.multiple_screen, val('max_multiple_screens', r.threshold)),
                    inactivity: Math.max(floors.inactivity, this.defaults.inactivity ?? r.threshold),
                    fullscreen_exit: Math.max(floors.fullscreen_exit, this.defaults.fullscreen_exit ?? r.threshold),
                    key_block: Math.max(floors.key_block, this.defaults.key_block ?? r.threshold),
                }[r.key] ?? r.threshold;

                return { ...r, enabled, threshold };
            });
        },

        consequence(rule) {
            if (!rule.enabled) return 'Aturan ini tidak diaktifkan untuk ujian ini.';
            const unit = rule.key === 'inactivity' ? 'menit tanpa aktivitas' : 'kali';
            return rule.action === 'pause_block'
                ? `${rule.threshold}× ${rule.label.toLowerCase()} (${unit}) → ujian DIJEDA & akun diblokir sementara. Waktu berhenti dan bisa dilanjutkan setelah guru/admin membuka blokir.`
                : `${rule.threshold}× ${rule.label.toLowerCase()} → hanya PERINGATAN & tercatat. Ujian tidak dihentikan.`;
        },
    };
}
</script>
```

**Sinkronisasi nilai:** JS `floors` dan `Math.max(...)` **wajib** sama dengan `AntiCheatPolicy::thresholds()`. Mitigasi duplikasi: nilai `defaults` dikirim dari server (bukan hardcode) dan `AntiCheatPolicyTest` (§9) memverifikasi angka server; untuk JS, tambahkan komentar `MIRROR` dan satu test Dusk/feature yang membandingkan atribut `data-threshold` hasil render server dengan payload (opsional).

**Atribut wajib pada input yang sudah ada** (hanya menambah atribut, tidak mengubah struktur):

| File | Input target | Tambahkan |
|---|---|---|
| [`guru/exams/create.blade.php:200`](resources/views/guru/exams/create.blade.php:200) dst. | `require_fullscreen` | `data-anti-cheat-input="require_fullscreen"` |
| idem | `detect_tab_switch`, `max_tab_switches` | `data-anti-cheat-input="detect_tab_switch"` / `"max_tab_switches"` |
| idem | `detect_window_blur`, `max_window_blurs` | idem |
| idem | `detect_multiple_screens`, `max_multiple_screens` (input **baru**) | idem |
| idem | `detect_inactivity`, `max_inactivity_minutes` | idem |
| idem | `block_keys_and_copy` | idem |

**Lokasi penyisipan komponen**:
- Guru create → setelah [`create.blade.php:292`](resources/views/guru/exams/create.blade.php:292), di dalam section Anti-Cheat.
- Guru edit → setelah [`edit.blade.php:311`](resources/views/guru/exams/edit.blade.php:311).
- Admin create → setelah [`admin/exams/create.blade.php:268`](resources/views/admin/exams/create.blade.php:268).
- Admin edit → setelah [`admin/exams/edit.blade.php:270`](resources/views/admin/exams/edit.blade.php:270).

Sisipan: `<x-anti-cheat-info :policy="$antiCheatPolicy" :live="true" class="mt-4" />`

**Halaman show (non-live)**: guru [`guru/exams/show.blade.php:172`](resources/views/guru/exams/show.blade.php:172) dan admin [`admin/exams/show.blade.php:281`](resources/views/admin/exams/show.blade.php:281). Ganti dua kartu lama dengan `<x-anti-cheat-info :policy="$antiCheatPolicy" :live="false" />`.

### 8.2 Halaman take exam — `resources/views/siswa/exams/take.blade.php`

| Elemen | Spesifikasi |
|---|---|
| **Banner peringatan** | Bar di bawah header timer: `Peringatan {count}/{threshold} — {remaining}× lagi ujian dijeda.` Warna berubah: `count=0` → netral/hidden; `remaining=1` → `bg-amber-100 text-amber-800`; `count>=threshold` → `bg-red-100 text-red-800`. Data diambil dari respons endpoint tracking (`count`, `threshold`, `remaining`) yang kini seragam (§5.1) |
| **Timer DIJEDA** | Bila `data.paused === true` pada [`take.blade.php:527`](resources/views/siswa/exams/take.blade.php:527) (fetch time remaining): hentikan `timerInterval`, tampilkan label `DIJEDA` (bukan hitungan mundur), lalu redirect ke `data.blocked_url` setelah 1,5 detik. Jangan pernah memanggil `autoSubmit()` ketika `paused=true` |
| **Modal paused** | Modal `x-show` dengan judul `Ujian Dijeda`, isi: jenis pelanggaran, jumlah (`3/3`), instruksi `Hubungi guru atau admin untuk membuka blokir. Sisa waktu Anda {mm:ss} dan akan dilanjutkan dari titik ini.`, tombol `Muat Ulang` (reload → jika sudah di-resume, ujian lanjut) |
| **Resync visibility** | Blok resync di [`take.blade.php:1372`](resources/views/siswa/exams/take.blade.php:1372) harus membaca `paused` dan mengalihkan ke halaman blocked, bukan menghitung ulang waktu |
| **Anti double-submit** | `autoSubmit()` memeriksa `window.__attemptPaused` (di-set dari respons) dan langsung `return` bila true |
| **Kirim payload tracking** | Semua handler (fullscreenchange :999, visibility :1028, blur :1080, multiple screen :1156, inactivity :1204, key/copy :1257) mengirim `type` yang sesuai dan memakai respons baru untuk memperbarui banner. Tidak ada lagi penanganan `autoSubmitted` yang memicu submit |

### 8.3 Halaman baru — `resources/views/siswa/exams/blocked.blade.php`

```
Layout: layouts.siswa (fallback layouts.guest bila belum ada)
Kartu tengah, lebar maks 640px:
  - Ikon perisai merah + judul "Ujian Dijeda"
  - Nama ujian: {{ $attempt->exam->title }}
  - Badge jenis pelanggaran: {{ $incident?->reason ?? 'Pelanggaran anti-cheat' }}
  - Grid info: Waktu tersisa (format mm:ss dari getTimeRemaining()), Jumlah pelanggaran (count/threshold), Waktu dijeda (paused_at->format('d M Y H:i'))
  - Kotak instruksi: "Ujian Anda TIDAK dihanguskan. Sisa waktu berhenti selama dijeda. Hubungi guru/admin. Setelah blokir dibuka, Anda dapat melanjutkan dari sisa waktu tersebut."
  - Tombol: "Muat Ulang Halaman" (window.location.reload) + "Kembali ke Daftar Ujian" (route exams.index)
  - Bila Setting anti_cheat_self_resume aktif dan user tidak diblokir: tampilkan tombol "Lanjutkan Ujian" (POST route exams.resume, @csrf)
  - Tidak menampilkan soal/opsi jawaban (cegah kebocoran)
```

Tambahkan juga varian view guest (tanpa user): `resources/views/guest/exams/paused.blade.php` hanya untuk kasus `anti_cheat_guest_pause_autosubmit = false` (bila dimatikan, guest melihat instruksi menunggu pengawas).

### 8.4 Admin cheating incident — show & index

File: [`resources/views/admin/cheating-incidents/show.blade.php`](resources/views/admin/cheating-incidents/show.blade.php:1), [`index.blade.php`](resources/views/admin/cheating-incidents/index.blade.php:1)

1. **show.blade.php** — section baru `Status Ujian`:
   - `Attempt status` (badge `Dijeda` / `Sedang Mengerjakan` / `Selesai`).
   - `Paused at` (`paused_at`), `Resumed at` (`resumed_at`), `Resumed by` (`resumedBy->name`).
   - `Paused total` (`paused_seconds` → `X menit Y detik`).
   - `Counter saat ini`: tab / blur / monitor / inaktivitas / fullscreen / key.
   - Tombol primer di form resolve: ganti label menjadi **`Unblock & Resume Ujian`** (value `reset_login=1` default), plus checkbox `keep_login_blocked` dengan helper text `Centang untuk tetap memblokir akun (ujian tidak dilanjutkan)`.
2. **index.blade.php** — tambah kolom `Ujian` menampilkan badge status attempt (`data-*` di query `with('examAttempt')` pada [`CheatingIncidentController.php:16`](app/Http/Controllers/Admin/CheatingIncidentController.php:16)); tambah filter `status=paused` (attempt paused).
3. Form resolve harus mengirim `resolution_notes` wajib bila `keep_login_blocked` dicentang (untuk audit).

### 8.5 Guest take — `resources/views/guest/exams/take.blade.php`

Bug yang diperbaiki (klik: view memanggil endpoint siswa):

| Baris view | URL sekarang (SALAH) | URL benar |
|---|---|---|
| [`take.blade.php:293`](resources/views/guest/exams/take.blade.php:293) | `/siswa/attempts/{id}/time-remaining` | `/exam/attempt/{id}/time-remaining` (route **baru** guest, lihat di bawah) |
| [`take.blade.php:483`](resources/views/guest/exams/take.blade.php:483) | `/siswa/attempts/{id}/track-fullscreen-exit` | `/exam/attempt/{id}/violation` body `type=fullscreen_exit` |
| [`take.blade.php:500`](resources/views/guest/exams/take.blade.php:500) | `/siswa/attempts/{id}/track-tab-switch` | `/exam/attempt/{id}/violation` body `type=tab_switch` |

Tambahan route guest yang diperlukan:

| Method | URI | Name | Controller@method | Throttle |
|---|---|---|---|---|
| GET | `exam/attempt/{attempt}/time-remaining` | `guest.exams.time-remaining` | `GuestExamController@getTimeRemaining` | `throttle:exam-anticheat` |

`GuestExamController::getTimeRemaining()` mengembalikan payload identik dengan versi siswa (§5.1) termasuk `paused`, dan memvalidasi `Session::get('guest_attempt_token') === $attempt->guest_token`.

UI guest juga wajib: banner peringatan (`Peringatan 2/3`), badge `DIJEDA`, dan modal instruksi `Ujian dihentikan karena pelanggaran berulang. Hubungi pengawas.`

---

## 9. Rencana Test

Baseline: 554 passed / 17.292 assertions. Target penambahan: **6 file test baru, ~58 test, ~252 assertion** (rincian per file: 12 + 12 + 8 + 8 + 8 + 10 = 58 test). Estimasi total suite setelah Opsi C: **~612 test / ~17.544 assertion**.

### 9.1 `tests/Feature/AntiCheat/PauseResumeTest.php` (~12 test, ~55 assertion)

| Kasus | Ekspektasi |
|---|---|
| tab switch ke-3 (threshold 3) | `status='paused'`, `paused_at` terisi, `blocked_incident_id` terisi, user `is_login_blocked=true` |
| timer beku saat paused | `getTimeRemaining()` sama pada t=0 dan t=+60 detik (freeze) |
| `getTimeRemaining()` tidak menghitung `paused_seconds` dua kali | attempt dengan `paused_seconds=120` → sisa = durasi − (elapsed − 120) |
| `resumeFromPause()` | `paused_seconds` bertambah sebesar durasi pause, `resume_count=1`, `status='in_progress'`, `paused_at=null` |
| counter pemicu di-reset saat resume | `tab_switches=0`, `pre_resume_counters` tersimpan di incident `details` |
| resume tanpa pause | return `false`, tidak ada perubahan |
| resume attempt `submitted` | return `false` |
| `saveAnswer()` saat paused | HTTP 423, `paused=true`, jawaban tidak tersimpan |
| `submit()` saat paused | redirect back + error, status tetap `paused` |
| `take()` saat paused | redirect ke `siswa.exams.blocked` (bukan review) |
| `hasTimeExpired()` saat paused & sisa 0 | `false` |
| `time_spent` setelah submit pasca-resume | = durasi aktif (elapsed − paused_seconds) |

### 9.2 `tests/Feature/AntiCheat/AutoBlockTest.php` (~12 test, ~50 assertion)

| Kasus | Ekspektasi |
|---|---|
| tab switch threshold, `anti_cheat_auto_block=false` | tetap pause + block (berat mengabaikan setting) |
| key block threshold, `anti_cheat_auto_block=false` | **tidak** block, incident `reviewing`, attempt tetap `in_progress` |
| key block threshold, `anti_cheat_auto_block=true` | **juga** `reviewing` (ringan mengabaikan setting — §2.5) |
| fullscreen exit threshold | tidak pause, tidak submit, incident `fullscreen_exit_warning` |
| key block di bawah threshold | hanya counter, tidak ada incident |
| key block kelipatan threshold (10×, threshold 5) | dua incident `key_block_warning` |
| incident `blocked` ⇒ `blocked_at` & `auto_unblock_at` tidak null | konsisten |
| incident `blocked` ⇒ `paused_at` terisi; incident `reviewing` ⇒ `paused_at` null | konsisten |
| `notifyStakeholders()` dipanggil sekali per pause | `Notification::fake()` + assertSentTo admin & instruktur, `assertCount(1)` |
| deteksi guest (`autosubmit=1`) | incident `user_id=null`, `status=reviewing`, attempt final `submitted` (bukan `paused`) |
| guest (`autosubmit=0`) | attempt tetap `paused`, `blocked_incident_id` terisi |
| `blocked_incident_id` menunjuk incident pemicu | FK valid |

### 9.3 `tests/Feature/AntiCheat/ThresholdConsistencyTest.php` (~8 test, ~35 assertion)

| Kasus | Ekspektasi |
|---|---|
| `AntiCheatPolicy::thresholds($exam)` == `$attempt->effectiveThreshold()` (data provider 6 tipe) | nilai identik |
| exam `max_tab_switches=1` | efektif 3 (floor) |
| exam `max_tab_switches=7` | efektif 7 |
| exam `max_multiple_screens` null + setting 2 | efektif 2 |
| setting `max_inactivity_triggers=5` | efektif 5 |
| siswa vs guest: tab switch ke-3 | keduanya trigger (tidak ada perbedaan floor) |
| siswa vs guest: tab switch ke-2 (threshold 3) | keduanya **tidak** trigger |
| tipe tak dikenal | efektif `PHP_INT_MAX` (tidak pernah trigger) |

### 9.4 `tests/Feature/AntiCheat/AutoUnblockResumeTest.php` (~8 test, ~32 assertion)

| Kasus | Ekspektasi |
|---|---|
| incident `blocked` lewat `auto_unblock_at` | user unblocked + attempt resume |
| incident `reviewing` lewat `auto_unblock_at` | ikut diproses & attempt resume |
| `--dry-run` | tidak ada perubahan, output tabel memuat Attempt ID |
| fallback `--days=7` | incident tanpa `auto_unblock_at` diproses |
| incident belum kedaluwarsa | tidak disentuh |
| attempt sudah `submitted` | tidak crash, tidak resume |
| `paused_seconds` bertambah sesuai durasi | benar |
| attempt sudah `in_progress` (bukan paused) | tidak dipanggil `resumeFromPause()`, tidak ada perubahan `paused_seconds`/`resume_count` |

### 9.5 `tests/Feature/Admin/ExamAntiCheatFormTest.php` (~8 test, ~35 assertion)

| Kasus | Ekspektasi |
|---|---|
| admin `store()` dengan `max_multiple_screens=4` | tersimpan 4 |
| admin `update()` mengubah `max_multiple_screens` | terupdate |
| `detect_multiple_screens=false` + `max_multiple_screens=9` | direset ke 2 |
| validasi `max_multiple_screens=1` | 422 |
| guru `store()`/`update()` idem | tersimpan |
| halaman create guru memuat `data-anti-cheat-input="max_multiple_screens"` | assertSee |
| halaman create memuat teks `ujian dijeda` | assertSee |
| halaman show memuat 6 label aturan | assertSee masing-masing |

### 9.6 `tests/Feature/AntiCheat/GuestViolationTest.php` (~10 test, ~40 assertion)

| Kasus | Ekspektasi |
|---|---|
| POST violation `type=tab_switch` token valid | 200 + `count`/`threshold` |
| token salah | 403 |
| attempt bukan guest | 400 |
| `type=window_blur` / `multiple_screen` / `inactivity` / `key_block` | diterima (sebelumnya 422) |
| threshold tab switch 3 | trigger pada ke-3 (sama dengan siswa) |
| auto-submit guest | `status='submitted'`, `auto_submitted_reason='violation:tab_switch_threshold'` |
| incident guest `user_id` null, `status=reviewing` | terbuat |
| route `guest.exams.time-remaining` | 200, payload `paused` |
| view guest take tidak memuat `/siswa/attempts` | assertDontSee |
| rate limit 121 request | 429 |

Jalankan: `php artisan test --filter=AntiCheat` dan `php artisan test` penuh.

---

## 10. Rencana Eksekusi Bertahap (Urutan Commit)

Setiap commit **wajib** lolos `php artisan test` (0 failure) sebelum lanjut. Jangan gabungkan migrasi dengan UI.

| Commit | Isi | Verifikasi |
|---|---|---|
| **C1** — Skema & data | 3 migrasi (§3) + `AntiCheatSettingSeeder` + registrasi di [`DatabaseSeeder.php:17`](database/seeders/DatabaseSeeder.php:17) + `$fillable`/`$casts` di `Exam` & `CheatingIncident` | `php artisan migrate --pretend` → `php artisan migrate` → `php artisan migrate:rollback --step=3` → `php artisan migrate` (uji `up`/`down`) |
| **C2** — Domain logic | `App\Support\AntiCheatPolicy`, `ExamAttempt` (`isPaused`, `effectiveThreshold`, `recordViolation`, `getTimeRemaining`, `hasTimeExpired`, `isTimeUp`, `pauseForCheating`, `resumeFromPause`, `applyHeavyViolation`, `pauseAndSubmitGuest`, `submitAsAuto`, `blockedIncident`, badge) | Test baru `ThresholdConsistencyTest`, `PauseResumeTest` |
| **C3** — Controller, middleware, route | `ExamAttemptController` (`take`, `saveAnswer`, `submit`, `getTimeRemaining`, 6 tracking, `blocked`, `resume`), `GuestExamController` (`logViolation`, `getTimeRemaining`), `EnsureUserNotBlocked`, `Admin\CheatingIncidentController` (`resolve`, `bulkResolve`, `resumeAttempt`), `AutoUnblockUsers`, route baru (2 grup + guest + admin) | `AutoBlockTest`, `AutoUnblockResumeTest`, `GuestViolationTest`; `ExamAttemptBugFixesTest` & `ExamCapacityRateLimitTest` tetap hijau |
| **C4** — Form & panel info | `AntiCheatPolicy` disuntik ke 8 method controller exam; input `max_multiple_screens` di 4 form; atribut `data-anti-cheat-input`; komponen `x-anti-cheat-info`; perluasan show page | `ExamAntiCheatFormTest`, `ExamUpdateTest` hijau |
| **C5** — UI take/blocked/admin/guest | `siswa/exams/take.blade.php`, `siswa/exams/blocked.blade.php`, `admin/cheating-incidents/*`, `guest/exams/take.blade.php` (+ `paused.blade.php`), penyesuaian view hasil attempt (`paused` badge) | Manual smoke + `--filter=AntiCheat` penuh |
| **C6** — Hardening | Review N+1 (`with('examAttempt')`), index DB, dokumentasi README/docs, hapus kode mati (`blockUserForCheating` bila tak terpakai → beri `@deprecated`), full suite | `php artisan test` (target ≥ 606 test), `./vendor/bin/pint --test` |

---

## 11. Risiko & Mitigasi

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Attempt lama tanpa `paused_seconds` | `null` → error aritmetika | Kolom `default 0` + cast `integer` + `max(0, (int) $this->paused_seconds)` di semua perhitungan |
| Guru menyetel threshold < 5 (kini berlaku) | Ujian lebih cepat pause dari ekspektasi guru | (a) Panel info menampilkan ambang **efektif** dan peringatan bila nilai < floor; (b) `min:1` tetap diterima tetapi di-clamp; (c) catat `settings` nilai lama di changelog rilis |
| Guest tanpa akun | Tidak bisa `blockLogin()` | `pauseAndSubmitGuest()`: pause + auto-submit + incident `reviewing` dengan `user_id=null` |
| `violations` JSON lama (key `time` vs `timestamp`) | Parse error pada log lama | `isDuplicateFocusViolation()` sudah mem-parse defensif ([`ExamAttempt.php:553`](app/Models/ExamAttempt.php:553)); jangan mengubah skema JSON lama, hanya **append**. Untuk event baru gunakan key `timestamp` |
| `EnsureUserNotBlocked` global | Guru/admin dengan attempt paused bisa terkurung | Batasi redirect ke role `siswa`/`mahasiswa`; route blocked di-whitelist via `routeIs()`; endpoint JSON balas 423 bukan redirect |
| Perubahan enum `status` di MySQL | Data lama hilang bila ALTER salah | Prepend `'paused'` ke tipe yang dibaca dari `SHOW COLUMNS`; `down()` menormalkan baris paused ke `in_progress`; uji migrate/rollback di salinan DB |
| Non-atomic pause (race dua request) | Satu request pause, satu submit | `pauseForCheating()` memakai `UPDATE ... WHERE status='in_progress'`; `resumeFromPause()` memakai `lockForUpdate()` |
| Guest view masih memanggil endpoint siswa | 302/419, timer macet | Assert `assertDontSee('/siswa/attempts')` di `GuestViolationTest` |
| Rate limit 120/menit per endpoint | Endpoint violation tunggal guest menampung semua tipe → bisa 429 saat banyak pelanggaran | Semua tipe guest lewat satu endpoint; naikkan limiter ke 240/menit khusus guest, atau kirim `type` berurutan dengan debounce klien (1500 ms) |
| Duplikasi logika JS vs PHP | Panel info menampilkan angka berbeda dari server | `defaults` dikirim server; komentar `MIRROR`; test `ThresholdConsistencyTest` + assert `assertSee((string) $threshold)` |
| `AutoUnblockUsers` me-resume attempt yang sudah dinilai | Data tidak konsisten | Filter `whereIn('status', ['in_progress','paused'])` sebelum resume |
| Attempt paused tidak pernah di-resume | Siswa tertahan | Tombol `Unblock & Resume` di admin; `auto_unblock_at` diisi default `now()->addDays(7)` saat incident dibuat (tambahkan di `recordCheatingIncident()`) — **wajib** |

---

## 12. Checklist Verifikasi Pasca-Deploy

### 12.1 Pra-deploy (staging)

```bash
php artisan migrate --pretend          # pastikan hanya 3 migrasi baru
php artisan migrate
php artisan db:seed --class=AntiCheatSettingSeeder
php artisan test --filter=AntiCheat
php artisan test
```

### 12.2 Query SQL verifikasi

```sql
-- 1. Kolom baru ada
SHOW COLUMNS FROM exam_attempts LIKE 'paused%';
SHOW COLUMNS FROM exam_attempts LIKE 'blocked_incident_id';
SHOW COLUMNS FROM exam_attempts LIKE 'resume_count';
SHOW COLUMNS FROM exam_attempts LIKE 'auto_submitted_reason';
SHOW COLUMNS FROM exams LIKE 'max_multiple_screens';
SHOW COLUMNS FROM cheating_incidents LIKE 'resumed%';

-- 2. Enum status memuat 'paused'
SHOW COLUMNS FROM exam_attempts LIKE 'status';

-- 3. Setting global lengkap (harus 9 baris)
SELECT `key`, `value` FROM settings WHERE `group` = 'anti_cheat' ORDER BY `key`;

-- 4. Tidak ada attempt paused yatim (tanpa incident)
SELECT a.id, a.user_id, a.paused_at
FROM exam_attempts a
LEFT JOIN cheating_incidents i ON i.id = a.blocked_incident_id
WHERE a.status = 'paused' AND i.id IS NULL;

-- 5. Konsistensi paused_seconds (tidak negatif)
SELECT COUNT(*) FROM exam_attempts WHERE paused_seconds < 0;

-- 6. Insiden blocked harus punya blocked_at
SELECT COUNT(*) FROM cheating_incidents WHERE status='blocked' AND blocked_at IS NULL;

-- 7. Tidak ada counter melampaui threshold ganda pada satu attempt paused
SELECT a.id, a.tab_switches, e.max_tab_switches
FROM exam_attempts a JOIN exams e ON e.id = a.exam_id
WHERE a.status='paused' AND a.tab_switches < 3;
```

### 12.3 Langkah manual production

1. **Siswa — jalur pause/resume**
   - Masuk sebagai siswa pada ujian dengan `detect_tab_switch=true`, `max_tab_switches=3`.
   - Pindah tab 3× (jeda >2 detik antar pindah).
   - Verifikasi: muncul halaman **Ujian Dijeda**, timer membeku (catat nilai, tunggu 30 detik, muat ulang → nilai sama).
   - Login sebagai admin → menu **Cheating Incidents** → buka insiden → cek `Attempt status = Dijeda`, `Paused at` terisi.
   - Klik **Unblock & Resume Ujian** → verifikasi flash `... Ujian dilanjutkan dengan sisa waktu terkunci.`
   - Kembali ke siswa → muat ulang halaman ujian → ujian berlanjut dengan sisa waktu yang sama (bukan berkurang 30 detik).
   - Jawab soal lalu submit → cek `time_spent` di DB **tidak** termasuk durasi pause.

2. **Tidak kehilangan jawaban**: sebelum pause, jawab 2 soal; setelah resume, kedua jawaban masih tersimpan (query `answers`).

3. **Pelanggaran ringan**: tekan `Ctrl+C`/klik kanan 5× → hanya banner peringatan `5/5`, ujian tetap berjalan, tidak ada incident `blocked`.

4. **Guest**: buka `/exam`, mulai ujian guest, pindah tab 3× → respons 200 dengan `action=paused|submitted`, attempt `submitted` dengan `auto_submitted_reason='violation:tab_switch_threshold'`. Pastikan Network tab **tidak** memanggil `/siswa/attempts/...` (cek URL = `/exam/attempt/{id}/violation`).

5. **Panel info guru**: buka form create ujian → ubah `max_tab_switches` dari 3 ke 6 → panel langsung berubah `6×`; centang/lepas `detect_window_blur` → badge Aktif/Nonaktif berubah. Simpan → halaman show menampilkan 6 aturan lengkap.

6. **Auto-unblock terjadwal**:
   ```bash
   php artisan cheating:auto-unblock --dry-run
   php artisan cheating:auto-unblock
   ```
   Verifikasi attempt terkait berstatus `in_progress` dan `resume_count` bertambah.

7. **Blokir non-ujian tetap logout**: buat incident manual tanpa attempt paused → login user tersebut → harus logout seperti perilaku lama.

8. **Monitoring log**: `tail -f storage/logs/laravel.log | grep anti_cheat` → pastikan event `anti_cheat.paused` muncul dengan `attempt_id` & `incident_id`.

---

## Lampiran A — Peta Referensi Kode Kunci

| Komponen | Lokasi |
|---|---|
| Kolom anti-cheat exams (awal) | [`create_exams_table.php:35`](database/migrations/2025_10_21_120739_create_exams_table.php:35) |
| Kolom anti-cheat exams (lanjutan) | [`add_extended_anti_cheat...:20`](database/migrations/2026_06_07_232937_add_extended_anti_cheat_to_exams_and_attempts_tables.php:20) |
| Struct exam_attempts | [`create_exam_attempts_table.php:30`](database/migrations/2025_10_21_120742_create_exam_attempts_table.php:30) |
| Struct cheating_incidents | [`create_cheating_incidents_table.php:14`](database/migrations/2025_11_14_160000_create_cheating_incidents_table.php:14) |
| Anti-cheat model | [`ExamAttempt.php:480`](app/Models/ExamAttempt.php:480) – [`:830`](app/Models/ExamAttempt.php:830) |
| Timer model | [`ExamAttempt.php:974`](app/Models/ExamAttempt.php:974) |
| Controller siswa | [`ExamAttemptController.php:78`](app/Http/Controllers/ExamAttemptController.php:78) |
| Controller guest | [`GuestExamController.php:362`](app/Http/Controllers/GuestExamController.php:362) |
| Middleware blokir | [`EnsureUserNotBlocked.php:17`](app/Http/Middleware/EnsureUserNotBlocked.php:17) |
| Registrasi middleware | [`bootstrap/app.php:77`](bootstrap/app.php:77) |
| Resolve incident | [`CheatingIncidentController.php:79`](app/Http/Controllers/Admin/CheatingIncidentController.php:79) |
| Auto unblock | [`AutoUnblockUsers.php:18`](app/Console/Commands/AutoUnblockUsers.php:18) |
| Jadwal perintah | [`routes/console.php:30`](routes/console.php:30) |
| Seeder setting | [`SettingSeeder.php:15`](database/seeders/SettingSeeder.php:15) |
| Rate limiter | [`AppServiceProvider.php:240`](app/Providers/AppServiceProvider.php:240) |
| Form guru create | [`guru/exams/create.blade.php:191`](resources/views/guru/exams/create.blade.php:191) |
| Form guru edit | [`guru/exams/edit.blade.php:196`](resources/views/guru/exams/edit.blade.php:196) |
| Form admin create | [`admin/exams/create.blade.php:179`](resources/views/admin/exams/create.blade.php:179) |
| Form admin edit | [`admin/exams/edit.blade.php:173`](resources/views/admin/exams/edit.blade.php:173) |
| Show guru | [`guru/exams/show.blade.php:172`](resources/views/guru/exams/show.blade.php:172) |
| Show admin | [`admin/exams/show.blade.php:281`](resources/views/admin/exams/show.blade.php:281) |
| Take siswa | [`siswa/exams/take.blade.php:527`](resources/views/siswa/exams/take.blade.php:527) |
| Take guest | [`guest/exams/take.blade.php:293`](resources/views/guest/exams/take.blade.php:293) |
| Route siswa/mahasiswa | [`routes/web.php:470`](routes/web.php:470), [`routes/web.php:547`](routes/web.php:547) |
| Route guest | [`routes/web.php:20`](routes/web.php:20) |
| Route admin insiden | [`routes/web.php:101`](routes/web.php:101) |
