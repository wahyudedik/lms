<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Perbaikan lanjutan atas backfill opsi (lihat migration 2026_12_01_000001).
 *
 * Dua celah yang ditutup:
 * 1. JSON ter-encode ganda (double-encoded) pada kolom `options`, mis.
 *    "[{\"id\":\"A\",\"text\":\"Jakarta\"}]" di-unwrap berulang sehingga
 *    tersimpan sebagai array objek [{id, text}].
 * 2. Kunci jawaban berbentuk TEKS opsi disinkronkan menjadi id opsi, mis.
 *    correct_answer "Jakarta" -> "A" bila opsi memiliki id "A" bertipe
 *    teks "Jakarta". Nilai yang sudah berupa id huruf valid (A-F) atau
 *    tidak cocok dengan opsi mana pun TIDAK diubah.
 *
 * Catatan keamanan:
 * - Memakai DB::table() (bukan model) agar tidak memicu cast/observer/event.
 * - Idempoten: hanya menulis bila benar-benar ada perubahan.
 * - Setiap chunk dibungkus transaksi terpisah.
 * - down() sengaja no-op karena konversi ini lossy (lihat migration lama).
 */
return new class extends Migration
{
    /**
     * Huruf id opsi yang dipakai berurutan (A..F, lalu fallback chr()).
     *
     * @var array<int, string>
     */
    private array $letters = ['A', 'B', 'C', 'D', 'E', 'F'];

    /**
     * Batas maksimum iterasi unwrap untuk mencegah loop tak berujung.
     */
    private int $maxUnwrap = 5;

    /**
     * Konfigurasi tabel yang diproses.
     *
     * Struktur: nama_tabel => [kolom_options, daftar_kolom_jawaban => (bool) apakah JSON].
     * `question_bank.correct_answer` adalah kolom string biasa, sedangkan
     * `questions.correct_answer` adalah kolom JSON.
     *
     * @var array<string, array{options: string, answers: array<string, bool>}>
     */
    private array $targets = [
        'question_bank' => [
            'options' => 'options',
            'answers' => [
                'correct_answer' => false,
                'correct_answer_multiple' => true,
            ],
        ],
        'questions' => [
            'options' => 'options',
            'answers' => [
                'correct_answer' => true,
                'correct_answer_multiple' => true,
            ],
        ],
    ];

    public function up(): void
    {
        $schema = DB::getSchemaBuilder();

        foreach ($this->targets as $table => $config) {
            if (! $schema->hasTable($table)) {
                continue;
            }

            $optionsColumn = $config['options'];
            $hasOptions = $schema->hasColumn($table, $optionsColumn);

            $answerColumns = [];
            foreach ($config['answers'] as $column => $isJson) {
                if ($schema->hasColumn($table, $column)) {
                    $answerColumns[$column] = $isJson;
                }
            }

            if (! $hasOptions && empty($answerColumns)) {
                continue;
            }

            $select = ['id'];
            if ($hasOptions) {
                $select[] = $optionsColumn;
            }
            foreach (array_keys($answerColumns) as $column) {
                $select[] = $column;
            }

            DB::table($table)
                ->select($select)
                ->orderBy('id')
                ->chunkById(200, function ($records) use ($table, $optionsColumn, $hasOptions, $answerColumns) {
                    DB::transaction(function () use ($records, $table, $optionsColumn, $hasOptions, $answerColumns) {
                        foreach ($records as $record) {
                            $updates = [];
                            $options = null;

                            if ($hasOptions) {
                                $rawOptions = $record->{$optionsColumn};
                                $options = $this->normalizeOptions($rawOptions);

                                if ($options !== null && $this->needsOptionsUpdate($rawOptions, $options)) {
                                    $updates[$optionsColumn] = json_encode($options, JSON_UNESCAPED_UNICODE);
                                }
                            }

                            // Jawaban hanya bisa dipetakan bila opsi sudah berbentuk [{id, text}].
                            if (! empty($options)) {
                                foreach ($answerColumns as $column => $isJson) {
                                    $newValue = $this->syncAnswerValue($record->{$column}, $options, $isJson);

                                    if ($newValue !== null) {
                                        $updates[$column] = $newValue;
                                    }
                                }
                            }

                            if (! empty($updates)) {
                                DB::table($table)
                                    ->where('id', $record->id)
                                    ->update($updates);
                            }
                        }
                    });
                });
        }
    }

    /**
     * Konversi ini LOSSY (teks opsi bisa kebetulan berupa huruf) sehingga
     * rollback tidak mengubah apa pun agar tidak merusak data.
     */
    public function down(): void
    {
        // Intentionally a no-op (lihat docblock di atas).
    }

    /**
     * Normalisasi nilai mentah kolom options menjadi array [{id, text}].
     *
     * @param  mixed  $raw
     * @return array<int, array<string, mixed>>|null
     */
    private function normalizeOptions($raw): ?array
    {
        $decoded = $this->unwrapJson($raw);

        if (! is_array($decoded)) {
            return null;
        }

        if ($this->isStringList($decoded)) {
            return $this->toIdTextArray($decoded);
        }

        if ($this->isAssocLetterMap($decoded)) {
            return $this->assocToIdText($decoded);
        }

        if ($this->isIdTextList($decoded)) {
            return $this->normalizeIdTextList($decoded);
        }

        return null;
    }

    /**
     * Unwrap JSON berlapis (double/multi-encoded) dengan batas iterasi.
     *
     * @param  mixed  $raw
     * @return mixed
     */
    private function unwrapJson($raw)
    {
        $decoded = $raw;

        for ($i = 0; $i < $this->maxUnwrap && is_string($decoded); $i++) {
            if (trim($decoded) === '') {
                break;
            }

            $next = json_decode($decoded, true);

            // Bukan JSON valid: hentikan, pertahankan string apa adanya.
            if ($next === null && json_last_error() !== JSON_ERROR_NONE) {
                break;
            }

            $decoded = $next;
        }

        return $decoded;
    }

    /**
     * Apakah nilai mentah options perlu ditulis ulang?
     */
    private function needsOptionsUpdate($raw, array $options): bool
    {
        if (! is_string($raw) || trim($raw) === '') {
            return true;
        }

        $decoded = json_decode($raw, true);

        // JSON string (double-encoded) tentu perlu ditulis ulang.
        if (is_string($decoded)) {
            return true;
        }

        return $decoded !== $options;
    }

    /**
     * Deteksi array string polos: list berurutan dan seluruh elemen string.
     */
    private function isStringList(array $value): bool
    {
        if (! $this->isList($value) || empty($value)) {
            return false;
        }

        foreach ($value as $item) {
            if (! is_string($item)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Deteksi list berisi skalar (string/number/bool) — dipakai untuk jawaban.
     */
    private function isScalarList(array $value): bool
    {
        if (! $this->isList($value) || empty($value)) {
            return false;
        }

        foreach ($value as $item) {
            if (is_array($item) || is_object($item)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Deteksi array asosiatif bergaya ['A' => 'Jakarta', 'B' => 'Bandung'].
     */
    private function isAssocLetterMap(array $value): bool
    {
        if ($this->isList($value) || empty($value)) {
            return false;
        }

        foreach ($value as $key => $item) {
            if (! is_string($key) || ! preg_match('/^[A-Za-z]$/', $key)) {
                return false;
            }
            if (! is_string($item)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Deteksi list objek yang memiliki kunci `text`.
     */
    private function isIdTextList(array $value): bool
    {
        if (! $this->isList($value) || empty($value)) {
            return false;
        }

        foreach ($value as $item) {
            if (! is_array($item) || ! array_key_exists('text', $item) || ! is_scalar($item['text'])) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<int, string>  $values
     * @return array<int, array{id: string, text: string}>
     */
    private function toIdTextArray(array $values): array
    {
        $result = [];
        $offset = 0;

        foreach ($values as $text) {
            $text = trim($text);

            if ($text === '') {
                continue;
            }

            $result[] = [
                'id' => $this->letters[$offset] ?? chr(65 + $offset),
                'text' => $text,
            ];

            $offset++;
        }

        return $result;
    }

    /**
     * @param  array<string, string>  $values
     * @return array<int, array{id: string, text: string}>
     */
    private function assocToIdText(array $values): array
    {
        $result = [];

        foreach ($values as $id => $text) {
            $text = trim($text);

            if ($text === '') {
                continue;
            }

            $result[] = [
                'id' => strtoupper((string) $id),
                'text' => $text,
            ];
        }

        return $result;
    }

    /**
     * Rapikan list [{id, text}] tanpa mengubah id yang sudah ada.
     *
     * Kunci tambahan (mis. gambar opsi) dipertahankan agar tidak ada data
     * yang hilang saat normalisasi.
     *
     * @param  array<int, array<string, mixed>>  $values
     * @return array<int, array<string, mixed>>
     */
    private function normalizeIdTextList(array $values): array
    {
        $result = [];
        $offset = 0;

        foreach ($values as $item) {
            $text = isset($item['text']) && is_scalar($item['text']) ? trim((string) $item['text']) : '';
            $id = isset($item['id']) && is_scalar($item['id']) ? trim((string) $item['id']) : '';

            if ($id === '') {
                $id = $this->letters[$offset] ?? chr(65 + $offset);
            }

            $result[] = array_merge($item, [
                'id' => $id,
                'text' => $text,
            ]);

            $offset++;
        }

        return $result;
    }

    /**
     * Petakan satu nilai jawaban ke id opsi bila cocok dengan TEKS opsi.
     *
     * Mengembalikan null bila tidak ada yang perlu/valid dipetakan.
     * Nilai yang sudah berupa id valid (atau huruf A-F) dikembalikan apa adanya.
     *
     * @param  mixed  $value
     * @param  array<int, array{id: string, text: string}>  $options
     */
    private function mapToOptionId($value, array $options): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        foreach ($options as $option) {
            if ($value === (string) $option['id']) {
                return (string) $option['id'];
            }
        }

        // Sudah berupa huruf id valid: JANGAN diubah (walau tidak ada di opsi),
        // agar nilai yang benar sejak awal tidak ikut berubah kapitalisasinya.
        if (preg_match('/^[A-Fa-f]$/', $value)) {
            return $value;
        }

        // Id sama tetapi beda kapitalisasi (mis. id opsi lowercase).
        foreach ($options as $option) {
            if (strcasecmp($value, (string) $option['id']) === 0) {
                return (string) $option['id'];
            }
        }

        // Cocok dengan teks opsi (case-insensitive + trim).
        foreach ($options as $option) {
            $text = trim((string) $option['text']);
            if ($text !== '' && strcasecmp($value, $text) === 0) {
                return (string) $option['id'];
            }
        }

        return null;
    }

    /**
     * Petakan string jawaban; mendukung format comma-separated.
     *
     * @param  array<int, array{id: string, text: string}>  $options
     * @return array<int, string>|string|null
     */
    private function mapAnswerString(string $value, array $options): array|string|null
    {
        $direct = $this->mapToOptionId($value, $options);

        if ($direct !== null) {
            return $direct;
        }

        if (str_contains($value, ',')) {
            $parts = array_filter(
                array_map('trim', explode(',', $value)),
                static fn ($part) => $part !== ''
            );

            if (count($parts) > 1) {
                $mapped = [];

                foreach ($parts as $part) {
                    $id = $this->mapToOptionId($part, $options);

                    if ($id === null) {
                        // Ada elemen tak dikenal: jangan ubah agar data tidak rusak.
                        return null;
                    }

                    $mapped[] = $id;
                }

                return $mapped;
            }
        }

        return null;
    }

    /**
     * Sinkronkan satu kolom jawaban. Mengembalikan nilai mentah BARU yang
     * harus disimpan, atau null bila tidak ada perubahan.
     *
     * @param  mixed  $raw
     * @param  array<int, array{id: string, text: string}>  $options
     */
    private function syncAnswerValue($raw, array $options, bool $isJson): ?string
    {
        if ($raw === null) {
            return null;
        }

        $rawString = (string) $raw;

        if (trim($rawString) === '') {
            return null;
        }

        $decoded = $isJson ? $this->unwrapJson($rawString) : $rawString;

        $doubleEncoded = false;
        if ($isJson) {
            $first = json_decode($rawString, true);
            $doubleEncoded = is_string($first) && $first !== $decoded;
        }

        // Array jawaban (mcq_multiple). Array berisi objek (mis. matching)
        // sengaja dilewati agar tidak merusak data.
        if (is_array($decoded)) {
            if (! $this->isScalarList($decoded)) {
                return null;
            }

            $original = array_values($decoded);
            $mapped = [];

            foreach ($original as $item) {
                $id = $this->mapToOptionId($item, $options);
                $mapped[] = $id ?? $item;
            }

            $changed = array_map('strval', $mapped) !== array_map('strval', $original);

            if (! $changed && ! $doubleEncoded) {
                return null;
            }

            return json_encode($mapped, JSON_UNESCAPED_UNICODE);
        }

        if (! is_string($decoded)) {
            return null;
        }

        $result = $this->mapAnswerString($decoded, $options);

        if ($result === null) {
            if (! $doubleEncoded) {
                return null;
            }

            $result = $decoded;
        }

        if (is_array($result)) {
            return $isJson
                ? json_encode($result, JSON_UNESCAPED_UNICODE)
                : implode(',', $result);
        }

        $resultString = (string) $result;

        if ($resultString === $decoded && ! $doubleEncoded) {
            return null;
        }

        return $isJson
            ? json_encode($resultString, JSON_UNESCAPED_UNICODE)
            : $resultString;
    }

    /**
     * Cek apakah array berupa list berurutan (kompatibel PHP < 8.1).
     */
    private function isList(array $value): bool
    {
        if (function_exists('array_is_list')) {
            return array_is_list($value);
        }

        $index = 0;

        foreach ($value as $key => $_) {
            if ($key !== $index++) {
                return false;
            }
        }

        return true;
    }
};
