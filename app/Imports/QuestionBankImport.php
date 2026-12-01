<?php

namespace App\Imports;

use App\Models\QuestionBank;
use App\Models\QuestionBankCategory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Mews\Purifier\Facades\Purifier;

class QuestionBankImport implements ToCollection, WithHeadingRow
{
    /**
     * Batas maksimal jumlah baris per file import.
     *
     * Tujuan: mencegah satu request web memproses file sangat besar
     * (mis. 50.000 baris) yang berisiko timeout / kehabisan memori.
     * Jika melebihi batas, file TIDAK diproses dan user diminta memecah file.
     */
    public const MAX_ROWS = 2000;

    /**
     * Kolom heading yang WAJIB ada di file import.
     *
     * Header file yang salah (mis. kolom `question` bukan `question_text`)
     * membuat semua baris gagal dengan pesan membingungkan. Dengan validasi
     * heading, user hanya menerima SATU pesan jelas dan tidak ada baris
     * yang diproses.
     *
     * @var array<int, string>
     */
    protected const REQUIRED_HEADINGS = ['question_text', 'type'];

    /**
     * Huruf opsi jawaban yang didukung (A..F).
     *
     * @var array<int, string>
     */
    protected const OPTION_LETTERS = ['A', 'B', 'C', 'D', 'E', 'F'];

    /**
     * Ketika TRUE, semua validasi tetap dijalankan dan statistik dihitung,
     * tetapi TIDAK ADA data yang ditulis ke database (mode pre-check / dry-run).
     * Digunakan oleh QuestionBankController::validateImport() agar "validasi"
     * tidak lagi membuat soal ganda saat user menekan tombol Import.
     */
    public bool $dryRun = false;

    protected $errors = [];
    protected $imported = 0;
    protected $skipped = 0;
    protected $total = 0;

