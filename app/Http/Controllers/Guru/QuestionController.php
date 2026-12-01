<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Concerns\ResolvesRolePrefix;
use App\Http\Controllers\Controller;
use App\Constants\AuthorizationMessages;
use App\Models\Exam;
use App\Models\Question;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Mews\Purifier\Facades\Purifier;

class QuestionController extends Controller
{
    use ResolvesRolePrefix;
    /**
     * Display a listing of questions for an exam
     */
    public function index(Exam $exam)
    {
        // Check authorization using policy - need to check exam access
        $this->authorize('view', $exam);

        $questions = $exam->questions()->orderBy('order')->get();

        return view('guru.questions.index', compact('exam', 'questions'));
    }

    /**
     * Show the form for creating a new question
     */
    public function create(Exam $exam)
    {
        // Check authorization using policy
        $this->authorize('update', $exam);
        $this->authorize('create', Question::class);

        return view('guru.questions.create', compact('exam'));
    }

    /**
     * Store a newly created question in storage
     */
    public function store(Request $request, Exam $exam)
    {
        // Check authorization using policy
        $this->authorize('update', $exam);
        $this->authorize('create', Question::class);

        // Base validation
        $rules = [
            'type' => 'required|in:mcq_single,mcq_multiple,matching,essay',
            'question_text' => 'required|string',
            'question_image' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg,webp|max:2048',
            'points' => 'required|numeric|min:0',
            'order' => 'nullable|integer',
            'explanation' => 'nullable|string',
            'teacher_notes' => 'nullable|string',
        ];

        // Add type-specific validation
        if ($request->type === 'mcq_single' || $request->type === 'mcq_multiple') {
            $rules['options'] = 'required|array|min:2';
            $rules['options.*.id'] = 'required|string';
            $rules['options.*.text'] = 'required|string';
        }

        if ($request->type === 'mcq_single') {
            $rules['correct_answer_single'] = 'required|string';
        }

        if ($request->type === 'mcq_multiple') {
            $rules['correct_answer_multiple'] = 'required|array|min:1';
            $rules['correct_answer_multiple.*'] = 'required|string';
        }

        if ($request->type === 'matching') {
            $rules['pairs'] = 'required|array|min:2';
            $rules['pairs.*.left'] = 'required|string';
            $rules['pairs.*.right'] = 'required|string';
        }

        if ($request->type === 'essay') {
            $rules['essay_grading_mode'] = 'required|in:manual,keyword,similarity';
            $rules['essay_case_sensitive'] = 'nullable|boolean';

            if ($request->essay_grading_mode === 'keyword') {
                $rules['essay_keywords'] = 'required|array|min:1';
                $rules['essay_keywords.*'] = 'required|string';
                $rules['essay_keyword_points'] = 'required|array|min:1';
                $rules['essay_keyword_points.*'] = 'required|numeric|min:0';
            }

            if ($request->essay_grading_mode === 'similarity') {
                $rules['essay_model_answer'] = 'required|string';
                $rules['essay_min_similarity'] = 'required|integer|min:0|max:100';
            }
        }

        $validated = $request->validate($rules, [
            'pairs.*.left.required' => 'Item kiri pada pasangan harus diisi.',
            'pairs.*.right.required' => 'Item kanan pada pasangan harus diisi.',
            'pairs.min' => 'Minimal harus ada 2 pasangan untuk soal menjodohkan.',
            'options.*.text.required' => 'Teks opsi harus diisi.',
            'options.min' => 'Minimal harus ada 2 opsi.',
            'correct_answer_single.required' => 'Pilih jawaban benar untuk pilihan ganda.',
            'correct_answer_multiple.required' => 'Pilih minimal satu jawaban benar.',
            'correct_answer_multiple.min' => 'Pilih minimal satu jawaban benar.',
            'essay_keywords.required' => 'Minimal harus ada 1 kata kunci untuk mode keyword matching.',
            'essay_model_answer.required' => 'Jawaban model harus diisi untuk mode similarity matching.',
        ]);

        if (isset($validated['question_text'])) {
            $validated['question_text'] = Purifier::clean($validated['question_text']);
        }

        $questionData = [
            'exam_id' => $exam->id,
            'type' => $validated['type'],
            'question_text' => $validated['question_text'],
            'points' => $validated['points'],
            'order' => $validated['order'] ?? ($exam->questions()->max('order') + 1),
            'explanation' => $validated['explanation'] ?? null,
            'teacher_notes' => $validated['teacher_notes'] ?? null,
        ];

        // Handle question image upload
        if ($request->hasFile('question_image')) {
            $path = $request->file('question_image')->store('question-images', 'public');
            $questionData['question_image'] = $path;
        }

        // Handle different question types
        if ($validated['type'] === 'mcq_single' || $validated['type'] === 'mcq_multiple') {
            $questionData['options'] = $validated['options'];

            if ($validated['type'] === 'mcq_single') {
                $questionData['correct_answer'] = $validated['correct_answer_single'];
            } else {
                $questionData['correct_answer'] = $validated['correct_answer_multiple'];
            }
        } elseif ($validated['type'] === 'matching') {
            $questionData['pairs'] = $validated['pairs'];
            $questionData['correct_answer'] = $validated['pairs'];
        } elseif ($validated['type'] === 'essay') {
            // Handle essay grading configuration
            $questionData['essay_grading_mode'] = $validated['essay_grading_mode'];
            $questionData['essay_case_sensitive'] = $request->has('essay_case_sensitive') ? true : false;

            if ($validated['essay_grading_mode'] === 'keyword') {
                $questionData['essay_keywords'] = $validated['essay_keywords'];
                $questionData['essay_keyword_points'] = $validated['essay_keyword_points'];
            } elseif ($validated['essay_grading_mode'] === 'similarity') {
                $questionData['essay_model_answer'] = $validated['essay_model_answer'];
                $questionData['essay_min_similarity'] = $validated['essay_min_similarity'];
            }
        }

        Question::create($questionData);

        return redirect()
            ->to($this->teacherRoute('exams.questions.index', $exam))
            ->with('success', 'Soal berhasil ditambahkan!');
    }

