# Spesifikasi Teknis — Export Hasil Ujian (Excel)

| Item | Nilai |
|---|---|
| Status | Proposal, menunggu persetujuan |
| Cakupan | File Excel export hasil ujian saja (tabel web **tidak** berubah) |
| Controller target | [`app/Http/Controllers/Guru/ReportController.php:205`](app/Http/Controllers/Guru/ReportController.php:205) |
| Presenter target | [`app/Exports/GradesExport.php:12`](app/Exports/GradesExport.php:12) |
| Skema target | tabel `school_classes` ([`database/migrations/2026_02_06_000001_create_school_classes_table.php:15`](database/migrations/2026_02_06_000001_create_school_classes_table.php:15)) |

---

## 1. Ringkasan & Tujuan

Export Excel hasil ujian saat ini hanya "membuang" isi tabel apa adanya: satu baris per attempt, urut nama A-Z, tanpa kolom jurusan, tanpa AutoFilter, dan tanpa jaminan bahwa nilai yang terlihat adalah nilai terbaik. Permintaan klien adalah menjadikan file Excel sebagai *laporan siap-pakai* yang langsung bisa di-sort/filter di Excel (setara fitur **Data → Sort & Filter**), dengan satu baris per siswa berisi **nilai terbaik dari maksimal 3 percobaan**, urut **Kelas A-Z lalu Nama A-Z**, serta memuat kolom **Kelas** dan **Jurusan**.

Empat kebutuhan user yang harus dipenuhi:

1. **Nilai terbaik** — per siswa diambil skor tertinggi dari maksimal 3 percobaan terakhir; attempt ke-4 dan seterusnya diabaikan.
2. **Urutan** — Kelas A-Z sebagai kunci pertama, Nama A-Z sebagai kunci kedua.
3. **AutoFilter** — baris header memiliki AutoFilter Excel sehingga klien bisa langsung Sort & Filter.
4. **Kolom Kelas & Jurusan** — kolom Kelas sudah ada; kolom Jurusan belum ada di skema sehingga harus ditambahkan.

Di luar cakupan (eksplisit): perilaku tabel web hasil ujian, JS filter web, dan export PDF **tidak diubah**.

---

## 2. Keputusan Desain

| Kode | Keputusan | Alasan singkat |
|---|---|---|
| A | Tambah kolom `major` di tabel `school_classes` (migrasi + form create/edit kelas + import kelas bila ada) | Jurusan adalah atribut kelas, bukan atribut siswa. Menyimpannya di `users` akan menduplikasi data dan menyulitkan perubahan massal per kelas. |
| B | Urutan **Kelas A-Z → Nama A-Z** | Sesuai permintaan klien: rekap per kelas dulu (guru membaca per rombel), lalu nama di dalam kelas. |
| C | Perubahan **hanya** untuk file Excel; tabel web tetap seperti sekarang | Risiko regresi pada tabel web (filter, sorting, pagination, test web) jauh lebih besar daripada manfaatnya. Tabel web sudah punya kontrol filter sendiri. |

Konsekuensi langsung dari keputusan C:

- Aturan *best-of-3* diimplementasikan pada **jalur export Excel saja**, bukan di scope [`filterResults`](app/Models/ExamAttempt.php:246) (yang dipakai tabel web).
- Static method `gradeExportAttempts()` ([`app/Http/Controllers/Guru/ReportController.php:233`](app/Http/Controllers/Guru/ReportController.php:233)) yang juga dipakai PDF **tidak diubah**; dibuat method baru khusus Excel.
- Perubahan UI dibatasi pada label + teks bantuan di sekitar tombol export.

---

## 3. Perubahan Skema Database

### 3.1 Migrasi baru

Nama file (persis):

```
database/migrations/2026_12_04_000001_add_major_to_school_classes_table.php
```

Isi yang diusulkan:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('school_classes')) {
            return;
        }

        if (Schema::hasColumn('school_classes', 'major')) {
            return;
        }

        Schema::table('school_classes', function (Blueprint $table) {
            // Nullable: data lama tidak punya jurusan; kolom wajib akan
            // memaksa backfill manual sebelum migrasi bisa jalan.
            $table->string('major', 100)->nullable()->after('name')->index();
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('school_classes') || !Schema::hasColumn('school_classes', 'major')) {
            return;
        }

        Schema::table('school_classes', function (Blueprint $table) {
            $table->dropIndex(['major']);
            $table->dropColumn('major');
        });
    }
};
```

Catatan teknis:

- **Panjang 100** cukup untuk nama jurusan ("Teknik Informatika", "Akuntansi dan Keuangan Lembaga"). Kolom asli `name` bertipe 255, tapi tidak perlu sepanjang itu.
- **Index** dipasang karena kolom ini kandidat filter di masa depan (dan murah, ~puluhan baris data). Jika ingin meminimalkan diff migration, index boleh dilewati — drop index di `down()` juga harus disesuaikan.
- Pola `hasTable`/`hasColumn` mengikuti gaya migrasi yang ada di repo (idempoten, aman untuk re-run).
- `education_level` di DB ternyata bertipe `string` nullable, **bukan** enum ([`database/migrations/2026_02_06_000001_create_school_classes_table.php:18`](database/migrations/2026_02_06_000001_create_school_classes_table.php:18)); jadi tidak ada enum yang perlu diubah.

### 3.2 Backfill strategy

Rekomendasi: **nullable tanpa backfill wajib**. Alasan:

- Form kelas memungkinkan pengisian manual per kelas (jumlah kelas biasanya kecil).
- Backfill otomatis dari `name` berisiko salah tebak (mis. "XII IPA 1" → "IPA"? "Kelas 10-A" → apa?).
- Export menampilkan `-` bila `major` kosong, sehingga tidak ada data invalid.

Opsi tambahan (tidak wajib, terpisah dari migrasi): seeder/artisan command `classes:backfill-major` yang memetakan kata kunci pada `name` (IPA/IPS/Bahasa/TKJ/TJKT/AKL/OTKP → jurusan). Jika dipilih, harus **idempoten** (`whereNull('major')` + `update`) dan tidak dijalankan otomatis oleh `deploy.sh`.

### 3.3 Dampak kode

| Berkas | Perubahan |
|---|---|
| [`app/Models/SchoolClass.php:12`](app/Models/SchoolClass.php:12) | Tambah `'major'` di `$fillable`. Tidak perlu cast (string). |
| [`app/Http/Controllers/Admin/SchoolClassController.php:35`](app/Http/Controllers/Admin/SchoolClassController.php:35) | `store()`: tambah rule `'major' => ['nullable','string','max:100']` dan masukkan ke `create()`. |
| [`app/Http/Controllers/Admin/SchoolClassController.php:106`](app/Http/Controllers/Admin/SchoolClassController.php:106) | `update()`: rule sama; `'major' => $validated['major'] ?? null` di `update()`. |
| [`resources/views/admin/classes/create.blade.php:22`](resources/views/admin/classes/create.blade.php:22) | Tambah field input `major` (opsional) di bawah field `name`, pola markup sama dengan field `name`. |
| [`resources/views/admin/classes/edit.blade.php:36`](resources/views/admin/classes/edit.blade.php:36) | Field sama dengan `old('major', $class->major)`. |
| [`app/Exports/GradesExport.php:70`](app/Exports/GradesExport.php:70) | Sumber nilai kolom Jurusan: `optional($attempt->user->schoolClass)->major`. |

Contoh blok form (create; di edit gunakan `old('major', $class->major)`):

```blade
<div class="mb-6">
    <label for="major" class="block text-sm font-semibold text-gray-700 mb-2">
        <i class="fas fa-bookmark text-gray-400 mr-1"></i>{{ __('Jurusan / Major') }}
    </label>
    <input type="text" name="major" id="major" value="{{ old('major') }}" maxlength="100"
        placeholder="{{ __('Contoh: IPA, Teknik Komputer dan Jaringan') }}"
        class="block w-full px-4 py-2.5 rounded-lg border border-gray-300 shadow-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-500 focus:ring-opacity-50 transition-all duration-150 @error('major') border-red-500 @enderror">
    <p class="mt-1 text-xs text-gray-500">{{ __('Opsional. Dipakai sebagai kolom Jurusan pada export Excel hasil ujian.') }}</p>
    @error('major')
        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
    @enderror