    /**
     * @param Collection $rows
     */
    public function collection(Collection $rows)
    {
        // ---------------------------------------------------------------
        // 0. Batas jumlah baris (dihitung sebelum memproses apa pun)
        // ---------------------------------------------------------------
        $rowCount = $rows->count();

        // ---------------------------------------------------------------
        // 0a. Validasi heading file (berjalan pada dry-run DAN import asli).
        //     Jika header tidak sesuai template, tidak ada baris diproses.
        // ---------------------------------------------------------------
        if (!$this->validateHeadings($rows)) {
            $this->total = $rowCount;

            return;
        }

        if ($rowCount > self::MAX_ROWS) {
            $this->total = $rowCount;
            $this->errors[] = sprintf(
                'File berisi %s baris, melebihi batas %s baris per import. Pecah file menjadi beberapa bagian.',
                number_format($rowCount, 0, ',', '.'),
                number_format(self::MAX_ROWS, 0, ',', '.')
            );

            return;
        }

        $processRows = function () use ($rows) {
            foreach ($rows as $index => $row) {
                $rowNumber = $index + 2; // +2 because of header row and 0-index
                $rowData = array_map(function ($v) {
                    if (is_string($v)) {
                        return trim($v);
                    }
                    return $v;
                }, $row->toArray());

                // Skip completely empty rows (prevents noisy "required" errors for trailing lines)
                $nonEmptyKeys = array_filter($rowData, function ($v) {
                    return !($v === null || $v === '');
                });
                if (empty($nonEmptyKeys)) {
                    continue;
                }

                $this->total++;

                // Normalize default_points early (accept blanks, text, comma decimals)
                $rowData['default_points'] = $this->normalizePoints($rowData['default_points'] ?? null);

                try {
                    // ---------------------------------------------------------------
                    // 1. Validasi kolom wajib (dengan pesan Bahasa Indonesia per kolom)
                    // ---------------------------------------------------------------
                    $validator = Validator::make($rowData, [
                        'type' => 'required|in:mcq_single,mcq_multiple,matching,essay',
                        'difficulty' => 'required|in:easy,medium,hard',
                        'question_text' => 'required|string',
                        'default_points' => 'nullable|numeric|min:0',
                    ], [
                        'type.required' => 'Tipe soal wajib diisi.',
                        'type.in' => 'Tipe soal tidak dikenal. Nilai valid: mcq_single, mcq_multiple, matching, essay.',
                        'difficulty.required' => 'Tingkat kesulitan wajib diisi.',
                        'difficulty.in' => 'Tingkat kesulitan tidak dikenal. Nilai valid: easy, medium, hard.',
                        'question_text.required' => 'Teks soal wajib diisi.',
                        'question_text.string' => 'Teks soal harus berupa teks.',
                        'default_points.numeric' => 'Poin default harus berupa angka.',
                        'default_points.min' => 'Poin default tidak boleh negatif.',
                    ]);

                    if ($validator->fails()) {
                        foreach ($validator->errors()->messages() as $column => $messages) {
                            $this->errors[] = $this->formatRowError($rowNumber, $column, implode(' ', $messages));
                        }
                        $this->skipped++;
                        continue;
                    }

                    // ---------------------------------------------------------------
                    // 2. Parsing opsi / jawaban / pasangan
                    //    Opsi WAJIB berbentuk [['id' => 'A', 'text' => '...'], ...]
                    //    agar identik dengan jalur input manual (QuestionBankController::store()).
                    // ---------------------------------------------------------------
                    $options = $this->parseOptions($rowData);
                    [$singleAnswer, $multipleAnswers] = $this->parseCorrectAnswers($rowData);

                    // Normalisasi kunci jawaban agar konsisten dengan id opsi.
                    $singleAnswer = $this->normalizeAnswerToOptionId($singleAnswer, $options);
                    if (is_array($multipleAnswers)) {
                        $normalizedMultiple = [];
                        foreach ($multipleAnswers as $answerValue) {
                            $normalized = $this->normalizeAnswerToOptionId((string) $answerValue, $options);
                            if ($normalized !== null && $normalized !== '') {
                                $normalizedMultiple[] = $normalized;
                            }
                        }
                        $multipleAnswers = $normalizedMultiple ? array_values(array_unique($normalizedMultiple)) : null;
                    }

                    $pairs = $this->parsePairs($rowData);
                    $tags = $this->parseTags($rowData);

                    // ---------------------------------------------------------------
                    // 3. Validasi spesifik per tipe soal
                    // ---------------------------------------------------------------
                    $typeError = $this->validateByType($rowData['type'], $options, $singleAnswer, $multipleAnswers, $pairs);
                    if ($typeError !== null) {
                        $this->errors[] = $this->formatRowError($rowNumber, $typeError[0], $typeError[1]);
                        $this->skipped++;
                        continue;
                    }

                    // ---------------------------------------------------------------
                    // 4. Simpan (DILEWATI total saat dry-run)
                    // ---------------------------------------------------------------
                    if (!$this->dryRun) {
                        $category = $this->resolveCategory($rowData['category'] ?? null);

                        QuestionBank::create([
                            'category_id' => $category ? $category->id : null,
                            'type' => $rowData['type'],
                            'difficulty' => $rowData['difficulty'],
                            // Sanitasi XSS: teks dirender mentah ({!! ... !!}) di view admin & siswa.
                            'question_text' => Purifier::clean($rowData['question_text']),
                            'options' => $options,
                            'correct_answer' => $rowData['type'] === 'mcq_single' ? $singleAnswer : null,
                            'correct_answer_multiple' => $rowData['type'] === 'mcq_multiple' ? $multipleAnswers : null,
                            'pairs' => $rowData['type'] === 'matching' ? $pairs : null,
                            'default_points' => ($rowData['default_points'] ?? null) !== null ? $rowData['default_points'] : 1,
                            'explanation' => !empty($rowData['explanation']) ? Purifier::clean($rowData['explanation']) : null,
                            'tags' => $tags,
                            'question_image' => !empty($rowData['image_url']) ? $rowData['image_url'] : null,
                            'is_active' => $this->parseBoolean($rowData['is_active'] ?? null, true),
                            'is_verified' => $this->parseBoolean($rowData['is_verified'] ?? null, false),
                            'created_by' => Auth::id(),
                        ]);
                    }

                    $this->imported++;
                } catch (\Throwable $e) {
                    $this->errors[] = "Baris {$rowNumber} — " . $e->getMessage();
                    $this->skipped++;
                }
            }
        };

        // Dry-run tidak menulis apa pun sehingga tidak perlu transaksi.
        if ($this->dryRun) {
            $processRows();

            return;
        }

        // Import sungguhan dibungkus satu transaksi: all-or-nothing per file.
        DB::transaction($processRows);
    }