    /**
     * Show the form for editing the specified question
     */
    public function edit(Exam $exam, Question $question)
    {
        // Check authorization using policy
        $this->authorize('update', $question);

        return view('guru.questions.edit', compact('exam', 'question'));
    }

    /**
     * Update the specified question in storage
     */
    public function update(Request $request, Exam $exam, Question $question)
    {
        // Check authorization using policy
        $this->authorize('update', $question);

        // Base validation
        $rules = [
            'type' => 'required|in:mcq_single,mcq_multiple,matching,essay',
            'question_text' => 'required|string',
            'question_image' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg,webp|max:2048',
            'points' => 'required|numeric|min:0',
            'order' => 'nullable|integer',
            'explanation' => 'nullable|string',
            'teacher_notes' => 'nullable|string',
        ];

        // Add type-specific validation
        if ($request->type === 'mcq_single' || $request->type === 'mcq_multiple') {
            $rules['options'] = 'required|array|min:2';
            $rules['options.*.id'] = 'required|string';
            $rules['options.*.text'] = 'required|string';
        }

        if ($request->type === 'mcq_single') {
            $rules['correct_answer_single'] = 'required|string';
        }

        if ($request->type === 'mcq_multiple') {
            $rules['correct_answer_multiple'] = 'required|array|min:1';
            $rules['correct_answer_multiple.*'] = 'required|string';
        }

        if ($request->type === 'matching') {
            $rules['pairs'] = 'required|array|min:2';
            $rules['pairs.*.left'] = 'required|string';
            $rules['pairs.*.right'] = 'required|string';
        }

        if ($request->type === 'essay') {
            $rules['essay_grading_mode'] = 'required|in:manual,keyword,similarity';
            $rules['essay_case_sensitive'] = 'nullable|boolean';

            if ($request->essay_grading_mode === 'keyword') {
                $rules['essay_keywords'] = 'required|array|min:1';
                $rules['essay_keywords.*'] = 'required|string';
                $rules['essay_keyword_points'] = 'required|array|min:1';
                $rules['essay_keyword_points.*'] = 'required|numeric|min:0';
            }

            if ($request->essay_grading_mode === 'similarity') {
                $rules['essay_model_answer'] = 'required|string';
                $rules['essay_min_similarity'] = 'required|integer|min:0|max:100';
            }
        }

        $validated = $request->validate($rules, [
            'pairs.*.left.required' => 'Item kiri pada pasangan harus diisi.',
            'pairs.*.right.required' => 'Item kanan pada pasangan harus diisi.',
            'pairs.min' => 'Minimal harus ada 2 pasangan untuk soal menjodohkan.',
            'options.*.text.required' => 'Teks opsi harus diisi.',
            'options.min' => 'Minimal harus ada 2 opsi.',
            'correct_answer_single.required' => 'Pilih jawaban benar untuk pilihan ganda.',
            'correct_answer_multiple.required' => 'Pilih minimal satu jawaban benar.',
            'correct_answer_multiple.min' => 'Pilih minimal satu jawaban benar.',
            'essay_keywords.required' => 'Minimal harus ada 1 kata kunci untuk mode keyword matching.',
            'essay_model_answer.required' => 'Jawaban model harus diisi untuk mode similarity matching.',
        ]);

        if (isset($validated['question_text'])) {
            $validated['question_text'] = Purifier::clean($validated['question_text']);
        }

        $questionData = [
            'type' => $validated['type'],
            'question_text' => $validated['question_text'],
            'points' => $validated['points'],
            'order' => $validated['order'] ?? $question->order,
            'explanation' => $validated['explanation'] ?? null,
            'teacher_notes' => $validated['teacher_notes'] ?? null,
        ];

        // Handle question image upload
        if ($request->hasFile('question_image')) {
            // Delete old image if exists
            if ($question->question_image && Storage::disk('public')->exists($question->question_image)) {
                Storage::disk('public')->delete($question->question_image);
            }

            $path = $request->file('question_image')->store('question-images', 'public');
            $questionData['question_image'] = $path;
        }

        // Handle different question types
        if ($validated['type'] === 'mcq_single' || $validated['type'] === 'mcq_multiple') {
            $questionData['options'] = $validated['options'];

            if ($validated['type'] === 'mcq_single') {
                $questionData['correct_answer'] = $validated['correct_answer_single'];
            } else {
                $questionData['correct_answer'] = $validated['correct_answer_multiple'];
            }

            $questionData['pairs'] = null;
        } elseif ($validated['type'] === 'matching') {
            $questionData['pairs'] = $validated['pairs'];
            $questionData['correct_answer'] = $validated['pairs'];
            $questionData['options'] = null;
        } elseif ($validated['type'] === 'essay') {
            // Handle essay grading configuration
            $questionData['essay_grading_mode'] = $validated['essay_grading_mode'];
            $questionData['essay_case_sensitive'] = $request->has('essay_case_sensitive') ? true : false;

            if ($validated['essay_grading_mode'] === 'keyword') {
                $questionData['essay_keywords'] = $validated['essay_keywords'];
                $questionData['essay_keyword_points'] = $validated['essay_keyword_points'];
                // Clear similarity fields
                $questionData['essay_model_answer'] = null;
            } elseif ($validated['essay_grading_mode'] === 'similarity') {
                $questionData['essay_model_answer'] = $validated['essay_model_answer'];
                $questionData['essay_min_similarity'] = $validated['essay_min_similarity'];
                // Clear keyword fields
                $questionData['essay_keywords'] = null;
                $questionData['essay_keyword_points'] = null;
            } else {
                // Manual mode - clear all auto-grading fields
                $questionData['essay_keywords'] = null;
                $questionData['essay_keyword_points'] = null;
                $questionData['essay_model_answer'] = null;
            }

            $questionData['options'] = null;
            $questionData['pairs'] = null;
            $questionData['correct_answer'] = null;
        }

        $question->update($questionData);

        return redirect()
            ->to($this->teacherRoute('exams.questions.index', $exam))
            ->with('success', 'Soal berhasil diperbarui!');
    }

