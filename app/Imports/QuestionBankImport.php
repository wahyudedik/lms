<?php

namespace App\Imports;

use App\Models\QuestionBank;
use App\Models\QuestionBankCategory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class QuestionBankImport implements ToCollection, WithHeadingRow
{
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
                // ---------------------------------------------------------------
                $options = $this->parseOptions($rowData);
                [$singleAnswer, $multipleAnswers] = $this->parseCorrectAnswers($rowData);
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
                        'question_text' => $rowData['question_text'],
                        'options' => $options,
                        'correct_answer' => $rowData['type'] === 'mcq_single' ? $singleAnswer : null,
                        'correct_answer_multiple' => $rowData['type'] === 'mcq_multiple' ? $multipleAnswers : null,
                        'pairs' => $rowData['type'] === 'matching' ? $pairs : null,
                        'default_points' => ($rowData['default_points'] ?? null) !== null ? $rowData['default_points'] : 1,
                        'explanation' => !empty($rowData['explanation']) ? $rowData['explanation'] : null,
                        'tags' => $tags,
                        'question_image' => !empty($rowData['image_url']) ? $rowData['image_url'] : null,
                        'is_active' => $this->parseBoolean($rowData['is_active'] ?? null, true),
                        'is_verified' => $this->parseBoolean($rowData['is_verified'] ?? null, false),
                        'created_by' => Auth::id(),
                    ]);
                }

                $this->imported++;
            } catch (\Exception $e) {
                $this->errors[] = "Baris {$rowNumber} — " . $e->getMessage();
                $this->skipped++;
            }
        }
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

        if ($type === 'mcq_single') {
            if (empty($singleAnswer)) {
                return ['correct_answer', 'Soal pilihan ganda wajib memiliki jawaban benar.'];
            }
            if ($optionCount < 2) {
                return ['option_a', 'Soal pilihan ganda wajib memiliki minimal 2 opsi jawaban.'];
            }
        }

        if ($type === 'mcq_multiple') {
            if (empty($multipleAnswers)) {
                return ['correct_answers', 'Soal pilihan ganda multi-jawaban wajib memiliki minimal 1 jawaban benar.'];
            }
            if ($optionCount < 2) {
                return ['option_a', 'Soal pilihan ganda multi-jawaban wajib memiliki minimal 2 opsi jawaban.'];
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
     * Parse options from JSON or column-based inputs
     */
    protected function parseOptions(array $row): ?array
    {
        if (!empty($row['options_json'])) {
            $decoded = json_decode($row['options_json'], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return array_values(array_filter($decoded, fn($value) => $value !== null && $value !== ''));
            }
        }

        $options = [];
        $optionKeys = ['option_a', 'option_b', 'option_c', 'option_d', 'option_e', 'option_f'];
        foreach ($optionKeys as $key) {
            if (!empty($row[$key])) {
                $options[] = trim($row[$key]);
            }
        }

        if (empty($options) && !empty($row['options'])) {
            $options = array_filter(array_map('trim', preg_split('/[|;,]+/', $row['options'])));
        }

        return $options ? array_values($options) : null;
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
                return [trim($row['correct_answer']), null];
            }
            if (!empty($row['correct_answers'])) {
                $values = array_filter(array_map('trim', preg_split('/[|;,]+/', $row['correct_answers'])));
                return [reset($values) ?: null, null];
            }
            return [null, null];
        }

        if ($type === 'mcq_multiple') {
            if (is_array($decoded)) {
                $filtered = array_values(array_filter($decoded, fn($value) => $value !== null && $value !== ''));
                if ($filtered) {
                    return [null, $filtered];
                }
            }
            if (!empty($row['correct_answers'])) {
                $values = array_filter(array_map('trim', preg_split('/[|;,]+/', $row['correct_answers'])));
                return [null, $values ? array_values($values) : null];
            }
        }

        return [null, null];
    }

    /**
     * Parse matching pairs from either JSON or pair columns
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