</div>
```

### 3.4 Import kelas

Hasil verifikasi: **tidak ada import kelas** di repo. Isi `app/Imports/` hanya `QuestionBankImport.php` dan `UsersImport.php`; `UsersImport` hanya *me-resolve* nama kelas yang sudah ada ([`app/Imports/UsersImport.php:5`](app/Imports/UsersImport.php:5)) dan tidak membuat/mengubah kelas.

Konsekuensi:

- Tidak ada header kolom `major` yang perlu ditambahkan ke import kelas — cukup form create/edit manual.
- Opsional (di luar cakupan minimal): `UsersImport` boleh diperluas agar membuat kelas baru dengan `major` bila ada kolom `major` pada file; **jangan** dilakukan di iterasi ini agar tidak memperbesar risiko.

---

## 4. Aturan Nilai Terbaik dari Maksimal 3 Percobaan

### 4.1 Definisi

Untuk satu `exam_id`, per **peserta**:

1. **Partisi peserta**: `user_id` untuk siswa terdaftar; `guest_email` untuk guest (`user_id` NULL). Bila `guest_email` NULL, gunakan `id` attempt sebagai partisi agar tidak tercampur.
2. **Populasi attempt yang dihitung**: `status IN ('submitted','graded')`. `in_progress` dan `paused` diabaikan.
3. **Seleksi 3 attempt**: ambil maksimal **3 attempt terakhir** berdasarkan `created_at DESC` dengan tie-break `id DESC` (semantik "percobaan ke-1..3" = 3 percobaan paling akhir yang dikerjakan).
4. **Pemenang**: dari ≤3 attempt tersebut pilih `score` tertinggi. Tie-break skor sama → **`submitted_at` paling awal**; jika `submitted_at` juga sama/NULL → `id` terkecil. Alasan pemilihan `submitted_at` paling awal: siswa yang butuh percobaan tambahan dianggap "lebih baik" bila sudah mencapai skor itu lebih cepat; `id` terkecil juga membuat hasil **deterministik** dan mudah diuji.
5. **Kolom `Percobaan Ke-`**: jumlah attempt yang masuk window (1..3) untuk peserta tersebut, bukan nomor attempt global.
6. **Siswa tanpa attempt**: tetap muncul satu baris dengan `status = unattempted`, `Nilai = -`, `Keterangan = -`, `Percobaan Ke- = -` (perilaku sekarang dipertahankan, lihat [`app/Http/Controllers/Guru/ReportController.php:271`](app/Http/Controllers/Guru/ReportController.php:271)).
7. **Nilai `score` NULL** (mis. esai belum dinilai) diurutkan paling akhir dalam pemilihan pemenang (`(score IS NULL) ASC`), sehingga attempt ber-nilai menang.

Aturan ini **hanya** berlaku di jalur export Excel. Tabel web tetap memakai `filterResults` ([`app/Models/ExamAttempt.php:246`](app/Models/ExamAttempt.php:246)).

### 4.2 Implementasi utama — window function MySQL 8

SQL contoh lengkap (dipanggil via `DB::select`):

```sql
WITH normalized AS (
    SELECT
        ea.id,
        ea.user_id,
        ea.guest_email,
        ea.score,
        ea.submitted_at,
        ea.created_at,
        -- kunci partisi: user terdaftar / guest email / fallback id
        COALESCE(
            CAST(ea.user_id AS CHAR),
            ea.guest_email,
            CONCAT('#guest-', ea.id)
        ) AS participant_key
    FROM exam_attempts ea
    WHERE ea.exam_id = :exam_id
      AND ea.status IN ('submitted', 'graded')
),
last3_ranked AS (
    SELECT
        n.*,
        ROW_NUMBER() OVER (
            PARTITION BY n.participant_key
            ORDER BY n.created_at DESC, n.id DESC
        ) AS recency_rank
    FROM normalized n
),
window3 AS (
    SELECT
        l.*,
        COUNT(*) OVER (PARTITION BY l.participant_key) AS attempts_counted
    FROM last3_ranked l
    WHERE l.recency_rank <= 3
),
winner AS (
    SELECT
        w.*,
        ROW_NUMBER() OVER (
            PARTITION BY w.participant_key
            ORDER BY (w.score IS NULL) ASC, w.score DESC, w.submitted_at ASC, w.id ASC
        ) AS best_rank
    FROM window3 w
)
SELECT id, user_id, guest_email, score, attempts_counted
FROM winner
WHERE best_rank = 1;
```

Poin desain penting:

- `best_rank` memilih **satu row utuh**, sehingga `total_points_earned`, `total_points_possible`, `passed`, dan `submitted_at` yang diexport konsisten dengan attempt pemenang (tidak campur dengan attempt lain).
- `attempts_counted` dihitung **setelah** filter `recency_rank <= 3`, jadi nilainya selalu 1..3.
- `ORDER BY (w.score IS NULL) ASC, w.score DESC` menangani `score` NULL tanpa `NULLS LAST` (tidak didukung MySQL 5.7 dan mengganggu portabilitas).

### 4.3 Strategi integrasi di Laravel

Rekomendasi: **hybrid** — window function hanya untuk mendapatkan `id` pemenang + `attempts_counted`, lalu hydrate Eloquent untuk relasi dan sorting akhir.

```php
$rows = DB::select($sql, ['exam_id' => $exam->id]);

