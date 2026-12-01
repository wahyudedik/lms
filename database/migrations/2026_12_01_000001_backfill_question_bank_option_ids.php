<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Backfill data lama: opsi yang tersimpan sebagai array string polos
 * (mis. ["Jakarta", "Bandung", "Surabaya"]) dikonversi ke format yang
 * didukung penilaian, yaitu [{"id":"A","text":"Jakarta"}, ...].
 *
 * Latar belakang: import lama menyimpan opsi sebagai string sehingga
 * radio button di halaman ujian bernilai teks opsi (bukan huruf) dan
 * Question::checkAnswer() selalu mengembalikan false (nilai soal 0).
 *
 * Catatan keamanan:
 * - Memakai DB::table() (bukan model) agar tidak memicu observer/cast/event.
 * - correct_answer yang sudah berupa huruf TIDAK diubah.
 * - Setiap chunk dibungkus transaksi terpisah.
 */
return new class extends Migration
{
    /**
     * Huruf id opsi yang dipakai berurutan (A..Z, lalu fallback chr()).
     *
     * @var array<int, string>
     */
    private array $letters = ['A', 'B', 'C', 'D', 'E', 'F'];

    /**
     * Kolom JSON yang menyimpan opsi per tabel.
     *
     * @var array<string, string>
     */
    private array $tables = [
        'question_bank' => 'options',
        'questions' => 'options',
    ];

    public function up(): void
    {
        foreach ($this->tables as $table => $column) {
            if (!DB::getSchemaBuilder()->hasTable($table)) {
                continue;
            }

            if (!DB::getSchemaBuilder()->hasColumn($table, $column)) {
                continue;
            }

            DB::table($table)
                ->select('id', $column)
                ->orderBy('id')
                ->chunkById(200, function ($records) use ($table, $column) {
                    DB::transaction(function () use ($records, $table, $column) {
                        foreach ($records as $record) {
                            $raw = $record->{$column};

                            if (!is_string($raw) || $raw === '') {
                                continue;
                            }

                            $decoded = json_decode($raw, true);

                            if (!is_array($decoded) || !$this->isStringArray($decoded)) {
                                continue;
                            }

                            $normalized = $this->toIdTextArray($decoded);

                            DB::table($table)
                                ->where('id', $record->id)
                                ->update([
                                    $column => json_encode($normalized, JSON_UNESCAPED_UNICODE),
                                ]);
                        }
                    });
                });
        }
    }

    /**
     * Konversi ini LOSSY jika teks opsi kebetulan berupa huruf tunggal
     * (mis. ["A", "B"] bisa berarti teks "A"/"B" atau id opsi). Karena itu
     * down() sengaja dibuat no-op agar tidak merusak data secara diam-diam.
     *
     * Data hasil import lama tidak dapat dipulihkan persis ke bentuk string
     * tanpa kehilangan informasi, sehingga rollback tidak mengubah apa pun.
     */
    public function down(): void
    {
        // Intentionally a no-op (lihat docblock di atas).
    }

    /**
     * Deteksi array string polos: indeks 0 berurutan dan seluruh elemen string.
     */
    private function isStringArray(array $value): bool
    {
        if (!array_key_exists(0, $value) || !is_string($value[0])) {
            return false;
        }

        foreach ($value as $item) {
            if (!is_string($item)) {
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
};