    /**
     * Ambil statistik import.
     *
     * Catatan: pada mode dry-run, "imported" berarti jumlah baris VALID
     * (tidak benar-benar tersimpan) dan "skipped" berarti jumlah baris BERMASALAH.
     */
    public function getStats(): array
    {
        return [
            'imported' => $this->imported,
            'skipped' => $this->skipped,
            'errors' => $this->errors,
            'total' => $this->total,
            'dry_run' => $this->dryRun,
        ];
    }

    /**
     * Validasi heading file import.
     *
     * WithHeadingRow sudah menormalkan heading (trim + lowercase + spasi → _),
     * sehingga variasi "Question Text" / " question_text " tetap dikenali.
     * Di sini kita hanya memeriksa keberadaan kolom wajib pada baris pertama
     * hasil parsing. Jika tidak lengkap, satu pesan jelas ditambahkan dan
     * tidak ada baris yang diproses (imported tetap 0).
     *
     * Metode ini aman untuk dry-run karena tidak menulis ke database.
     */
    protected function validateHeadings(Collection $rows): bool
    {
        if ($rows->isEmpty()) {
            return true; // tidak ada baris data: biarkan alur normal (0 baris)
        }

        $headings = $this->normalizeHeadings(array_keys($rows->first()->toArray()));

        $missing = array_values(array_diff(self::REQUIRED_HEADINGS, $headings));

        if ($missing) {
            $this->errors[] = sprintf(
                'Header file tidak sesuai template. Kolom wajib yang tidak ditemukan: %s. Silakan unduh template terbaru.',
                implode(', ', $missing)
            );

            return false;
        }

        return true;
    }

    /**
     * Normalisasi nama heading: trim, lowercase, dan spasi/titik → underscore.
     *
     * @param  array<int, mixed>  $keys
     * @return array<int, string>
     */
    protected function normalizeHeadings(array $keys): array
    {
        return array_map(function ($key) {
            $key = trim((string) $key);
            $key = preg_replace('/[\s\.]+/u', '_', $key);

            return strtolower($key);
        }, $keys);
    }

