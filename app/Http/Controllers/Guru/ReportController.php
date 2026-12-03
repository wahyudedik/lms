<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Barryvdh\DomPDF\Facade\Pdf;

class ReportController extends Controller
{
    /**
     * Cache dukungan window function MySQL 8 (dideteksi sekali per proses).
     * null = belum dideteksi, true/false = hasil deteksi.
     */
    private static ?bool $supportsWindowFunctions = null;
    /**
     * Display grades dashboard
     */
    public function index(Request $request)
    {
        $courses = auth()->user()->teachingCourses()->with('enrollments')->get();

        $selectedCourse = null;
        $selectedExam = null;
        $attempts = collect();
        $statistics = [];

        if ($request->filled('course_id')) {
            $selectedCourse = Course::where('id', $request->course_id)
                ->where('instructor_id', auth()->id())
                ->first();

            if ($selectedCourse) {
                if ($request->filled('exam_id')) {
                    $selectedExam = Exam::where('id', $request->exam_id)
                        ->where('course_id', $selectedCourse->id)
                        ->first();

                    if ($selectedExam) {
                        $attempts = $selectedExam->attempts()
                            ->with(['user.schoolClass', 'exam'])
                            ->where('status', '!=', 'in_progress')
                            ->latest('submitted_at')
                            ->get();

                        // Calculate statistics
                        $gradedAttempts = $attempts->where('status', 'graded');
                        $statistics = [
                            'total_students' => $attempts->pluck('user_id')->unique()->count(),
                            'total_attempts' => $attempts->count(),
                            'completed' => $gradedAttempts->count(),
                            'average_score' => $gradedAttempts->avg('score'),
                            'highest_score' => $gradedAttempts->max('score'),
                            'lowest_score' => $gradedAttempts->min('score'),
                            'pass_rate' => $gradedAttempts->count() > 0
                                ? ($gradedAttempts->where('passed', true)->count() / $gradedAttempts->count() * 100)
                                : 0,
                        ];
                    }
                } else {
                    // Show all exams for course
                    $attempts = ExamAttempt::whereHas('exam', function ($q) use ($selectedCourse) {
                        $q->where('course_id', $selectedCourse->id);
                    })
                        ->with(['user.schoolClass', 'exam'])
                        ->where('status', '!=', 'in_progress')
                        ->latest('submitted_at')
                        ->get();

                    $gradedAttempts = $attempts->where('status', 'graded');
                    $statistics = [
                        'total_students' => $attempts->pluck('user_id')->unique()->count(),
                        'total_attempts' => $attempts->count(),
                        'completed' => $gradedAttempts->count(),
                        'average_score' => $gradedAttempts->avg('score'),
                        'pass_rate' => $gradedAttempts->count() > 0
                            ? ($gradedAttempts->where('passed', true)->count() / $gradedAttempts->count() * 100)
                            : 0,
                    ];
                }
            }
        }

        $exams = $selectedCourse ? $selectedCourse->exams : collect();

        return view('guru.reports.index', compact(
            'courses',
            'exams',
            'selectedCourse',
            'selectedExam',
            'attempts',
            'statistics'
        ));
    }

    /**
     * Export consolidated grades to Excel (legacy)
     */
    public function exportExcel(Request $request)
    {
        $courseId = $request->input('course_id');
        $examId = $request->input('exam_id');

        $course = Course::where('id', $courseId)
            ->where('instructor_id', auth()->id())
            ->firstOrFail();

        if ($examId) {
            $exam = Exam::where('id', $examId)
                ->where('course_id', $course->id)
                ->firstOrFail();

            $attempts = $exam->attempts()
                ->with(['user.schoolClass', 'exam'])
                ->where('status', '!=', 'in_progress')
                ->orderBy('submitted_at', 'desc')
                ->get();

            $filename = 'nilai_' . \Str::slug($exam->title) . '_' . date('Y-m-d') . '.xlsx';
        } else {
            $attempts = ExamAttempt::whereHas('exam', function ($q) use ($course) {
                $q->where('course_id', $course->id);
            })
                ->with(['user.schoolClass', 'exam'])
                ->where('status', '!=', 'in_progress')
                ->orderBy('submitted_at', 'desc')
                ->get();

            $filename = 'nilai_' . \Str::slug($course->title) . '_' . date('Y-m-d') . '.xlsx';
        }

        return Excel::download(
            new \App\Exports\GradesExport($attempts, $course, $examId ? $exam : null),
            $filename
        );
    }