$ids = collect($rows)->pluck('id')->all();
$counts = collect($rows)->pluck('attempts_counted', 'id'); // [attemptId => n]

$attempts = $exam->attempts()
    ->with(['user.schoolClass', 'exam'])
    ->whereIn('id', $ids)
    ->get()
    ->each(fn ($a) => $a->setAttribute('attempts_counted', (int) $counts[$a->id]));
```

Alasan: menghindari `hydrate()` manual yang rapuh untuk relasi `user.schoolClass`, dan menghindari pengulangan logika eager-load. Filter tampilan (name, min_score, result, from/to, class_id) **diterapkan setelah** pemilihan pemenang untuk `name`/`result`/`min_score`/`max_score`/tanggal — karena filter tersebut bersifat *presentational*; sedangkan `class_id` **wajib** ikut ke SQL window (lihat 7.3) agar siswa kelas lain tidak "mencuri" jatah 3 attempt (tidak relevan karena partisi per user, namun penting untuk mengurangi baris yang diproses) dan agar audiens export konsisten.

### 4.4 Alternatif (tanpa window function) & trade-off

**Alternatif 1 — subquery korelatif `COUNT` ("3 attempt terakhir")**

```sql
SELECT ea.id, ea.user_id, ea.guest_email,
       (SELECT COUNT(*) FROM exam_attempts e2
         WHERE e2.exam_id = ea.exam_id
           AND e2.status IN ('submitted','graded')
           AND e2.user_id <=> ea.user_id
           AND (ea.user_id IS NOT NULL OR e2.guest_email <=> ea.guest_email)
           AND (e2.created_at > ea.created_at
                OR (e2.created_at = ea.created_at AND e2.id > ea.id))
       ) AS newer_count
FROM exam_attempts ea
WHERE ea.exam_id = :exam_id
  AND ea.status IN ('submitted','graded');
-- pemenang: ambil newer_count < 3, lalu di PHP groupBy participant & max(score)
```

Trade-off: portabel ke MySQL 5.7 / MariaDB lama, tetapi **O(n²)** dan memindahkan sebagian logika ke PHP. Cocok hanya karena jumlah attempt per ujian relatif kecil (ratusan).

**Alternatif 2 — fallback PHP penuh (paling aman untuk DB lama)**

```php
$all = $exam->attempts()
    ->with(['user.schoolClass', 'exam'])
    ->whereIn('status', ['submitted', 'graded'])
    ->get();

$winners = $all->groupBy(fn ($a) => $a->user_id ? 'u:' . $a->user_id : 'g:' . $a->guest_email)
    ->map(function ($group) {
        $window = $group->sortByDesc(fn ($a) => [$a->created_at?->timestamp ?? 0, $a->id])->take(3);

        $best = $window->sortBy(fn ($a) => [
            $a->score === null ? 1 : 0,
            -1 * (float) $a->score,
            $a->submitted_at?->timestamp ?? PHP_INT_MAX,
            $a->id,
        ])->first();

        return $best?->setAttribute('attempts_counted', $window->count());
    })
    ->filter()
    ->values();
```

Rekomendasi akhir: **deteksi versi server** sekali di method export; MySQL >= 8 pakai window function, selain itu fallback PHP. Deteksi:

```php
$serverVersion = DB::selectOne('SELECT VERSION() AS v')->v;
$supportsWindow = version_compare(preg_replace('/[^0-9.].*$/', '', $serverVersion), '8.0.0', '>=');
```

**Catatan `filter=best` lama**: blok di [`app/Models/ExamAttempt.php:297`](app/Models/ExamAttempt.php:297) memakai `get()->groupBy('user_id')->sortByDesc('score')->first()` — in-memory, tanpa batas 3, dan tanpa nilai `attempts_counted`. Blok ini **tidak diganti** pada iterasi ini (karena tabel web memakainya). Jalur export Excel **wajib mengabaikannya**: bila `filter=best` dikirim dari UI, export Excel tetap memakai aturan best-of-3-nya sendiri, dan parameter `filter` dapat diabaikan/diabaikan secara eksplisit (didokumentasikan).

---

## 5. Aturan Urutan

### 5.1 Kunci urutan

```
1. Kelas          : COALESCE(school_classes.name, 'ZZZ') ASC   -- tanpa kelas di akhir
2. Nama peserta   : LOWER(COALESCE(users.name, exam_attempts.guest_name)) ASC
3. Tie-break      : id attempt ASC (deterministik, tidak terlihat user)
```

Kolom kelas diambil dari relasi user: `users.school_class_id → school_classes.id`. Guest selalu tanpa kelas (`-`) → otomatis berada di kelompok `ZZZ` bersama siswa tanpa kelas, lalu diurutkan menurut `guest_name`.

### 5.2 SQL contoh

```sql
SELECT ea.id,
       COALESCE(sc.name, 'ZZZ')                      AS sort_class,
       LOWER(COALESCE(u.name, ea.guest_name, ''))    AS sort_name
FROM exam_attempts ea
LEFT JOIN users u          ON u.id = ea.user_id
LEFT JOIN school_classes sc ON sc.id = u.school_class_id
WHERE ea.id IN (:winner_ids)
ORDER BY sort_class ASC, sort_name ASC, ea.id ASC;
```

### 5.3 Sorting koleksi final (termasuk baris unattempted)

Baris `unattempted` adalah objek sintetis (bukan row DB), sehingga penggabungan dan sorting akhir dilakukan di PHP. Gunakan dua comparator, bukan sentinel string, agar kelas yang benar-benar bernama "ZZZ" tidak salah tempat:

```php
$rows = $attempts
    ->sortBy([
        fn ($a) => $this->exportClassName($a) === null ? 1 : 0,
        fn ($a) => \Illuminate\Support\Str::lower($this->exportClassName($a) ?? ''),
        fn ($a) => \Illuminate\Support\Str::lower($this->exportStudentName($a)),
    ])
    ->values();
```

dengan helper:

```php
private function exportClassName($attempt): ?string
{
    if ($attempt->is_guest || !$attempt->user) {
        return null;
    }
    $name = optional($attempt->user->schoolClass)->name;
    return filled($name) ? trim($name) : null;
}