    /**
     * Validasi khusus per tipe soal.
     *
     * @return array{0: string, 1: string}|null [nama_kolom, pesan] atau null jika valid.
     */
    protected function validateByType(
        string $type,
        ?array $options,
        ?string $singleAnswer,
        ?array $multipleAnswers,
        ?array $pairs
    ): ?array {
        $optionCount = is_array($options) ? count($options) : 0;
        $optionIds = $this->optionIds($options);
        $availableIds = $optionIds ? implode(', ', $optionIds) : 'tidak ada';

        if ($type === 'mcq_single') {
            if (empty($singleAnswer)) {
                return ['correct_answer', 'Soal pilihan ganda wajib memiliki jawaban benar.'];
            }
            if ($optionCount < 2) {
                return ['option_a', 'Soal pilihan ganda wajib memiliki minimal 2 opsi jawaban.'];
            }
            if (!in_array(strtoupper((string) $singleAnswer), $optionIds, true)) {
                return ['correct_answer', sprintf(
                    'Jawaban benar "%s" tidak cocok dengan opsi yang tersedia (%s).',
                    $singleAnswer,
                    $availableIds
                )];
            }
        }

        if ($type === 'mcq_multiple') {
            if (empty($multipleAnswers)) {
                return ['correct_answers', 'Soal pilihan ganda multi-jawaban wajib memiliki minimal 1 jawaban benar.'];
            }
            if ($optionCount < 2) {
                return ['option_a', 'Soal pilihan ganda multi-jawaban wajib memiliki minimal 2 opsi jawaban.'];
            }

            $invalidAnswers = array_values(array_filter(
                array_map(fn ($answer) => (string) $answer, $multipleAnswers),
                fn ($answer) => !in_array(strtoupper(trim($answer)), $optionIds, true)
            ));

            if ($invalidAnswers) {
                return ['correct_answers', sprintf(
                    'Jawaban benar "%s" tidak cocok dengan opsi yang tersedia (%s).',
                    implode(', ', $invalidAnswers),
                    $availableIds
                )];
            }
        }

        if ($type === 'matching') {
            $completePairs = is_array($pairs)
                ? count(array_filter($pairs, fn ($pair) => ($pair['left'] ?? '') !== '' && ($pair['right'] ?? '') !== ''))
                : 0;

            if ($completePairs < 2) {
                return ['pair1_left', 'Soal menjodohkan wajib memiliki minimal 2 pasangan lengkap (kiri dan kanan terisi).'];
            }
        }

        // essay: tidak wajib jawaban benar
        return null;
    }

    /**
     * Daftar id opsi (huruf besar) dari array opsi berbentuk [{id, text}, ...].
     *
     * @return array<int, string>
     */
    protected function optionIds(?array $options): array
    {
        $ids = [];

        foreach ($options ?? [] as $option) {
            if (is_array($option) && isset($option['id']) && trim((string) $option['id']) !== '') {
                $ids[] = strtoupper(trim((string) $option['id']));
            }
        }

        return $ids;
    }

    /**
     * Format error seragam: "Baris N (kolom) — pesan" atau "Baris N — pesan".
     */
    protected function formatRowError(int $rowNumber, ?string $column, string $message): string
    {
        if ($column !== null && $column !== '') {
            return "Baris {$rowNumber} ({$column}) — {$message}";
        }

        return "Baris {$rowNumber} — {$message}";
    }

    /**
     * Cari (atau buat) kategori. Saat dry-run, kategori TIDAK dibuat
     * agar pre-check benar-benar tidak menulis apa pun ke database.
     */
    protected function resolveCategory(?string $categoryName): ?QuestionBankCategory
    {
        if (empty($categoryName)) {
            return null;
        }

        if ($this->dryRun) {
            return QuestionBankCategory::where('name', $categoryName)->first();
        }

        return QuestionBankCategory::firstOrCreate(
            ['name' => $categoryName],
            [
                'slug' => \Str::slug($categoryName),
                'description' => 'Auto-created from import',
                'is_active' => true,
            ]
        );
    }

    /**
     * Parse nilai boolean dari kolom is_active/is_verified.
     * Menerima yes/no, 1/0, true/false. Nilai kosong → default.
     */
    protected function parseBoolean($value, bool $default): bool
    {
        if ($value === null || $value === '') {
            return $default;
        }

        if (is_bool($value)) {
            return $value;
        }

        $normalized = strtolower(trim((string) $value));

        if (in_array($normalized, ['yes', 'y', '1', 'true'], true)) {
            return true;
        }

        if (in_array($normalized, ['no', 'n', '0', 'false'], true)) {
            return false;
        }

        return $default;
    }