    /**
     * Export consolidated grades to PDF (legacy)
     */
    public function exportPdf(Request $request)
    {
        $courseId = $request->input('course_id');
        $examId = $request->input('exam_id');

        $course = Course::where('id', $courseId)
            ->where('instructor_id', auth()->id())
            ->firstOrFail();

        if ($examId) {
            $exam = Exam::where('id', $examId)
                ->where('course_id', $course->id)
                ->firstOrFail();

            $attempts = $exam->attempts()
                ->with(['user.schoolClass', 'exam'])
                ->where('status', '!=', 'in_progress')
                ->orderBy('submitted_at', 'desc')
                ->get();

            $title = 'Laporan Nilai: ' . $exam->title;
            $filename = 'nilai_' . \Str::slug($exam->title) . '_' . date('Y-m-d') . '.pdf';
        } else {
            $attempts = ExamAttempt::whereHas('exam', function ($q) use ($course) {
                $q->where('course_id', $course->id);
            })
                ->with(['user.schoolClass', 'exam'])
                ->where('status', '!=', 'in_progress')
                ->orderBy('submitted_at', 'desc')
                ->get();

            $title = 'Laporan Nilai: ' . $course->title;
            $filename = 'nilai_' . \Str::slug($course->title) . '_' . date('Y-m-d') . '.pdf';
        }

        // Calculate statistics
        $gradedAttempts = $attempts->where('status', 'graded');
        $statistics = [
            'total_students' => $attempts->pluck('user_id')->unique()->count(),
            'total_attempts' => $attempts->count(),
            'completed' => $gradedAttempts->count(),
            'average_score' => $gradedAttempts->avg('score'),
            'highest_score' => $gradedAttempts->max('score'),
            'lowest_score' => $gradedAttempts->min('score'),
            'pass_rate' => $gradedAttempts->count() > 0
                ? ($gradedAttempts->where('passed', true)->count() / $gradedAttempts->count() * 100)
                : 0,
        ];

        $pdf = Pdf::loadView('guru.reports.pdf', [
            'title' => $title,
            'course' => $course,
            'exam' => $examId ? $exam : null,
            'attempts' => $attempts,
            'statistics' => $statistics,
            'generated_at' => now(),
        ]);

        return $pdf->download($filename);
    }