private function exportStudentName($attempt): string
{
    return (string) ($attempt->is_guest
        ? ($attempt->guest_name ?? '')
        : (optional($attempt->user)->name ?? ''));
}
```

Perilaku yang dipertahankan: baris tanpa attempt tetap ikut urutan yang sama (tidak lagi terpisah di akhir seperti perilaku lama yang hanya mengurutkan nama).

Catatan kompatibilitas: `Collection::sortBy()` dengan array comparator tersedia pada Laravel 8+; jika versi framework lebih lama, gunakan `sort()` dengan comparator manual `usort`.

---

## 6. Perubahan `GradesExport`

### 6.1 Posisi kolom final (14 kolom)

| Indeks array | Kolom huruf | Heading | Perubahan |
|---|---|---|---|
| 0 | A | `No` | tetap |
| 1 | B | `Nama Siswa` / `Nama Mahasiswa` | tetap (test parity bergantung) |
| 2 | C | `Email` | tetap |
| 3 | D | `Kelas` | tetap |
| 4 | E | `Ujian` | tetap |
| 5 | F | `Tanggal` | tetap |
| 6 | G | `Waktu Pengerjaan (menit)` | tetap |
| 7 | H | `Nilai (%)` | tetap string `number_format($score, 2)` |
| 8 | I | `Poin Diperoleh` | tetap |
| 9 | J | `Total Poin` | tetap |
| 10 | K | `Status` | tetap |
| 11 | L | `Keterangan` | tetap |
| 12 | M | **`Jurusan`** | **baru, di-append** |
| 13 | N | **`Percobaan Ke-`** | **baru, di-append** |

Kolom baru **wajib di-append di belakang**, bukan disisipkan setelah `Kelas`. Alasannya: test yang ada bergantung pada indeks numerik — `$row[7] === '0.00'` di [`tests/Feature/Guru/GradesExportOrderTest.php:140`](tests/Feature/Guru/GradesExportOrderTest.php:140) dan `headings[1]` di [`tests/Feature/Admin/ExamResultsViewParityTest.php:167`](tests/Feature/Admin/ExamResultsViewParityTest.php:167). Menyisipkan di tengah akan menggeser indeks dan memecahkan test tersebut tanpa nilai tambah. Konsekuensi kosmetik: `Jurusan` tampil di kolom M, bukan bersebelahan dengan `Kelas` — ini dapat dirapikan pada iterasi berikutnya **bersamaan** dengan memperbarui test indeks.

### 6.2 Kode lengkap yang diusulkan

```php
<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class GradesExport implements FromCollection, WithHeadings, WithMapping, WithStyles, WithTitle, WithEvents, WithColumnWidths
{
    protected $attempts;
    protected $course;
    protected $exam;

    private int $no = 0;

    public function __construct($attempts, $course, $exam = null)
    {
        $this->attempts = $attempts;
        $this->course = $course;
        $this->exam = $exam;
    }

    public function collection()
    {
        $this->no = 0;

        return $this->attempts;
    }

    public function headings(): array
    {
        return [
            'No',
            'Nama ' . (auth()->user()?->getStudentLabel() ?? 'Siswa'),
            'Email',
            'Kelas',
            'Ujian',
            'Tanggal',
            'Waktu Pengerjaan (menit)',
            'Nilai (%)',
            'Poin Diperoleh',
            'Total Poin',
            'Status',
            'Keterangan',
            // Kolom baru di-append agar indeks lama (row[7], headings[1]) tetap.
            'Jurusan',
            'Percobaan Ke-',
        ];
    }

    public function map($attempt): array
    {
        $this->no++;

        $studentName = $attempt->is_guest
            ? ($attempt->guest_name ?? 'Tamu')
            : optional($attempt->user)->name;

        $studentEmail = $attempt->is_guest
            ? ($attempt->guest_email ?? '-')
            : optional($attempt->user)->email;

        $className = $attempt->is_guest
            ? '-'
            : (optional(optional($attempt->user)->schoolClass)->name ?? '-');

        $majorName = $attempt->is_guest
            ? '-'
            : (optional(optional($attempt->user)->schoolClass)->major ?: '-');

        $attemptsCounted = $attempt->status === 'unattempted'
            ? null
            : (int) ($attempt->attempts_counted ?? 1);

        return [
            $this->no,
            $studentName ?? 'Tidak diketahui',
            $studentEmail ?? '-',
            $className,
            optional($attempt->exam)->title,
            $attempt->submitted_at ? $attempt->submitted_at->format('d/m/Y H:i') : '-',
            $attempt->time_spent ? round($attempt->time_spent / 60, 2) : '-',
            $attempt->score !== null ? number_format($attempt->score, 2) : '-',
            $attempt->total_points_earned ? number_format($attempt->total_points_earned, 2) : '-',
            $attempt->total_points_possible ? number_format($attempt->total_points_possible, 2) : '-',
            $attempt->status === 'graded'
                ? 'Selesai'
                : ($attempt->status === 'unattempted' ? 'Belum Mengerjakan' : 'Belum Dinilai'),
            $attempt->passed === true ? 'LULUS' : ($attempt->passed === false ? 'TIDAK LULUS' : '-'),
            $majorName,
            $attemptsCounted ?? '-',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => [
                'font' => ['bold' => true],
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'E2E8F0'],
                ],
            ],
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 6,
            'B' => 30,   // Nama
            'C' => 30,   // Email
            'D' => 18,   // Kelas
            'E' => 40,   // Ujian
            'F' => 18,   // Tanggal
            'G' => 22,   // Waktu
            'H' => 11,   // Nilai
            'I' => 15,   // Poin diperoleh
            'J' => 12,   // Total poin
            'K' => 16,   // Status
            'L' => 16,   // Keterangan
            'M' => 24,   // Jurusan
            'N' => 14,   // Percobaan ke-
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();

                $highestRow = max(1, $sheet->getHighestRow());
                $highestColumn = $sheet->getHighestColumn();

                // AutoFilter mencakup header + seluruh baris data.
                $sheet->setAutoFilter("A1:{$highestColumn}{$highestRow}");

                // Header tetap terlihat saat scroll.
                $sheet->freezePane('A2');
            },
        ];
    }

    public function title(): string
    {
        return $this->exam ? substr($this->exam->title, 0, 31) : substr($this->course->title, 0, 31);
    }
}
```

Catatan implementasi:

- `WithEvents` + `AfterSheet` dipilih karena `setAutoFilter` butuh range yang hanya diketahui setelah semua baris ditulis. Belum ada pemakaian `WithEvents`/`AfterSheet` di repo ini, jadi ini pola pertama — pastikan `maatwebsite/excel` 3.1.67 + `phpspreadsheet` 1.30.0 mendukung (`AfterSheet` tersedia sejak 3.x).
- AutoFilter pada file berisi **0 baris data** tetap valid (`A1:N1`) — tidak error, hanya filter tanpa isi.
- `WithColumnWidths` dipilih daripada `ShouldAutoSize` karena `ShouldAutoSize` memaksa pengukuran tiap sel (lambat untuk ribuan baris) dan AUTO width bisa berubah-ubah antar-Excel. Gunakan salah satu, **jangan keduanya**.
- **Jangan** mengubah `Nilai (%)` menjadi numeric cell. `(float) $attempt->score` akan mengubah output test `$row[7] === '0.00'` menjadi `0` (numeric) dan memecah test. Format angka tetap string `number_format($attempt->score, 2)`.
- `Percobaan Ke-` untuk baris `unattempted` → `-` (bukan `0`) agar konsisten dengan kolom lain yang kosong.

---

## 7. Perubahan Controller

### 7.1 Method baru khusus Excel

Tambahkan di [`app/Http/Controllers/Guru/ReportController.php`](app/Http/Controllers/Guru/ReportController.php) satu method private baru, dan ubah `exportGradesExcel()` agar memakainya:

```php
public function exportGradesExcel(Request $request, Exam $exam)
{
    abort_if(
        auth()->user()->role !== 'admin' && $exam->course->instructor_id !== auth()->id(),
        403,
        'Anda tidak memiliki akses ke ujian ini.'
    );

    $attempts = $this->gradeExportBestAttempts($request, $exam);

    $filename = sprintf(
        'nilai_%s_%s.xlsx',
        \Str::slug($exam->title),
        now()->format('Ymd_His')
    );

    return Excel::download(
        new \App\Exports\GradesExport($attempts, $exam->course, $exam),
        $filename
    );
}
```

Nama file **tidak diubah** (`nilai_{slug}_{Ymd_His}.xlsx`) karena dikunci test di [`tests/Feature/Guru/GradesExportOrderTest.php:75`](tests/Feature/Guru/GradesExportOrderTest.php:75).

Kerangka `gradeExportBestAttempts()`:

```php
/**
 * Koleksi export Excel: satu baris per peserta berisi attempt terbaik
 * dari maksimal 3 percobaan terakhir + urut Kelas A-Z lalu Nama A-Z.
 * Khusus Excel; PDF & tabel web memakai gradeExportAttempts().
 */