    /**
     * Parse options from JSON or column-based inputs.
     *
     * Selalu menghasilkan format yang SAMA dengan jalur input manual:
     * [['id' => 'A', 'text' => 'Jakarta'], ['id' => 'B', 'text' => 'Bandung'], ...]
     *
     * Tanpa ini, nilai radio button di halaman ujian menjadi teks opsi
     * (bukan huruf) sehingga checkAnswer() selalu false (soal selalu bernilai 0).
     */
    protected function parseOptions(array $row): ?array
    {
        if (!empty($row['options_json'])) {
            $decoded = json_decode($row['options_json'], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $normalized = $this->normalizeOptionsArray($decoded);
                if ($normalized !== null) {
                    return $normalized;
                }
            }
        }

        // Kolom option_a..option_f: id mengikuti huruf kolomnya (option_a => 'A'),
        // sehingga tetap selaras dengan correct_answer yang berisi huruf.
        $options = [];
        foreach (self::OPTION_LETTERS as $letter) {
            $key = 'option_' . strtolower($letter);
            if (isset($row[$key]) && trim((string) $row[$key]) !== '') {
                $options[] = ['id' => $letter, 'text' => trim((string) $row[$key])];
            }
        }

        if ($options) {
            return $options;
        }

        // Fallback: satu kolom "options" dipisah | ; atau ,
        if (!empty($row['options'])) {
            $parts = array_values(array_filter(
                array_map('trim', preg_split('/[|;,]+/', (string) $row['options'])),
                fn ($value) => $value !== ''
            ));

            if ($parts) {
                $options = [];
                foreach ($parts as $offset => $text) {
                    $options[] = [
                        'id' => self::OPTION_LETTERS[$offset] ?? chr(65 + $offset),
                        'text' => $text,
                    ];
                }

                return $options;
            }
        }

        return null;
    }

    /**
     * Normalisasi array opsi hasil json_decode menjadi [{id, text}, ...].
     *
     * Menerima dua bentuk input:
     * - daftar string: ['Jakarta', 'Bandung'] → id A, B, C, ...
     * - daftar objek: [['id' => 'A', 'text' => 'Jakarta'], ...] (dibiarkan)
     */
    protected function normalizeOptionsArray(array $decoded): ?array
    {
        $options = [];
        $letterIndex = 0;

        foreach ($decoded as $option) {
            if (is_array($option)) {
                $text = trim((string) ($option['text'] ?? ''));
                if ($text === '') {
                    continue;
                }

                $id = strtoupper(trim((string) ($option['id'] ?? '')));
                if ($id === '') {
                    $id = self::OPTION_LETTERS[$letterIndex] ?? chr(65 + $letterIndex);
                }

                $options[] = ['id' => $id, 'text' => $text];
            } elseif (is_string($option) || is_numeric($option)) {
                $text = trim((string) $option);
                if ($text === '') {
                    continue;
                }

                $options[] = [
                    'id' => self::OPTION_LETTERS[$letterIndex] ?? chr(65 + $letterIndex),
                    'text' => $text,
                ];
            } else {
                continue;
            }

            $letterIndex++;
        }

        return $options ?: null;
    }

    /**
     * Parse correct answers for single or multiple choice questions
     */
    protected function parseCorrectAnswers(array $row): array
    {
        $type = $row['type'] ?? null;

        $decoded = null;
        if (!empty($row['correct_answer_json'])) {
            $decoded = json_decode($row['correct_answer_json'], true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $decoded = null;
            }
        }

        if ($type === 'mcq_single') {
            if (is_array($decoded)) {
                $decoded = $decoded[0] ?? null;
            }
            if (is_string($decoded) && $decoded !== '') {
                return [trim($decoded), null];
            }
            if (!empty($row['correct_answer'])) {
                return [trim((string) $row['correct_answer']), null];
            }
            if (!empty($row['correct_answers'])) {
                $values = array_filter(array_map('trim', preg_split('/[|;,]+/', (string) $row['correct_answers'])));
                return [reset($values) ?: null, null];
            }
            return [null, null];
        }

        if ($type === 'mcq_multiple') {
            if (is_array($decoded)) {
                $filtered = array_values(array_filter($decoded, fn ($value) => $value !== null && $value !== ''));
                if ($filtered) {
                    return [null, $filtered];
                }
            }
            if (!empty($row['correct_answers'])) {
                $values = array_filter(array_map('trim', preg_split('/[|;,]+/', (string) $row['correct_answers'])));
                return [null, $values ? array_values($values) : null];
            }
        }

        return [null, null];
    }

