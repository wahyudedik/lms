<?php

namespace App\Http\Controllers\Concerns;

use App\Models\ExamAttempt;
use App\Models\Question;

/**
 * Normalisasi jawaban ujian ke representasi kanonik sebelum disimpan/dinilai.
 *
 * Form ujian mengirim id opsi, tetapi data lama bisa berisi teks opsi maupun
 * format matching yang berbeda. Trait ini memusatkan logika agar controller
 * siswa dan guest tidak menduplikasi aturan.
 */
trait NormalizesExamAnswers
{
    /**
     * Normalisasi satu nilai jawaban sesuai tipe soal.
     *
     * @param  mixed  $value
     * @return mixed
     */
    protected function normalizeAnswerValue(Question $question, $value)
    {
        return $question->normalizeAnswerForStorage($value);
    }

    /**
     * Normalisasi seluruh jawaban sebuah attempt (in-place, tanpa mengubah
     * makna jawaban). Dipakai sebelum autoGrade() agar attempt yang
     * autosave-nya terjadi sebelum deploy tetap dinilai dengan benar.
     */
    protected function normalizeAttemptAnswers(ExamAttempt $attempt): void
    {
        $attempt->loadMissing('answers.question');

        foreach ($attempt->answers as $answer) {
            $question = $answer->question;

            if (! $question) {
                continue;
            }

            $original = $answer->answer;

            if ($original === null) {
                continue;
            }

            $normalized = $this->normalizeAnswerValue($question, $original);

            if ($normalized !== $original) {
                $answer->update(['answer' => $normalized]);
            }
        }

        $attempt->unsetRelation('answers');
    }
}