    /**
     * Remove the specified question from storage
     */
    public function destroy(Exam $exam, Question $question)
    {
        // Check authorization using policy
        $this->authorize('delete', $question);

        // Delete question image if exists
        if ($question->question_image && Storage::disk('public')->exists($question->question_image)) {
            Storage::disk('public')->delete($question->question_image);
        }

        $question->delete();

        return back()->with('success', 'Soal berhasil dihapus!');
    }

    /**
     * Reorder questions
     */
    public function reorder(Request $request, Exam $exam)
    {
        // Check authorization using policy
        $this->authorize('update', $exam);

        $validated = $request->validate([
            'question_ids' => 'required|array',
            'question_ids.*' => 'exists:questions,id',
        ]);

        foreach ($validated['question_ids'] as $index => $questionId) {
            Question::where('id', $questionId)->update(['order' => $index + 1]);
        }

        return response()->json(['success' => true, 'message' => 'Urutan soal berhasil diperbarui!']);
    }

    /**
     * Duplicate a question
     */
    public function duplicate(Exam $exam, Question $question)
    {
        // Check authorization using policy
        $this->authorize('view', $question);
        $this->authorize('create', Question::class);

        $newQuestion = $question->replicate();
        $newQuestion->order = $exam->questions()->max('order') + 1;
        $newQuestion->save();

        return back()->with('success', 'Soal berhasil diduplikasi!');
    }