private function gradeExportBestAttempts(Request $request, Exam $exam)
{
    $filters = $request->validate([
        'name'      => ['nullable', 'string', 'max:100'],
        'min_score' => ['nullable', 'numeric', 'between:0,100'],
        'max_score' => ['nullable', 'numeric', 'gte:min_score'],
        'result'    => ['nullable', 'in:passed,failed,pending'],
        'from'      => ['nullable', 'date'],
        'to'        => ['nullable', 'date', 'after_or_equal:from'],
        'class_id'  => ['nullable', 'exists:school_classes,id'],
        'filter'    => ['nullable', 'in:all,best'], // diterima, tapi diabaikan (best-of-3 selalu dipakai)
    ]);

    $filters = array_filter($filters, fn ($v) => $v !== null && $v !== '');
    $classId = $filters['class_id'] ?? null;

    // 1) Pilih pemenang (best of last-3) via window function atau fallback PHP.
    $winnerRows = $this->resolveBestAttemptRows($exam, $classId);

    $counts = collect($winnerRows)->pluck('attempts_counted', 'id');

    $attempts = $exam->attempts()
        ->with(['user.schoolClass', 'exam'])
        ->whereIn('id', collect($winnerRows)->pluck('id')->all())
        ->get()
        ->each(fn ($a) => $a->setAttribute('attempts_counted', (int) $counts[$a->id]));

    // 2) Filter presentational (nama/rentang skor/hasil/tanggal) di level pemenang.
    $attempts = $attempts->filter(function ($a) use ($filters) {
        $name = \Illuminate\Support\Str::lower(
            $a->is_guest ? (string) $a->guest_name : (string) optional($a->user)->name
        );
        if (!empty($filters['name']) && !str_contains($name, \Illuminate\Support\Str::lower($filters['name']))) {
            return false;
        }
        if (isset($filters['min_score']) && (float) $a->score < (float) $filters['min_score']) return false;
        if (isset($filters['max_score']) && (float) $a->score > (float) $filters['max_score']) return false;
        if (($filters['result'] ?? null) === 'passed' && $a->passed !== true) return false;
        if (($filters['result'] ?? null) === 'failed' && $a->passed !== false) return false;
        if (($filters['result'] ?? null) === 'pending' && $a->passed !== null) return false;
        if (!empty($filters['from']) && optional($a->submitted_at)->lt($filters['from'] . ' 00:00:00')) return false;
        if (!empty($filters['to']) && optional($a->submitted_at)->gt($filters['to'] . ' 23:59:59')) return false;
        return true;
    })->values();

    // 3) Siswa tanpa attempt (Gap 6 diperbaiki: sumber ID = query bersih).
    $attemptedUserIds = $this->attemptedUserIdsForExport($exam, $classId);

    $unattemptedQuery = \App\Models\User::whereIn('role', ['siswa', 'mahasiswa'])
        ->whereHas('enrollments', fn ($q) => $q->where('course_id', $exam->course_id)->where('status', 'active'))
        ->whereNotIn('id', $attemptedUserIds);

    if ($classId) {
        $unattemptedQuery->where('school_class_id', $classId);
    }

    foreach ($unattemptedQuery->with('schoolClass:id,name,major')->get() as $student) {
        $row = new \App\Models\ExamAttempt(['status' => 'unattempted']);
        $row->setRelation('user', $student);
        $row->setRelation('exam', $exam);
        $attempts->push($row);
    }

    // 4) Urut Kelas A-Z lalu Nama A-Z (termasuk baris unattempted).
    return $attempts->sortBy([
        fn ($a) => $this->exportClassName($a) === null ? 1 : 0,
        fn ($a) => \Illuminate\Support\Str::lower($this->exportClassName($a) ?? ''),
        fn ($a) => \Illuminate\Support\Str::lower($this->exportStudentName($a)),
    ])->values();
}
```

Helper pelengkap:

```php
/** ID user yang sudah punya attempt valid (tanpa dipengaruhi filter tampilan). */
private function attemptedUserIdsForExport(Exam $exam, ?int $classId): array
{
    return $exam->attempts()
        ->whereIn('status', ['submitted', 'graded'])
        ->whereNotNull('user_id')
        ->when($classId, fn ($q) => $q->whereHas('user', fn ($u) => $u->where('school_class_id', $classId)))
        ->distinct()
        ->pluck('user_id')
        ->all();
}
```

### 7.2 `gradeExportAttempts()` lama tidak diubah

[`app/Http/Controllers/Guru/ReportController.php:233`](app/Http/Controllers/Guru/ReportController.php:233) tetap dipakai export PDF ([`app/Http/Controllers/Guru/ReportController.php:295`](app/Http/Controllers/Guru/ReportController.php:295)) dan tetap menjadi pembanding test parity. Tidak ada perubahan urutan/semantik di sana, sesuai keputusan C.

### 7.3 Gap 6 — duplikasi baris "Belum Mengerjakan"

Masalah saat ini: [`app/Http/Controllers/Guru/ReportController.php:257`](app/Http/Controllers/Guru/ReportController.php:257) mengambil `$attemptedUserIds` dari `$attempts` yang **sudah** difilter (`filterResults`), sehingga siswa yang punya attempt tapi tersaring oleh filter (mis. `min_score`) muncul **lagi** sebagai baris `Belum Mengerjakan`.

Perbaikan: `attemptedUserIdsForExport()` di atas memakai query bersih (hanya `status`), tidak terpengaruh filter presentational. Ini menutup Gap 6 untuk Excel tanpa memakai ulang `filterResults`.

Rekomendasi tambahan (opsional, di luar cakupan keputusan C): terapkan perbaikan yang sama pada `gradeExportAttempts()` untuk PDF karena PDF memiliki bug identik. Jika dilakukan, wajib ditandai di commit terpisah dan dicek ulang test PDF.

### 7.4 Filter `class_id`

`class_id` harus tetap dihormati pada tiga titik:

1. Partisi window/fallback: dikerjakan pada himpunan attempt milik user kelas tersebut (dipakai agar baris yang diproses lebih sedikit).
2. Daftar `unattempted`: `->where('school_class_id', $classId)`.
3. Sorting: tidak berubah, kelas tetap jadi kunci pertama.

### 7.5 Dead code legacy

[`app/Http/Controllers/Guru/ReportController.php:99`](app/Http/Controllers/Guru/ReportController.php:99) `exportExcel()` dan [`:141`](app/Http/Controllers/Guru/ReportController.php:141) `exportPdf()` tidak memiliki route (route aktif: [`routes/web.php:276`](routes/web.php:276), [`routes/web.php:324`](routes/web.php:324), [`routes/web.php:409`](routes/web.php:409)). Rekomendasi: **hapus** pada commit terpisah (C4) setelah memastikan tidak ada referensi lain, karena kode ini memuat query serupa yang bisa menyesatkan maintainer dan dapat menyimpang dari aturan best-of-3. Jika ingin meminimalkan risiko, boleh dibiarkan — beri komentar `@deprecated`.

---

## 8. Perubahan UI (Minimal)

Cakupan UI hanya dua hal; tabel web dan JS filter web **tidak disentuh**.

1. **Label tombol export** di [`resources/views/guru/exams/results.blade.php:31`](resources/views/guru/exams/results.blade.php:31) dan [`resources/views/admin/exams/results.blade.php:19`](resources/views/admin/exams/results.blade.php:19):

```blade
<button type="button" onclick="submitExport('excel')"
    title="{{ __('Nilai terbaik dari maks 3 percobaan, urut Kelas A-Z lalu Nama A-Z, dengan AutoFilter') }}"
    class="...">
    <i class="fas fa-file-excel"></i>
    Export Excel (Nilai Terbaik)