    /**
     * Export specific exam grades to Excel
     */
    public function exportGradesExcel(Request $request, Exam $exam)
    {
        abort_if(
            auth()->user()->role !== 'admin' && $exam->course->instructor_id !== auth()->id(),
            403,
            'Anda tidak memiliki akses ke ujian ini.'
        );

        // Jalur Excel memakai aturan best-of-3 + urutan Kelas A-Z -> Nama A-Z.
        // Export PDF tetap memakai gradeExportAttempts() (tidak berubah).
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

    /**
     * Build the ordered grade-export collection (applied filters + unattempted
     * students) shared by the Excel and PDF exports.
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\ExamAttempt>
     */
    private function gradeExportAttempts(Request $request, Exam $exam)
    {
        $filters = $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
            'min_score' => ['nullable', 'numeric', 'between:0,100'],
            'max_score' => ['nullable', 'numeric', 'gte:min_score'],
            'result' => ['nullable', 'in:passed,failed,pending'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'class_id' => ['nullable', 'exists:school_classes,id'],
            'filter' => ['nullable', 'in:all,best'],
        ]);

        $filters = array_filter($filters, fn ($value) => $value !== null && $value !== '');

        $classId = $filters['class_id'] ?? null;

        $attempts = $exam->attempts()
            ->with(['user.schoolClass', 'exam'])
            ->where('status', '!=', 'in_progress')
            ->filterResults($filters + ['exam_id' => $exam->id])
            ->orderByStudentName()
            ->get();

        $attemptedUserIds = $attempts->pluck('user_id')->unique()->filter()->toArray();

        $unattemptedQuery = \App\Models\User::whereIn('role', ['siswa', 'mahasiswa'])
            ->whereHas('enrollments', fn ($q) => $q->where('course_id', $exam->course_id)->where('status', 'active'))
            ->whereNotIn('id', $attemptedUserIds);

        if ($classId) {
            $unattemptedQuery->where('school_class_id', $classId);
        }

        $unattemptedStudents = $unattemptedQuery
            ->with('schoolClass:id,name')
            ->get();

        foreach ($unattemptedStudents as $student) {
            $unattemptedAttempt = new \App\Models\ExamAttempt([
                'status' => 'unattempted',
            ]);
            $unattemptedAttempt->setRelation('user', $student);
            $unattemptedAttempt->setRelation('exam', $exam);
            $attempts->push($unattemptedAttempt);
        }

        return $attempts
            ->sortBy(
                fn ($attempt) => \Illuminate\Support\Str::lower(
                    $attempt->is_guest
                        ? ($attempt->guest_name ?? '')
                        : (optional($attempt->user)->name ?? '')
                ),
                SORT_NATURAL | SORT_FLAG_CASE
            )
            ->values();
    }

    /**
     * Koleksi export Excel: satu baris per peserta berisi attempt TERBAIK dari
     * maksimal 3 percobaan terakhir, lalu diurutkan Kelas A-Z -> Nama A-Z.
     *
     * KHUSUS export Excel. Export PDF dan tabel web tetap memakai
     * gradeExportAttempts() sehingga perilakunya tidak berubah.
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\ExamAttempt>
     */
    private function gradeExportBestAttempts(Request $request, Exam $exam)
    {
        // Validasi filter disalin dari gradeExportAttempts() — method lama sengaja
        // TIDAK diubah karena masih dipakai export PDF.
        $filters = $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
            'min_score' => ['nullable', 'numeric', 'between:0,100'],
            'max_score' => ['nullable', 'numeric', 'gte:min_score'],
            'result' => ['nullable', 'in:passed,failed,pending'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'class_id' => ['nullable', 'exists:school_classes,id'],
            // Diterima demi kompatibilitas UI lama, tetapi selalu diabaikan:
            // jalur Excel SELALU memakai best-of-3 (lihat spec bab 4.4).
            'filter' => ['nullable', 'in:all,best'],
        ]);

        $filters = array_filter($filters, fn ($value) => $value !== null && $value !== '');

        $classId = $filters['class_id'] ?? null;

        // 1) Pilih pemenang best-of-last-3 per peserta.
        //    Hanya class_id yang ikut ke tahap pemilihan (spec 7.4) agar audiens
        //    export konsisten. Filter presentational (nama/skor/hasil/tanggal)
        //    diterapkan SETELAH pemilihan pemenang sesuai spec 4.3 — sehingga
        //    filter tidak "berpindah" memilih attempt lain milik peserta yang sama.
        $winnerRows = $this->resolveBestAttemptRows($exam, $classId);

        $counts = collect($winnerRows)->pluck('attempts_counted', 'id');
        $winnerIds = collect($winnerRows)->pluck('id')->filter()->values()->all();