    /**
     * Import questions from bank to exam.
     */
    public function importFromBank(Request $request, Exam $exam)
    {
        $this->authorize('update', $exam);

        $validated = $request->validate([
            'question_ids' => 'required|array',
            'question_ids.*' => 'integer',
        ], [
            'question_ids.required' => 'Pilih minimal satu soal dari Bank Soal.',
            'question_ids.*.integer' => 'ID soal tidak valid.',
        ]);

        $requestedIds = array_values(array_unique($validated['question_ids']));

        // Audit P1 #5 (IDOR): JANGAN hanya memakai exists:question_bank,id.
        // Hanya soal milik sendiri ATAU soal guru lain yang sudah di-share
        // (is_shared = true) yang boleh di-clone ke ujian.
        $userId = auth()->id();

        $bankQuestions = \App\Models\QuestionBank::whereIn('id', $requestedIds)
            ->where(function ($query) use ($userId) {
                $query->where('created_by', $userId)
                    ->orWhere('is_shared', true);
            })
            ->get();

        // Tolak eksplisit (bukan 500) bila ada soal yang tidak boleh diakses.
        if ($bankQuestions->count() !== count($requestedIds)) {
            return response()->json([
                'success' => false,
                'imported' => 0,
                'message' => 'Beberapa soal tidak dapat diimport karena bukan milik Anda atau tidak dibagikan (is_shared).',
            ], 403);
        }

        $nextOrder = $exam->questions()->max('order') + 1;
        $imported = 0;

        foreach ($bankQuestions as $bankQuestion) {
            $bankQuestion->cloneToExam($exam->id, $nextOrder);
            $nextOrder++;
            $imported++;
        }

        return response()->json([
            'success' => true,
            'imported' => $imported,
            'message' => "$imported soal berhasil diimport dari Bank Soal!",
        ]);
    }

    /**
     * Get questions from bank for import modal (AJAX).
     * Shows: own questions (active) + other teachers' questions (active + verified + shared)
     */
    public function getForImport()
    {
        $userId = auth()->id();

        $questions = \App\Models\QuestionBank::with(['category', 'creator'])
            ->where('is_active', true)
            ->where(function ($query) use ($userId) {
                $query->where('created_by', $userId) // soal sendiri
                    ->orWhere(function ($q) {
                        $q->where('is_shared', true)
                            ->where('is_verified', true); // soal guru lain yang shared + verified
                    });
            })
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($q) use ($userId) {
                return [
                    'id' => $q->id,
                    'question_text' => $q->question_text,
                    'type' => $q->type,
                    'difficulty' => $q->difficulty,
                    'default_points' => $q->default_points,
                    'category_id' => $q->category_id,
                    'category_name' => $q->category ? $q->category->name : null,
                    'times_used' => $q->times_used,
                    'is_own' => $q->created_by === $userId,
                    'creator_name' => $q->created_by !== $userId ? ($q->creator->name ?? 'Unknown') : null,
                ];
            });

        return response()->json([
            'success' => true,
            'questions' => $questions,
        ]);
    }
}