</button>
```

2. **Teks bantuan kecil** di bawah grup tombol export:

```blade
<p class="text-xs text-gray-500 mt-1">
    <i class="fas fa-info-circle mr-1"></i>
    {{ __('Export Excel berisi nilai terbaik dari maksimal 3 percobaan, urut Kelas A-Z lalu Nama A-Z, dan sudah memiliki filter otomatis (AutoFilter).') }}
</p>
```

Catatan:

- Tombol **Export PDF** tidak diubah (tetap memakai perilaku lama), sehingga teks bantuan harus secara eksplisit menyebut "Export Excel" agar tidak menyesatkan.
- `submitExport()` ([`resources/views/guru/exams/results.blade.php:49`](resources/views/guru/exams/results.blade.php:49)) boleh tetap menyalin parameter filter. Namun karena `filter=best` diabaikan di jalur Excel, sebaiknya JS **menghapus** parameter `filter` khusus untuk tipe `excel`:

```js
if (type === 'excel') { params.delete('filter'); } // Excel selalu best-of-3
```

- Form kelas: tambah field `major` pada create ([`resources/views/admin/classes/create.blade.php:22`](resources/views/admin/classes/create.blade.php:22)) dan edit ([`resources/views/admin/classes/edit.blade.php:36`](resources/views/admin/classes/edit.blade.php:36)) sesuai 3.3.

---

## 9. Rencana Test

### 9.1 File test baru: `tests/Feature/Guru/GradesExportBestAttemptTest.php`

Helper disarankan: gunakan `Excel::raw(new GradesExport(...), \Maatwebsite\Excel\Excel::XLSX)` + `SimpleXLSX`/`PhpSpreadsheet` reader (pola yang sudah dipakai `GradesExportOrderTest`) dan assert terhadap array baris.

| # | Kasus | Assertion inti |
|---|---|---|
| 1 | Siswa punya 3 attempt (skor 60, 80, 70) | Baris hanya 1; `score` = `80.00`; `Percobaan Ke-` = `3` |
| 2 | Siswa punya 4 attempt (60, 90, 70, 80; attempt ke-4 paling baru) | Pemenang dari 3 attempt **terakhir** (90,70,80) → `90.00`; `Percobaan Ke-` = `3` (attempt tertua 60 diabaikan) |
| 3 | Tie-break skor sama (80 & 80) | Dipilih yang `submitted_at` paling awal (assert `Tanggal` kolom F) |
| 4 | Siswa tanpa attempt | Muncul 1 baris `Belum Mengerjakan`, `Nilai` = `-`, `Percobaan Ke-` = `-` |
| 5 | Urutan Kelas A-Z lalu Nama A-Z | Dua kelas (A, B) × dua siswa; assert urutan `Nama` per kelas |
| 6 | Kolom Jurusan | `SchoolClass.major = 'IPA'` → kolom M = `IPA`; kelas tanpa major → `-`; guest → `-` |
| 7 | AutoFilter range | Baca `worksheet->getAutoFilter()->getRange()` = `A1:N{lastRow}`; `getFreezePane()` = `A3` (atau `A2` sesuai implementasi) |
| 8 | Guest handling | Guest dengan `guest_email` sama, 2 attempt → 1 baris, skor tertinggi, `Kelas`/`Jurusan` = `-` |
| 9 | Filter `class_id` | Hanya siswa kelas terpilih yang muncul (baik attempt maupun unattempted) |
| 10 | Gap 6 | Filter `min_score=90` dengan siswa ber-attempt 60 → siswa **tidak** muncul sebagai `Belum Mengerjakan` (hanya 0 baris untuk siswa tsb) |
| 11 | `status` in_progress/paused | Attempt `in_progress` dan `paused` tidak dihitung dan tidak menjadi pemenang |
| 12 | Jumlah kolom & indeks | `count(headings) === 14`; `headings[12] === 'Jurusan'`; `headings[13] === 'Percobaan Ke-'`; `$row[7] === '80.00'` |

### 9.2 File test baru: `tests/Feature/Admin/SchoolClassMajorTest.php`

| # | Kasus | Assertion |
|---|---|---|
| 1 | Create kelas dengan `major` | 302 redirect; DB `school_classes.major === 'IPA'` |
| 2 | Create kelas tanpa `major` | `major` NULL, tidak error |
| 3 | Edit kelas mengubah `major` lama → baru | DB terbarui |
| 4 | Edit kelas mengosongkan `major` | `major` menjadi NULL (bukan string kosong) |
| 5 | Validasi `major` > 100 karakter | `assertSessionHasErrors('major')` |
| 6 | `$fillable` | `SchoolClass::create([... 'major' => 'IPS'])` menyimpan nilai |

### 9.3 Penyesuaian test lama (WAJIB dibaca sebelum implementasi)

| File:line | Dampak | Tindakan |
|---|---|---|
| [`tests/Feature/Guru/GradesExportOrderTest.php:75`](tests/Feature/Guru/GradesExportOrderTest.php:75) | Nama file export | **Tidak berubah** — pastikan controller tetap memakai pola `nilai_{slug}_{Ymd_His}.xlsx`. |
| [`tests/Feature/Guru/GradesExportOrderTest.php:99`](tests/Feature/Guru/GradesExportOrderTest.php:99) (urut nama A-Z) | Urutan kini Kelas→Nama. **Lolos** bila semua fixture berada di kelas yang sama; **gagal** bila fixture lintas kelas/`school_class_id` NULL bercampur. | Periksa fixture. Jika lintas kelas: ubah expectation menjadi urutan kelas→nama, atau set semua user ke satu kelas agar test tetap mengunci perilaku "nama A-Z di dalam kelas". **Jangan** melonggarkan assertion. |
| [`tests/Feature/Guru/GradesExportOrderTest.php:117`](tests/Feature/Guru/GradesExportOrderTest.php:117) (unattempted ikut abjad) | Kini unattempted juga urut kelas→nama. | Sesuaikan expectation bila kelas berbeda; jika satu kelas, cukup tambah assert bahwa baris `Belum Mengerjakan` tetap ada. |
| [`tests/Feature/Guru/GradesExportOrderTest.php:140`](tests/Feature/Guru/GradesExportOrderTest.php:140) `$row[7] === '0.00'` | Indeks 7 tetap `Nilai (%)` karena kolom baru di-append. | **Tidak berubah** — jangan ubah format nilai ke numeric. |
| [`tests/Feature/Admin/ExamResultsViewParityTest.php:67`](tests/Feature/Admin/ExamResultsViewParityTest.php:67) (header tabel web) | Tabel web tidak diubah. | **Tidak berubah.** |
| [`tests/Feature/Admin/ExamResultsViewParityTest.php:125`](tests/Feature/Admin/ExamResultsViewParityTest.php:125) (export admin urut A-Z) | Sama seperti kasus order di atas: kini kelas→nama. | Sesuaikan fixture/expectation; bila fixture satu kelas, test lolos apa adanya. Pertimbangkan menambah kasus lintas kelas agar aturan baru terkunci. |
| [`tests/Feature/Admin/ExamResultsViewParityTest.php:167`](tests/Feature/Admin/ExamResultsViewParityTest.php:167) `headings[1]` = `Nama Mahasiswa`/`Nama Siswa` | Tidak terpengaruh append. | **Tidak berubah.** |
| [`tests/Feature/Guru/ExamResultsFilterTest.php:69`](tests/Feature/Guru/ExamResultsFilterTest.php:69) | Menguji tabel web. | **Tidak berubah** (kalau ada assert terhadap export, tinjau terpisah). |
| [`tests/Feature/Guru/ExamResultsSortingTest.php:57`](tests/Feature/Guru/ExamResultsSortingTest.php:57) | Menguji tabel web. | **Tidak berubah.** |

Prinsip: ubah **fixture atau expectation** pada test export saja; jangan mengubah test tabel web untuk "menyesuaikan" implementasi.

---

## 10. Rencana Commit Bertahap

| Commit | Judul | File | Est. baris |
|---|---|---|---|
| **C1** | `feat(school-class): tambah kolom major` | `database/migrations/2026_12_04_000001_add_major_to_school_classes_table.php` (+35), `app/Models/SchoolClass.php` (+1), `app/Http/Controllers/Admin/SchoolClassController.php` (+6), `resources/views/admin/classes/create.blade.php` (+14), `resources/views/admin/classes/edit.blade.php` (+14), `tests/Feature/Admin/SchoolClassMajorTest.php` (+120) | ~190 |
| **C2** | `feat(export): nilai terbaik maks 3 percobaan + urut kelas lalu nama` | `app/Http/Controllers/Guru/ReportController.php` (+150/-5: method `gradeExportBestAttempts`, `resolveBestAttemptRows`, `attemptedUserIdsForExport`, helper nama/kelas, switch `exportGradesExcel`), `tests/Feature/Guru/GradesExportBestAttemptTest.php` (+260) | ~410 |
| **C3** | `feat(export): kolom Jurusan + Percobaan Ke- + AutoFilter Excel` | `app/Exports/GradesExport.php` (+45/-2) | ~45 |
| **C4** | `chore(export): label UI + hapus dead code + rapikan test lama` | `resources/views/guru/exams/results.blade.php` (+6/-2), `resources/views/admin/exams/results.blade.php` (+6/-2), `app/Http/Controllers/Guru/ReportController.php` (-90, hapus `exportExcel`/`exportPdf`), `tests/Feature/Guru/GradesExportOrderTest.php` (+10/-6), `tests/Feature/Admin/ExamResultsViewParityTest.php` (+10/-4) | ~130 |

Catatan eksekusi:

- C1 dapat di-merge & deploy mandiri (tidak mempengaruhi export).
- C2 dan C3 saling melengkapi: test Excel baru **hijau penuh setelah C3**. Urutan aman: C2 (bisnis) → C3 (presentasi) → jalankan suite.
- Jalankan setiap akhir commit: `php artisan test --filter=GradesExport` dan `php artisan test --filter=ExamResults`.

---

## 11. Risiko & Mitigasi

| Risiko | Dampak | Mitigasi |
|---|---|---|
| **MySQL < 8 / MariaDB < 10.2** (tanpa window function) | Query utama error → export 500 | Deteksi `SELECT VERSION()` di awal; otomatis fallback ke agregasi PHP (4.4). Tandai di log saat fallback dipakai. |
| **Data `major` kosong** setelah migrasi | Kolom Jurusan berisi `-` | Nullable by design; tanpa backfill wajib. Sediakan opsi command backfill idempoten (3.2). |
| **Performa query** pada ujian dengan ribuan attempt | Export lambat | Window function memakai index `(exam_id, user_id)` yang sudah ada; pertimbangkan index tambahan `(exam_id, status, created_at)` bila > 10k row. Hindari `ShouldAutoSize` (mahal). |
| **Filter presentational diterapkan setelah pemilihan pemenang** | Perilaku filter berbeda dari tabel web (mis. `min_score` menyembunyikan siswa, bukan memilih attempt lain) | Ini **disengaja** dan harus didokumentasikan di UI/teks bantuan; test kasus 10 mengunci perilaku. |
| **Test lama pecah karena urutan berubah** | CI merah | Analisis di 9.3: sesuaikan fixture/expectation test export saja, jangan test tabel web. |
| **Penyisipan kolom di tengah** (alasan kosmetik) | `$row[7]` dan `headings[1]` test pecah | Larangan tegas: kolom baru hanya boleh **append**. |
| **`attempts_counted` hilang pada `Hydrate`/eloquent** | Kolom N kosong | Set atribut manual via `setAttribute` setelah `get()`; default `1` bila tidak ada. |
| **`filter=best` dari UI lama** | Dua lapis logika best | Jalur Excel mengabaikan `filter`; JS menghapus parameter `filter` untuk tipe `excel`. |
| **Duplikasi baris unattempted** | Data salah | Ditutup di C2 via `attemptedUserIdsForExport()` (query bersih). |
| **`sortBy` array comparator tidak tersedia** (Laravel lama) | Error runtime | Fallback `usort()` dengan comparator manual; cek versi framework saat implementasi. |

---

## 12. Checklist Deploy

1. **Migrasi**
   - Pastikan file `2026_12_04_000001_add_major_to_school_classes_table.php` ikut ter-commit.
   - `deploy.sh` sudah menjalankan `run_artisan migrate --force` ([`deploy.sh:580`](deploy.sh:580)) — **tidak perlu langkah manual** di VPS. Pastikan tidak ada migrasi yang membaca kolom baru di `up()` migrate lain sebelum migrasi ini.
   - Migrasi idempoten (`hasColumn`), aman bila terulang.
2. **Seeder** — tidak ada seeder wajib. Opsional `classes:backfill-major` dijalankan manual, bukan oleh `deploy.sh`.
3. **Cache** — setelah deploy: `php artisan optimize:clear` (deploy.sh biasanya sudah; verifikasi) agar view cache `results.blade.php` dengan label baru terpakai.
4. **Verifikasi via tinker**

```php
// 1) kolom ada & salah satu kelas terisi
\Schema::hasColumn('school_classes', 'major');            // true
\App\Models\SchoolClass::whereNotNull('major')->count();  // >= 0