        // Hydrate via Eloquent (bukan hydrate() manual) agar relasi user.schoolClass
        // dan exam tetap eager-loaded; attempts_counted ditempel sebagai atribut dinamis.
        $attempts = empty($winnerIds)
            ? collect()
            : $exam->attempts()
                ->with(['user.schoolClass', 'exam'])
                ->whereIn('id', $winnerIds)
                ->get()
                ->each(fn (ExamAttempt $attempt) => $attempt->setAttribute(
                    'attempts_counted',
                    (int) ($counts[$attempt->id] ?? 1)
                ));

        // 2) Filter presentational di level pemenang (spec 4.3).
        $attempts = $attempts
            ->filter(function (ExamAttempt $attempt) use ($filters) {
                $displayName = $attempt->is_guest
                    ? (string) ($attempt->guest_name ?? '')
                    : (string) (optional($attempt->user)->name ?? '');

                if (!empty($filters['name'])
                    && !str_contains(Str::lower($displayName), Str::lower((string) $filters['name']))) {
                    return false;
                }

                if (isset($filters['min_score']) && (float) $attempt->score < (float) $filters['min_score']) {
                    return false;
                }

                if (isset($filters['max_score']) && (float) $attempt->score > (float) $filters['max_score']) {
                    return false;
                }

                if (($filters['result'] ?? null) === 'passed' && $attempt->passed !== true) {
                    return false;
                }

                if (($filters['result'] ?? null) === 'failed' && $attempt->passed !== false) {
                    return false;
                }

                if (($filters['result'] ?? null) === 'pending' && $attempt->passed !== null) {
                    return false;
                }

                if (!empty($filters['from'])
                    && (!$attempt->submitted_at || $attempt->submitted_at->lt($filters['from'] . ' 00:00:00'))) {
                    return false;
                }

                if (!empty($filters['to'])
                    && (!$attempt->submitted_at || $attempt->submitted_at->gt($filters['to'] . ' 23:59:59'))) {
                    return false;
                }

                return true;
            })
            ->values();

        // 3) Siswa tanpa attempt tetap tampil sebagai baris "Belum Mengerjakan".
        //    Gap 6: daftar ID diambil dari query BERSIH (hanya exam + status),
        //    bukan dari koleksi di atas yang sudah difilter tampilan, agar siswa
        //    yang attempt-nya tersaring filter tidak muncul ganda.
        $attemptedUserIds = $this->attemptedUserIdsForExport($exam, $classId);

        $unattemptedQuery = User::whereIn('role', ['siswa', 'mahasiswa'])
            ->whereHas('enrollments', fn ($q) => $q->where('course_id', $exam->course_id)->where('status', 'active'))
            ->whereNotIn('id', $attemptedUserIds);

        if ($classId) {
            $unattemptedQuery->where('school_class_id', $classId);
        }

        foreach ($unattemptedQuery->with('schoolClass:id,name,major')->get() as $student) {
            $row = new ExamAttempt(['status' => 'unattempted']);
            $row->setAttribute('attempts_counted', 0);
            $row->setRelation('user', $student);
            $row->setRelation('exam', $exam);
            $attempts->push($row);
        }

