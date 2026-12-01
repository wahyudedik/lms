<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class QuestionBankTemplateExport implements FromArray, WithHeadings, ShouldAutoSize, WithStyles
{
    /**
     * Definisi kolom template. Jumlah kolom ini dipakai sebagai "sumber kebenaran"
     * sehingga setiap baris contoh PASTI memiliki jumlah sel yang sama.
     *
     * Kolom di sini harus SELARAS dengan yang dibaca QuestionBankImport
     * (option_a..option_f, options_json, correct_answer, correct_answers,
     * correct_answer_json, pair1_left..pair3_right, pairs_json, dst).
     *
     * @var array<int, string>
     */
    public const COLUMNS = [
        'type',
        'difficulty',
        'question_text',
        'category',
        'option_a',
        'option_b',
        'option_c',
        'option_d',
        'option_e',
        'option_f',
        'options_json',
        'correct_answer',
        'correct_answers',
        'correct_answer_json',
        'pair1_left',
        'pair1_right',
        'pair2_left',
        'pair2_right',
        'pair3_left',
        'pair3_right',
        'pairs_json',
        'default_points',
        'explanation',
        'tags',
        'image_url',
        'is_active',
        'is_verified',
    ];

    public function headings(): array
    {
        return self::COLUMNS;
    }

    public function array(): array
    {
        // Setiap contoh didefinisikan sebagai array ASOSIATIF (nama_kolom => nilai).
        // Baris kemudian dibangun ulang mengikuti urutan COLUMNS, sehingga tidak
        // mungkin lagi bergeser ke kolom pair* meskipun ada kolom yang dikosongkan.
        $samples = [
            // ---------------------------------------------------------------
            // MCQ Single (5)
            // ---------------------------------------------------------------
            [
                'type' => 'mcq_single',
                'difficulty' => 'easy',
                'question_text' => 'What is 2+2?',
                'category' => 'Mathematics',
                'option_a' => '1',
                'option_b' => '2',
                'option_c' => '3',
                'option_d' => '4',
                'correct_answer' => 'D',
                'default_points' => '1',
                'explanation' => 'Simple addition',
                'tags' => 'math, basic',
                'is_active' => 'yes',
                'is_verified' => 'yes',
            ],
            [
                'type' => 'mcq_single',
                'difficulty' => 'easy',
                'question_text' => 'Largest planet in our solar system?',
                'category' => 'Science',
                'option_a' => 'Earth',
                'option_b' => 'Jupiter',
                'option_c' => 'Mars',
                'option_d' => 'Venus',
                'correct_answer' => 'B',
                'default_points' => '1',
                'explanation' => 'Jupiter is the largest planet.',
                'tags' => 'science, planets',
                'is_active' => 'yes',
                'is_verified' => 'no',
            ],
            [
                'type' => 'mcq_single',
                'difficulty' => 'medium',
                'question_text' => 'Capital city of Japan?',
                'category' => 'Geography',
                'option_a' => 'Kyoto',
                'option_b' => 'Tokyo',
                'option_c' => 'Osaka',
                'option_d' => 'Sapporo',
                'correct_answer' => 'B',
                'default_points' => '1',
                'explanation' => 'Tokyo is the capital of Japan.',
                'tags' => 'asia, capital',
                'is_active' => 'yes',
                'is_verified' => 'no',
            ],
            [
                'type' => 'mcq_single',
                'difficulty' => 'medium',
                'question_text' => 'HTML stands for?',
                'category' => 'Technology',
                'option_a' => 'Hyper Trainer Marking Language',
                'option_b' => 'Hyper Text Markup Language',
                'option_c' => 'Hyper Text Marketing Language',
                'option_d' => 'High Text Markup Language',
                'correct_answer' => 'B',
                'default_points' => '1',
                'explanation' => 'HTML = Hyper Text Markup Language.',
                'tags' => 'web, html',
                'is_active' => 'yes',
                'is_verified' => 'no',
            ],
            [
                'type' => 'mcq_single',
                'difficulty' => 'hard',
                'question_text' => 'Speed of light (approx) in km/s?',
                'category' => 'Physics',
                'option_a' => '3,000',
                'option_b' => '30,000',
                'option_c' => '300,000',
                'option_d' => '3,000,000',
                'correct_answer' => 'C',
                'default_points' => '1',
                'explanation' => 'Light travels ~300,000 km/s.',
                'tags' => 'physics, constants',
                'is_active' => 'yes',
                'is_verified' => 'no',
            ],

            // ---------------------------------------------------------------
            // MCQ Multiple (5) — kolom correct_answers diisi, correct_answer kosong
            // ---------------------------------------------------------------
            [
                'type' => 'mcq_multiple',
                'difficulty' => 'medium',
                'question_text' => 'Select prime numbers',
                'category' => 'Mathematics',
                'option_a' => '1',
                'option_b' => '2',
                'option_c' => '3',
                'option_d' => '4',
                'option_e' => '5',
                'correct_answers' => 'B,C,E',
                'default_points' => '2',
                'explanation' => 'Prime numbers are divisible by 1 and themselves',
                'tags' => 'math, prime',
                'is_active' => 'yes',
                'is_verified' => 'no',
            ],
            [
                'type' => 'mcq_multiple',
                'difficulty' => 'easy',
                'question_text' => 'Select even numbers',
                'category' => 'Mathematics',
                'option_a' => '1',
                'option_b' => '2',
                'option_c' => '3',
                'option_d' => '4',
                'option_e' => '5',
                'correct_answers' => 'B,D',
                'default_points' => '1',
                'explanation' => 'Even numbers are divisible by 2.',
                'tags' => 'math, even',
                'is_active' => 'yes',
                'is_verified' => 'no',
            ],
            [
                'type' => 'mcq_multiple',
                'difficulty' => 'medium',
                'question_text' => 'Select primary colors',
                'category' => 'Art',
                'option_a' => 'Red',
                'option_b' => 'Green',
                'option_c' => 'Blue',
                'option_d' => 'Yellow',
                'option_e' => 'Black',
                'correct_answers' => 'A,C,D',
                'default_points' => '2',
                'explanation' => 'Primary colors are red, blue, and yellow.',
                'tags' => 'art, colors',
                'is_active' => 'yes',
                'is_verified' => 'no',
            ],
            [
                'type' => 'mcq_multiple',
                'difficulty' => 'medium',
                'question_text' => 'Select continents',
                'category' => 'Geography',
                'option_a' => 'Asia',
                'option_b' => 'Europe',
                'option_c' => 'Africa',
                'option_d' => 'Brazil',
                'option_e' => 'Oceania',
                'correct_answers' => 'A,B,C,E',
                'default_points' => '1',
                'explanation' => 'Brazil is a country, not a continent.',
                'tags' => 'geography, continents',
                'is_active' => 'yes',
                'is_verified' => 'no',
            ],
            [
                'type' => 'mcq_multiple',
                'difficulty' => 'hard',
                'question_text' => 'Select fruits',
                'category' => 'Biology',
                'option_a' => 'Tomato',
                'option_b' => 'Apple',
                'option_c' => 'Cucumber',
                'option_d' => 'Banana',
                'option_e' => 'Potato',
                'correct_answers' => 'A,B,D',
                'default_points' => '1',
                'explanation' => 'Botanically tomato, apple, and banana are fruits.',
                'tags' => 'fruits',
                'is_active' => 'yes',
                'is_verified' => 'no',
            ],

            // ---------------------------------------------------------------
            // Matching (5) — kolom pair*_left/right diisi
            // ---------------------------------------------------------------
            [
                'type' => 'matching',
                'difficulty' => 'easy',
                'question_text' => 'Match country to capital',
                'category' => 'Geography',
                'pair1_left' => 'Indonesia',
                'pair1_right' => 'Jakarta',
                'pair2_left' => 'Japan',
                'pair2_right' => 'Tokyo',
                'pair3_left' => 'France',
                'pair3_right' => 'Paris',
                'default_points' => '1',
                'explanation' => 'Capital cities of each country.',
                'tags' => 'matching, capital',
                'is_active' => 'yes',
                'is_verified' => 'no',
            ],
            [
                'type' => 'matching',
                'difficulty' => 'medium',
                'question_text' => 'Match animal to class',
                'category' => 'Biology',
                'pair1_left' => 'Frog',
                'pair1_right' => 'Amphibian',
                'pair2_left' => 'Snake',
                'pair2_right' => 'Reptile',
                'pair3_left' => 'Cat',
                'pair3_right' => 'Mammal',
                'default_points' => '2',
                'explanation' => 'Animal classification.',
                'tags' => 'biology, animals',
                'is_active' => 'yes',
                'is_verified' => 'no',
            ],
            [
                'type' => 'matching',
                'difficulty' => 'medium',
                'question_text' => 'Match language to country',
                'category' => 'Language',
                'pair1_left' => 'Spanish',
                'pair1_right' => 'Spain',
                'pair2_left' => 'Japanese',
                'pair2_right' => 'Japan',
                'pair3_left' => 'Arabic',
                'pair3_right' => 'Saudi Arabia',
                'default_points' => '1',
                'explanation' => 'Language spoken in each country.',
                'tags' => 'language',
                'is_active' => 'yes',
                'is_verified' => 'no',
            ],
            [
                'type' => 'matching',
                'difficulty' => 'hard',
                'question_text' => 'Match symbol to field',
                'category' => 'General Knowledge',
                'pair1_left' => 'π',
                'pair1_right' => 'Mathematics',
                'pair2_left' => 'H2O',
                'pair2_right' => 'Chemistry',
                'pair3_left' => 'CPU',
                'pair3_right' => 'Computing',
                'default_points' => '1',
                'explanation' => 'Symbols used in various fields.',
                'tags' => 'symbols',
                'is_active' => 'yes',
                'is_verified' => 'no',
            ],
            [
                'type' => 'matching',
                'difficulty' => 'easy',
                'question_text' => 'Match color to example object',
                'category' => 'Art',
                'pair1_left' => 'Green',
                'pair1_right' => 'Leaf',
                'pair2_left' => 'Blue',
                'pair2_right' => 'Sky',
                'pair3_left' => 'Yellow',
                'pair3_right' => 'Banana',
                'default_points' => '1',
                'explanation' => 'Common colors of objects.',
                'tags' => 'colors',
                'is_active' => 'yes',
                'is_verified' => 'no',
            ],

            // ---------------------------------------------------------------
            // Essay (5) — tidak butuh jawaban; default_points & explanation terisi
            // ---------------------------------------------------------------
            [
                'type' => 'essay',
                'difficulty' => 'hard',
                'question_text' => 'Explain photosynthesis',
                'category' => 'Biology',
                'default_points' => '5',
                'explanation' => 'Process by which plants make food',
                'tags' => 'biology, science',
                'is_active' => 'yes',
                'is_verified' => 'yes',
            ],
            [
                'type' => 'essay',
                'difficulty' => 'easy',
                'question_text' => 'Describe your favorite hobby',
                'category' => 'General',
                'default_points' => '5',
                'explanation' => 'Reflective essay question.',
                'tags' => 'personal',
                'is_active' => 'yes',
                'is_verified' => 'no',
            ],
            [
                'type' => 'essay',
                'difficulty' => 'medium',
                'question_text' => 'Why is data privacy important?',
                'category' => 'Technology',
                'default_points' => '5',
                'explanation' => 'Discuss privacy risks and protection.',
                'tags' => 'privacy, data',
                'is_active' => 'yes',
                'is_verified' => 'no',
            ],
            [
                'type' => 'essay',
                'difficulty' => 'medium',
                'question_text' => 'How do volcanoes form?',
                'category' => 'Geography',
                'default_points' => '5',
                'explanation' => 'Explain tectonic plate movement.',
                'tags' => 'volcano',
                'is_active' => 'yes',
                'is_verified' => 'no',
            ],
            [
                'type' => 'essay',
                'difficulty' => 'hard',
                'question_text' => 'Discuss impacts of globalization',
                'category' => 'Economy',
                'default_points' => '5',
                'explanation' => 'Analyze economic, social, and cultural impacts.',
                'tags' => 'globalization',
                'is_active' => 'yes',
                'is_verified' => 'no',
            ],

            // ---------------------------------------------------------------
            // Contoh tambahan: variasi kolom "baru" yang juga dibaca import
            // (option_f, options_json, correct_answer_json, pairs_json).
            // Baris-baris ini membuktikan template == skema import.
            // ---------------------------------------------------------------
            [
                'type' => 'mcq_single',
                'difficulty' => 'medium',
                'question_text' => 'Which of these is NOT a primary color?',
                'category' => 'Art',
                'option_a' => 'Red',
                'option_b' => 'Blue',
                'option_c' => 'Yellow',
                'option_d' => 'Green',
                'option_e' => 'Orange',
                'option_f' => 'Purple',
                'correct_answer' => 'F',
                'default_points' => '1',
                'explanation' => 'Purple is a secondary color; primary colors are red, blue, yellow.',
                'tags' => 'art, colors',
                'is_active' => 'yes',
                'is_verified' => 'no',
            ],
            [
                'type' => 'mcq_single',
                'difficulty' => 'easy',
                'question_text' => 'Ibu kota Indonesia? (contoh options_json)',
                'category' => 'Geography',
                'options_json' => '[{"id":"A","text":"Jakarta"},{"id":"B","text":"Bandung"},{"id":"C","text":"Surabaya"}]',
                'correct_answer_json' => '["A"]',
                'default_points' => '1',
                'explanation' => 'Jakarta adalah ibu kota Indonesia.',
                'tags' => 'capital, indonesia',
                'is_active' => 'yes',
                'is_verified' => 'no',
            ],
            [
                'type' => 'mcq_multiple',
                'difficulty' => 'medium',
                'question_text' => 'Pilih bilangan prima (contoh options_json + correct_answer_json)',
                'category' => 'Mathematics',
                'options_json' => '[{"id":"A","text":"2"},{"id":"B","text":"4"},{"id":"C","text":"5"},{"id":"D","text":"9"}]',
                'correct_answer_json' => '["A","C"]',
                'default_points' => '2',
                'explanation' => '2 dan 5 adalah bilangan prima.',
                'tags' => 'math, prime',
                'is_active' => 'yes',
                'is_verified' => 'no',
            ],
            [
                'type' => 'matching',
                'difficulty' => 'easy',
                'question_text' => 'Jodohkan negara dengan ibu kota (contoh pairs_json)',
                'category' => 'Geography',
                'pairs_json' => '[{"left":"Indonesia","right":"Jakarta"},{"left":"Japan","right":"Tokyo"},{"left":"France","right":"Paris"}]',
                'default_points' => '1',
                'explanation' => 'Matching via pairs_json.',
                'tags' => 'matching, capital',
                'is_active' => 'yes',
                'is_verified' => 'no',
            ],
        ];

        return array_map(fn (array $sample) => $this->buildRow($sample), $samples);
    }

    /**
     * Bangun satu baris dengan urutan & panjang PERSIS mengikuti COLUMNS.
     * Kolom yang tidak didefinisikan pada $sample akan diisi string kosong.
     *
     * @param  array<string, mixed>  $sample
     * @return array<int, mixed>
     */
    protected function buildRow(array $sample): array
    {
        return array_map(
            fn (string $column) => $sample[$column] ?? '',
            self::COLUMNS
        );
    }

    public function styles(Worksheet $sheet)
    {
        $lastColumn = $this->columnLetter(count(self::COLUMNS));

        $sheet->getStyle("A1:{$lastColumn}1")->getFont()->setBold(true);
        $sheet->getStyle("A1:{$lastColumn}1")->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFE3F2FD');
        $sheet->freezePane('A2');
        $sheet->getStyle("A1:{$lastColumn}100")->getAlignment()->setWrapText(true);

        return [];
    }

    /**
     * Konversi indeks kolom (1-based) menjadi huruf kolom Excel (mis. 23 → W).
     */
    protected function columnLetter(int $index): string
    {
        $letter = '';

        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $letter = chr(65 + $mod) . $letter;
            $index = intdiv($index - 1, 26);
        }

        return $letter;
    }
}