// 2) window function tersedia
\DB::selectOne('SELECT VERSION() AS v')->v;

// 3) best-of-3 sanity: ambil exam dengan attempt banyak
$exam = \App\Models\Exam::has('attempts')->first();
\DB::select(<<<'SQL'
SELECT 1
SQL); // ganti dengan query pada 4.2 dan cek jumlah baris <= jumlah peserta unik
```

5. **Uji manual file Excel**
   - Buka file, cek: header baris 1 bold, ada tombol filter (AutoFilter) di `A1`..`N1`, baris header tetap terlihat saat scroll (freeze).
   - Urutkan: pastikan default sudah Kelas A-Z → Nama A-Z.
   - Cek kolom `Jurusan` (M) dan `Percobaan Ke-` (N) terisi 1..3.
   - Cek siswa tanpa attempt tampil `Belum Mengerjakan` tepat **satu** baris.
6. **Regression cepat** — pastikan export PDF tidak berubah (masih multi-baris per attempt, urut nama) dan tabel web tidak berubah.
7. **Rollback** — `php artisan migrate:rollback --step=1` akan menghapus kolom `major` (beserta index). Aman karena kolom nullable dan tidak dipakai sebagai kunci relasi.

---

## Lampiran A — Alur Data Export Excel

```mermaid
flowchart TD
    A[Tombol Export Excel] --> B[ReportController::exportGradesExcel]
    B --> C{class_id filter?}
    C --> D[resolveBestAttemptRows]
    D --> E{MySQL 8 atau lebih?}
    E -- Ya --> F[CTE window function: last 3 per peserta lalu best score]
    E -- Tidak --> G[Fallback PHP: groupBy peserta, ambil 3 terbaru, skor tertinggi]
    F --> H[Ambil ID pemenang dan attempts_counted]
    G --> H
    H --> I[Eloquent hydrate dengan user.schoolClass dan exam]
    I --> J[Terapkan filter nama skor hasil tanggal]
    J --> K[Tambahkan siswa unattempted dari query bersih]
    K --> L[Sort Kelas A-Z lalu Nama A-Z]
    L --> M[GradesExport: 14 kolom plus AutoFilter plus freeze pane]
    M --> N[Unduh nilai_slug_Ymd_His.xlsx]