    /**
     * Normalisasi kunci jawaban ke huruf id opsi ('A'..'F').
     *
     * Menerima:
     * - huruf / berawalan huruf: "A", "a", "A.", "A) Jakarta"
     * - teks opsi persis: "Jakarta" → id opsi yang teksnya cocok
     *
     * Jika tidak dapat dipetakan, nilai asli dikembalikan agar validateByType()
     * menolak baris dengan pesan yang jelas (bukan tersimpan lalu dinilai 0).
     */
    protected function normalizeAnswerToOptionId(?string $answer, ?array $options): ?string
    {
        if ($answer === null) {
            return null;
        }

        $answer = trim($answer);
        if ($answer === '') {
            return null;
        }

        // Bentuk huruf: "A", "a", "A.", "A)", "A - Jakarta"
        if (preg_match('/^([A-Fa-f])(?:[\s\.\)\-\:].*)?$/u', $answer, $matches) === 1) {
            return strtoupper($matches[1]);
        }

        // Bentuk teks opsi: cocokkan persis (case-insensitive) dengan teks opsi.
        foreach ($options ?? [] as $option) {
            if (!is_array($option)) {
                continue;
            }

            $text = trim((string) ($option['text'] ?? ''));
            $id = trim((string) ($option['id'] ?? ''));

            if ($text !== '' && $id !== '' && mb_strtolower($text) === mb_strtolower($answer)) {
                return strtoupper($id);
            }
        }

        return $answer;
    }

    /**
     * Parse matching pairs from either JSON or pair columns
     *
     * Format sudah konsisten dengan jalur manual ({left, right}) dan dengan
     * Question::checkAnswer() untuk tipe matching, sehingga tidak diubah.
     */
    protected function parsePairs(array $row): ?array
    {
        if (!empty($row['pairs_json'])) {
            $decoded = json_decode($row['pairs_json'], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                // normalize shape [{left,right},...]
                $normalized = [];
                foreach ($decoded as $pair) {
                    if (!empty($pair['left']) || !empty($pair['right'])) {
                        $normalized[] = [
                            'left' => trim((string)($pair['left'] ?? '')),
                            'right' => trim((string)($pair['right'] ?? '')),
                        ];
                    }
                }
                return $normalized ?: null;
            }
        }

        $pairs = [];
        for ($i = 1; $i <= 6; $i++) {
            $leftKey = "pair{$i}_left";
            $rightKey = "pair{$i}_right";
            $left = trim((string)($row[$leftKey] ?? ''));
            $right = trim((string)($row[$rightKey] ?? ''));
            if ($left !== '' || $right !== '') {
                $pairs[] = ['left' => $left, 'right' => $right];
            }
        }
        return $pairs ?: null;
    }

    /**
     * Parse comma separated tags
     */
    protected function parseTags(array $row): ?array
    {
        if (empty($row['tags'])) {
            return null;
        }

        $tags = array_filter(array_map('trim', explode(',', $row['tags'])));
        return $tags ? array_values($tags) : null;
    }

    /**
     * Normalize the points value from user input:
     * - Accepts null/empty -> returns null (will default later)
     * - Handles comma decimals and stray characters
     */
    protected function normalizePoints($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value)) {
            return (float) $value;
        }
        if (is_string($value)) {
            // Replace comma with dot, strip non-numeric except dot and minus
            $clean = preg_replace('/[^0-9\.\-]/', '', str_replace(',', '.', $value));
            if ($clean === '' || $clean === '.' || $clean === '-.') {
                return null;
            }
            if (is_numeric($clean)) {
                return (float) $clean;
            }
        }
        return null;
    }
}