        // 4) Urut final: Kelas A-Z -> Nama A-Z (baris unattempted ikut urutan).
        return $this->sortExportRows($attempts);
    }

    /**
     * Pemenang best-of-3 per peserta: window function MySQL 8 bila tersedia,
     * selain itu fallback PHP (spec 4.4). Filter class_id ikut ke tahap ini.
     *
     * @return array<int, object> baris dengan properti {id, attempts_counted}
     */
    private function resolveBestAttemptRows(Exam $exam, ?int $classId): array
    {
        if ($this->databaseSupportsWindowFunctions()) {
            return $this->resolveBestAttemptRowsUsingWindow($exam, $classId);
        }

        return $this->resolveBestAttemptRowsUsingPhp($exam, $classId);
    }

    /**
     * Implementasi utama (spec 4.2): CTE berlapis + ROW_NUMBER() MySQL 8.
     * SQL hanya mengembalikan id pemenang + attempts_counted (1..3).
     */
    private function resolveBestAttemptRowsUsingWindow(Exam $exam, ?int $classId): array
    {
        // class_id difilter di SQL: mengurangi baris yang diproses dan menjaga
        // audiens export konsisten (spec 7.4). Partisi tetap per peserta.
        $classFilter = '';
        $bindings = [$exam->id];

        if ($classId) {
            $classFilter = ' AND ea.user_id IN (SELECT sc_users.id FROM users sc_users WHERE sc_users.school_class_id = ?)';
            $bindings[] = $classId;
        }

        $sql = <<<SQL
WITH normalized AS (
    SELECT
        ea.id,
        ea.score,
        ea.submitted_at,
        ea.created_at,
        COALESCE(
            CAST(ea.user_id AS CHAR),
            ea.guest_email,
            CONCAT('#guest-', ea.id)
        ) AS participant_key
    FROM exam_attempts ea
    WHERE ea.exam_id = ?
      AND ea.status IN ('submitted', 'graded'){$classFilter}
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
SELECT id, attempts_counted
FROM winner
WHERE best_rank = 1
SQL;

        return DB::select($sql, $bindings);
    }

    /**
     * Fallback PHP penuh untuk server tanpa window function (MySQL < 8, SQLite,
     * MariaDB lama): groupBy peserta -> 3 attempt terbaru -> skor tertinggi.
     */
    private function resolveBestAttemptRowsUsingPhp(Exam $exam, ?int $classId): array
    {
        $query = $exam->attempts()
            ->with(['user.schoolClass', 'exam'])
            ->whereIn('status', ['submitted', 'graded']);

        if ($classId) {
            $query->whereHas('user', fn ($userQuery) => $userQuery->where('users.school_class_id', $classId));
        }

        // Kunci partisi sama dengan SQL: user_id -> guest_email -> fallback id attempt.
        $groups = $query->get()->groupBy(function (ExamAttempt $attempt) {
            if ($attempt->user_id) {
                return 'u:' . $attempt->user_id;
            }

            $guestEmail = trim((string) $attempt->guest_email);

            return $guestEmail !== '' ? 'g:' . $guestEmail : 'd:' . $attempt->id;
        });

        $winners = [];

        foreach ($groups as $group) {
            // Ambil 3 attempt TERAKHIR (created_at DESC, id DESC).
            $window = $group
                ->sortByDesc(fn (ExamAttempt $attempt) => [
                    $attempt->created_at?->getTimestamp() ?? 0,
                    (int) $attempt->id,
                ])
                ->take(3);

            // Pemenang: skor tertinggi (NULL paling akhir), tie-break submitted_at
            // paling awal lalu id terkecil (spec 4.1) — deterministik.
            $best = $window->sortBy(fn (ExamAttempt $attempt) => [
                $attempt->score === null ? 1 : 0,
                -1 * (float) $attempt->score,
                $attempt->submitted_at?->getTimestamp() ?? PHP_INT_MAX,
                (int) $attempt->id,
            ])->first();

            if ($best) {
                $best->setAttribute('attempts_counted', $window->count());
                $winners[] = $best;
            }
        }

        return $winners;
    }

    /**
     * Deteksi dukungan window function MySQL 8 (via SELECT VERSION()).
     * Hasil di-cache di static property agar tidak query berulang.
     * Dialek non-MySQL memakai fallback PHP (spec 4.4 & 11).
     */
    private function databaseSupportsWindowFunctions(): bool
    {
        if (self::$supportsWindowFunctions !== null) {
            return self::$supportsWindowFunctions;
        }

        if (DB::connection()->getDriverName() !== 'mysql') {
            return self::$supportsWindowFunctions = false;
        }

        try {
            $version = (string) (DB::selectOne('SELECT VERSION() AS v')->v ?? '');
        } catch (\Throwable $e) {
            Log::warning('Export nilai: gagal mendeteksi versi MySQL, memakai fallback PHP.', [
                'error' => $e->getMessage(),
            ]);

            return self::$supportsWindowFunctions = false;
        }

        $normalizedVersion = preg_replace('/[^0-9.].*$/', '', $version) ?: '0';
        $supports = version_compare($normalizedVersion, '8.0.0', '>=');

        if (! $supports) {
            Log::info('Export nilai: server MySQL < 8, memakai fallback PHP untuk best-of-3.', [
                'version' => $version,
            ]);
        }

        return self::$supportsWindowFunctions = $supports;
    }

    /**
     * ID user yang sudah punya attempt valid untuk ujian ini, dihitung dari
     * query BERSIH (tanpa filter tampilan) — menutup Gap 6 tanpa mengubah
     * gradeExportAttempts() milik PDF.
     *
     * @return array<int, int>
     */
    private function attemptedUserIdsForExport(Exam $exam, ?int $classId): array
    {
        return $exam->attempts()
            ->whereIn('status', ['submitted', 'graded'])
            ->whereNotNull('user_id')
            ->when($classId, fn ($query) => $query->whereHas(
                'user',
                fn ($userQuery) => $userQuery->where('users.school_class_id', $classId)
            ))
            ->distinct()
            ->pluck('user_id')
            ->all();
    }

    /**
     * Urut final export Excel: Kelas A-Z -> Nama A-Z.
     *
     * Memakai comparator manual (Collection::sort) alih-alih sentinel string
     * "ZZZ" agar kelas yang benar-benar bernama "ZZZ" tidak salah posisi dan
     * kelas kosong benar-benar berada di AKHIR. Comparator manual juga dipilih
     * karena baris "unattempted" adalah objek sintetis (bukan row DB) sehingga
     * penggabungan + pengurutan paling jelas dilakukan di PHP.
     *
     * Kunci urutan:
     *   1. kelas null/kosong di akhir, selain itu case-insensitive A-Z,
     *   2. nama peserta case-insensitive A-Z (guest memakai guest_name),
     *   3. id attempt (deterministik; unattempted paling akhir).
     *
     * @param  \Illuminate\Support\Collection<int, \App\Models\ExamAttempt>  $rows
     * @return \Illuminate\Support\Collection<int, \App\Models\ExamAttempt>
     */
    private function sortExportRows($rows)
    {
        return $rows->sort(function (ExamAttempt $a, ExamAttempt $b) {
            $classA = $this->exportClassName($a);
            $classB = $this->exportClassName($b);

            // Baris tanpa kelas (guest / siswa tanpa kelas) selalu di akhir.
            $classOrder = ($classA === null ? 1 : 0) <=> ($classB === null ? 1 : 0);

            if ($classOrder === 0 && $classA !== null && $classB !== null) {
                $classOrder = strcasecmp($classA, $classB);
            }

            if ($classOrder !== 0) {
                return $classOrder;
            }

            $nameOrder = strcasecmp($this->exportStudentName($a), $this->exportStudentName($b));

            if ($nameOrder !== 0) {
                return $nameOrder;
            }

            return (int) ($a->getKey() ?? PHP_INT_MAX) <=> (int) ($b->getKey() ?? PHP_INT_MAX);
        })->values();
    }

    /**
     * Nama kelas untuk sorting export: null bila guest / tanpa kelas.
     */
    private function exportClassName(ExamAttempt $attempt): ?string
    {
        if ($attempt->is_guest || ! $attempt->user) {
            return null;
        }

        $name = optional($attempt->user->schoolClass)->name;

        return filled($name) ? trim($name) : null;
    }

    /**
     * Nama peserta untuk sorting export (guest memakai guest_name).
     */
    private function exportStudentName(ExamAttempt $attempt): string
    {
        return (string) ($attempt->is_guest
            ? ($attempt->guest_name ?? '')
            : (optional($attempt->user)->name ?? ''));
    }

    /**
     * Export specific exam grades to PDF
     */
    public function exportGradesPdf(Request $request, Exam $exam)
    {
        abort_if(
            auth()->user()->role !== 'admin' && $exam->course->instructor_id !== auth()->id(),
            403,
            'Anda tidak memiliki akses ke ujian ini.'
        );

        $attempts = $this->gradeExportAttempts($request, $exam);

        $actualAttempts = $attempts->where('status', '!=', 'unattempted');
        $gradedAttempts = $attempts->where('status', 'graded');
        $statistics = [
            'total_students' => $attempts->pluck('user_id')->unique()->filter()->count(),
            'total_attempts' => $actualAttempts->count(),
            'completed' => $gradedAttempts->count(),
            'average_score' => $gradedAttempts->avg('score'),
            'highest_score' => $gradedAttempts->max('score'),
            'lowest_score' => $gradedAttempts->min('score'),
            'pass_rate' => $gradedAttempts->count() > 0
                ? ($gradedAttempts->where('passed', true)->count() / $gradedAttempts->count() * 100)
                : 0,
        ];

        $pdf = Pdf::loadView('guru.reports.grades_pdf', [
            'exam' => $exam->load('course'),
            'attempts' => $attempts,
            'statistics' => $statistics,
            'generated_at' => now(),
        ]);

        $filename = sprintf(
            'nilai_%s_%s.pdf',
            \Str::slug($exam->title),
            now()->format('Ymd_His')
        );

        return $pdf->download($filename);
    }

    /**
     * Display student detail report
     */
    public function studentDetail(Request $request, $studentId)
    {
        $student = \App\Models\User::findOrFail($studentId);

        // Check if student is enrolled in any of guru's courses
        $enrolledCourseIds = $student->enrollments()
            ->whereHas('course', function ($q) {
                $q->where('instructor_id', auth()->id());
            })
            ->pluck('course_id');

        if ($enrolledCourseIds->isEmpty()) {
            abort(403, 'Student not enrolled in your courses.');
        }

        $attempts = ExamAttempt::with(['exam.course'])
            ->where('user_id', $student->id)
            ->whereHas('exam.course', function ($q) {
                $q->where('instructor_id', auth()->id());
            })
            ->where('status', '!=', 'in_progress')
            ->orderBy('submitted_at', 'desc')
            ->get();

        $statistics = [
            'total_exams' => $attempts->count(),
            'completed' => $attempts->where('status', 'graded')->count(),
            'average_score' => $attempts->where('status', 'graded')->avg('score'),
            'highest_score' => $attempts->where('status', 'graded')->max('score'),
            'lowest_score' => $attempts->where('status', 'graded')->min('score'),
            'pass_count' => $attempts->where('passed', true)->count(),
            'fail_count' => $attempts->where('passed', false)->count(),
        ];

        return view('guru.reports.student-detail', compact('student', 'attempts', 'statistics'));
    }

    /**
     * Export a specific student's transcript for a course to PDF
     */
    public function exportStudentTranscriptPdf(Course $course, User $student)
    {
        abort_if(
            auth()->user()->role !== 'admin' && $course->instructor_id !== auth()->id(),
            403,
            'Anda tidak memiliki akses ke kursus ini.'
        );
        abort_unless($course->isEnrolledBy($student), 404, 'Siswa tidak terdaftar di kursus ini.');

        $course->load([
            'instructor',
            'exams' => function ($query) use ($student) {
                $query->with(['attempts' => function ($attempts) use ($student) {
                    $attempts->where('user_id', $student->id)
                        ->where('status', '!=', 'in_progress')
                        ->orderByDesc('submitted_at');
                }]);
            },
        ]);

        $pdf = Pdf::loadView('guru.reports.student_transcript_pdf', [
            'course' => $course,
            'student' => $student,
            'exams' => $course->exams,
        ]);

        $filename = sprintf(
            'transkrip_%s_%s_%s.pdf',
            \Str::slug($student->name),
            \Str::slug($course->title),
            now()->format('Ymd_His')
        );

        return $pdf->download($filename);
    }
}