```

## Lampiran B — Referensi Cepat

| Topik | Referensi |
|---|---|
| Controller export | [`app/Http/Controllers/Guru/ReportController.php:205`](app/Http/Controllers/Guru/ReportController.php:205) |
| Builder bersama (dipakai PDF) | [`app/Http/Controllers/Guru/ReportController.php:233`](app/Http/Controllers/Guru/ReportController.php:233) |
| Bug duplikasi unattempted | [`app/Http/Controllers/Guru/ReportController.php:257`](app/Http/Controllers/Guru/ReportController.php:257) |
| Export PDF | [`app/Http/Controllers/Guru/ReportController.php:295`](app/Http/Controllers/Guru/ReportController.php:295) |
| Dead code | [`app/Http/Controllers/Guru/ReportController.php:99`](app/Http/Controllers/Guru/ReportController.php:99), [`app/Http/Controllers/Guru/ReportController.php:141`](app/Http/Controllers/Guru/ReportController.php:141) |
| Presenter Excel | [`app/Exports/GradesExport.php:12`](app/Exports/GradesExport.php:12) |
| Scope filter web | [`app/Models/ExamAttempt.php:246`](app/Models/ExamAttempt.php:246) |
| Blok filter=best lama | [`app/Models/ExamAttempt.php:297`](app/Models/ExamAttempt.php:297) |
| Scope order nama | [`app/Models/ExamAttempt.php:222`](app/Models/ExamAttempt.php:222) |
| Model SchoolClass | [`app/Models/SchoolClass.php:12`](app/Models/SchoolClass.php:12) |
| Validasi kelas admin | [`app/Http/Controllers/Admin/SchoolClassController.php:35`](app/Http/Controllers/Admin/SchoolClassController.php:35) |
| Migrasi school_classes | [`database/migrations/2026_02_06_000001_create_school_classes_table.php:15`](database/migrations/2026_02_06_000001_create_school_classes_table.php:15) |
| Route export admin / guru / dosen | [`routes/web.php:276`](routes/web.php:276), [`routes/web.php:324`](routes/web.php:324), [`routes/web.php:409`](routes/web.php:409) |
| View hasil guru + JS export | [`resources/views/guru/exams/results.blade.php:19`](resources/views/guru/exams/results.blade.php:19), [`resources/views/guru/exams/results.blade.php:49`](resources/views/guru/exams/results.blade.php:49) |
| Deploy migrate otomatis | [`deploy.sh:580`](deploy.sh:580) |
