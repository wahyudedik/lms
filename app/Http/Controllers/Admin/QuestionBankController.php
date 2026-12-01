<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Exports\QuestionBankTemplateExport;
use App\Models\QuestionBank;
use App\Models\QuestionBankCategory;
use App\Models\QuestionBankImportHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use App\Exports\QuestionBankExport;
use App\Exports\QuestionBankPdfExport;
use App\Exports\QuestionBankJsonExport;
use App\Imports\QuestionBankImport;
use App\Jobs\ProcessQuestionBankImport;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Auth;
use Mews\Purifier\Facades\Purifier;

class QuestionBankController extends Controller
{
    /**
     * Display a listing of the question bank
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', QuestionBank::class);

        // Mode cards = grid kategori (default); mode list = daftar soal / drill-down.
        $mode = ($request->filled('category_id') || $request->filled('search') || $request->input('view') === 'list')
            ? 'list'
            : 'cards';

        // Daftar nama kategori (semua status) untuk panduan di modal import,
        // agar user tahu kategori mana yang sudah ada dan akan dipakai ulang.
        $categoryNames = QuestionBankCategory::orderBy('name')->pluck('name');

        $questions = null;
        $activeCategory = null;
        $typeBreakdown = [];
        $verifiedCounts = [];
        $uncategorizedCount = 0;
        $totalQuestions = 0;
        $sortBy = 'created_at';
        $sortOrder = 'desc';
        $categories = collect();

        if ($mode === 'cards') {
            // Grid kategori: hierarki FLAT → hanya kategori root yang jadi card,
            // sub-kategori ditampilkan sebagai chip (eager load children, tanpa N+1).
            $categories = QuestionBankCategory::query()
                ->whereNull('parent_id')
                ->withCount('questions')
                ->with('children')
                ->orderBy('order')
                ->orderBy('name')
                ->get();

            // Breakdown per tipe dalam SATU query agregat (hindari N+1).
            $typeRows = QuestionBank::query()
                ->selectRaw('category_id, type, COUNT(*) as total')
                ->groupBy('category_id', 'type')
                ->get();

            foreach ($typeRows as $row) {
                $key = $row->category_id === null ? 'none' : $row->category_id;
                $typeBreakdown[$key][$row->type] = (int) $row->total;
            }

            // Total & jumlah tanpa kategori diturunkan dari agregat yang sama (tanpa query tambahan).
            $totalQuestions = (int) $typeRows->sum('total');
            $uncategorizedCount = (int) array_sum($typeBreakdown['none'] ?? []);

            // Count terverifikasi per kategori dalam satu query.
            $verifiedRows = QuestionBank::query()
                ->selectRaw('category_id, COUNT(*) as total')
                ->where('is_verified', true)
                ->groupBy('category_id')
                ->get();

            foreach ($verifiedRows as $row) {
                $verifiedCounts[$row->category_id === null ? 'none' : $row->category_id] = (int) $row->total;
            }

        } else {
            $query = QuestionBank::with(['category', 'creator']);

            // Search
            if ($request->filled('search')) {
                $query->search($request->search);
            }

            // Filter by category (mendukung category_id=none untuk soal tanpa kategori)
            if ($request->filled('category_id')) {
                if ($request->input('category_id') === 'none') {
                    $query->whereNull('category_id');
                } else {
                    $query->where('category_id', $request->input('category_id'));
                }
            }

            // Filter by type
            if ($request->filled('type')) {
                $query->where('type', $request->type);
            }

            // Filter by difficulty
            if ($request->filled('difficulty')) {
                $query->where('difficulty', $request->difficulty);
            }

            // Filter by status
            if ($request->filled('status')) {
                if ($request->status === 'active') {
                    $query->where('is_active', true);
                } elseif ($request->status === 'inactive') {
                    $query->where('is_active', false);
                }
            }

            // Filter by verification
            if ($request->filled('verified')) {
                $query->where('is_verified', $request->verified === 'yes');
            }

            // Sort — whitelist ketat agar tidak ada injeksi kolom / error 500.
            $allowedSort = ['created_at', 'updated_at', 'type', 'difficulty', 'points', 'default_points'];
            $sortBy = in_array($request->get('sort_by'), $allowedSort, true)
                ? $request->get('sort_by')
                : 'created_at';
            $sortOrder = strtolower((string) $request->get('sort_order', 'desc')) === 'asc' ? 'asc' : 'desc';
            $query->orderBy($sortBy, $sortOrder);

            $questions = $query->paginate(20)->withQueryString();

            // Kategori untuk dropdown filter (semua status agar bisa dipilih lagi).
            $categories = QuestionBankCategory::orderBy('order')->orderBy('name')->get();

            if ($request->filled('category_id') && $request->input('category_id') !== 'none') {
                $activeCategory = $categories->firstWhere('id', (int) $request->input('category_id'));
            }
        }

        return view('admin.question-bank.index', compact(
            'mode',
            'questions',
            'categories',
            'categoryNames',
            'typeBreakdown',
            'verifiedCounts',
            'uncategorizedCount',
            'totalQuestions',
            'activeCategory',
            'sortBy',
            'sortOrder'
        ));
    }

    /**
     * Show the form for creating a new question
     */
    public function create()
    {
        $this->authorize('create', QuestionBank::class);

        $categories = QuestionBankCategory::active()->with('parent')->orderBy('name')->get();
        return view('admin.question-bank.create', compact('categories'));
    }

    /**
     * Store a newly created question in storage
     */
    public function store(Request $request)
    {
        $this->authorize('create', QuestionBank::class);

        $rules = [
            'category_id' => 'nullable|exists:question_bank_categories,id',
            'type' => 'required|in:mcq_single,mcq_multiple,matching,essay',
            'question_text' => 'required|string',
            'question_image' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg|max:2048',
            'difficulty' => 'required|in:easy,medium,hard',
            'tags' => 'nullable|string',
            'default_points' => 'required|numeric|min:0.01',
            'explanation' => 'nullable|string',
            'teacher_notes' => 'nullable|string',
        ];

        // Type-specific validation
        if ($request->type === 'mcq_single' || $request->type === 'mcq_multiple') {
            $rules['options'] = 'required|array|min:2';
            $rules['options.*.text'] = 'required|string';

            if ($request->type === 'mcq_single') {
                // View sends correct_answer_single; validate that field directly
                $rules['correct_answer_single'] = 'required|string';
            } else {
                $rules['correct_answer_multiple'] = 'required|array|min:1';
                $rules['correct_answer_multiple.*'] = 'required|string';
            }
        }

        if ($request->type === 'matching') {
            $rules['pairs'] = 'required|array|min:2';
            $rules['pairs.*.left'] = 'required|string';
            $rules['pairs.*.right'] = 'required|string';
        }

        if ($request->type === 'essay') {
            $rules['essay_grading_mode'] = 'required|in:manual,keyword,similarity';

            if ($request->essay_grading_mode === 'keyword') {
                // View sends flat arrays: essay_keywords[] and essay_keyword_points[]
                $rules['essay_keywords']         = 'required|array|min:1';
                $rules['essay_keywords.*']       = 'required|string';
                $rules['essay_keyword_points']   = 'required|array|min:1';
                $rules['essay_keyword_points.*'] = 'required|numeric|min:0';
            }

            if ($request->essay_grading_mode === 'similarity') {
                $rules['essay_model_answer']   = 'required|string';
                $rules['essay_min_similarity'] = 'required|numeric|min:0|max:100';
            }
        }

        $validated = $request->validate($rules, [
            'correct_answer_single.required'   => 'Jawaban benar wajib dipilih.',
            'correct_answer_multiple.required' => 'Pilih minimal satu jawaban benar.',
            'options.required'                 => 'Opsi jawaban wajib diisi.',
            'options.*.text.required'          => 'Teks setiap opsi wajib diisi.',
            'pairs.required'                   => 'Pasangan jawaban wajib diisi.',
            'pairs.*.left.required'            => 'Kolom kiri pasangan wajib diisi.',
            'pairs.*.right.required'           => 'Kolom kanan pasangan wajib diisi.',
            'essay_keywords.required'          => 'Minimal satu kata kunci wajib diisi.',
            'essay_keywords.*.required'        => 'Kata kunci tidak boleh kosong.',
            'essay_keyword_points.required'    => 'Poin kata kunci wajib diisi.',
            'essay_keyword_points.*.required'  => 'Poin tidak boleh kosong.',
        ]);

        if (isset($validated['question_text'])) {
            $validated['question_text'] = Purifier::clean($validated['question_text']);
        }

        // Handle image upload
        if ($request->hasFile('question_image')) {
            $validated['question_image'] = $request->file('question_image')->store('questions', 'public');
        }

        // Parse tags
        if ($request->filled('tags')) {
            $validated['tags'] = array_map('trim', explode(',', $request->tags));
        }

        // Transform options from [{id: 'A', text: '...'}, ...] to [['id' => 'A', 'text' => '...'], ...]
        if (in_array($request->type, ['mcq_single', 'mcq_multiple']) && $request->has('options')) {
            $validated['options'] = collect($request->options)
                ->filter(fn ($opt) => !empty($opt['text']))
                ->values()
                ->map(fn ($opt) => ['id' => $opt['id'] ?? '', 'text' => $opt['text']])
                ->toArray();
        }

        // Map correct_answer_single → correct_answer (model field name)
        if ($request->type === 'mcq_single') {
            $validated['correct_answer'] = $validated['correct_answer_single'] ?? '';
            unset($validated['correct_answer_single']);
        }

        $validated['created_by'] = auth()->id();
        $validated['is_active'] = $request->has('is_active');

        $question = QuestionBank::create($validated);

        return redirect()
            ->route('admin.question-bank.show', $question)
            ->with('success', 'Question added to bank successfully!');
    }

    /**
     * Display the specified question
     */
    public function show(QuestionBank $questionBank)
    {
        $this->authorize('view', $questionBank);

        $questionBank->load(['category', 'creator', 'examQuestions.exam']);
        return view('admin.question-bank.show', compact('questionBank'));
    }

    /**
     * Show the form for editing the specified question
     */
    public function edit(QuestionBank $questionBank)
    {
        $this->authorize('update', $questionBank);

        $categories = QuestionBankCategory::active()->with('parent')->orderBy('name')->get();
        return view('admin.question-bank.edit', compact('questionBank', 'categories'));
    }

    /**
     * Update the specified question in storage
     */
    public function update(Request $request, QuestionBank $questionBank)
    {
        $this->authorize('update', $questionBank);

        // Same validation as store
        $rules = [
            'category_id' => 'nullable|exists:question_bank_categories,id',
            'type' => 'required|in:mcq_single,mcq_multiple,matching,essay',
            'question_text' => 'required|string',
            'question_image' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg|max:2048',
            'difficulty' => 'required|in:easy,medium,hard',
            'tags' => 'nullable|string',
            'default_points' => 'required|numeric|min:0.01',
            'explanation' => 'nullable|string',
            'teacher_notes' => 'nullable|string',
        ];

        // Type-specific validation (same as store)
        if ($request->type === 'mcq_single' || $request->type === 'mcq_multiple') {
            $rules['options'] = 'required|array|min:2';
            $rules['options.*.text'] = 'required|string';

            if ($request->type === 'mcq_single') {
                // View sends correct_answer_single; validate that field directly
                $rules['correct_answer_single'] = 'required|string';
            } else {
                $rules['correct_answer_multiple'] = 'required|array|min:1';
                $rules['correct_answer_multiple.*'] = 'required|string';
            }
        }

        if ($request->type === 'matching') {
            $rules['pairs'] = 'required|array|min:2';
            $rules['pairs.*.left'] = 'required|string';
            $rules['pairs.*.right'] = 'required|string';
        }

        if ($request->type === 'essay') {
            $rules['essay_grading_mode'] = 'required|in:manual,keyword,similarity';

            if ($request->essay_grading_mode === 'keyword') {
                $rules['essay_keywords']         = 'required|array|min:1';
                $rules['essay_keywords.*']       = 'required|string';
                $rules['essay_keyword_points']   = 'required|array|min:1';
                $rules['essay_keyword_points.*'] = 'required|numeric|min:0';
            }

            if ($request->essay_grading_mode === 'similarity') {
                $rules['essay_model_answer']   = 'required|string';
                $rules['essay_min_similarity'] = 'required|numeric|min:0|max:100';
            }
        }

        $validated = $request->validate($rules, [
            'correct_answer_single.required'   => 'Jawaban benar wajib dipilih.',
            'correct_answer_multiple.required' => 'Pilih minimal satu jawaban benar.',
            'options.required'                 => 'Opsi jawaban wajib diisi.',
            'options.*.text.required'          => 'Teks setiap opsi wajib diisi.',
            'pairs.required'                   => 'Pasangan jawaban wajib diisi.',
            'pairs.*.left.required' => 'Kolom kiri pasangan wajib diisi.',
            'pairs.*.right.required' => 'Kolom kanan pasangan wajib diisi.',
        ]);

        if (isset($validated['question_text'])) {
            $validated['question_text'] = Purifier::clean($validated['question_text']);
        }

        // Handle image upload
        if ($request->hasFile('question_image')) {
            // Delete old image
            if ($questionBank->question_image) {
                Storage::disk('public')->delete($questionBank->question_image);
            }
            $validated['question_image'] = $request->file('question_image')->store('questions', 'public');
        }

        // Parse tags
        if ($request->filled('tags')) {
            $validated['tags'] = array_map('trim', explode(',', $request->tags));
        }

        // Transform options from [{id: 'A', text: '...'}, ...] to [['id' => 'A', 'text' => '...'], ...]
        if (in_array($request->type, ['mcq_single', 'mcq_multiple']) && $request->has('options')) {
            $validated['options'] = collect($request->options)
                ->filter(fn ($opt) => !empty($opt['text']))
                ->values()
                ->map(fn ($opt) => ['id' => $opt['id'] ?? '', 'text' => $opt['text']])
                ->toArray();
        }

        // Map correct_answer_single → correct_answer (model field name)
        if ($request->type === 'mcq_single') {
            $validated['correct_answer'] = $validated['correct_answer_single'] ?? '';
            unset($validated['correct_answer_single']);
        }

        $validated['is_active'] = $request->has('is_active');

        $questionBank->update($validated);

        return redirect()
            ->route('admin.question-bank.show', $questionBank)
            ->with('success', 'Question updated successfully!');
    }

    /**
     * Remove the specified question from storage
     */
    public function destroy(QuestionBank $questionBank)
    {
        $this->authorize('delete', $questionBank);

        // Delete image if exists
        if ($questionBank->question_image) {
            Storage::disk('public')->delete($questionBank->question_image);
        }

        $questionBank->delete();

        return redirect()
            ->route('admin.question-bank.index')
            ->with('success', 'Question deleted from bank!');
    }

    /**
     * Toggle verification status
     */
    public function toggleVerification(QuestionBank $questionBank)
    {
        $this->authorize('update', $questionBank);

        $questionBank->is_verified = !$questionBank->is_verified;
        $questionBank->save();

        $status = $questionBank->is_verified ? 'verified' : 'unverified';
        return back()->with('success', "Question marked as {$status}!");
    }

    /**
     * Duplicate question
     */
    public function duplicate(QuestionBank $questionBank)
    {
        $this->authorize('view', $questionBank);
        $this->authorize('create', QuestionBank::class);

        $newQuestion = $questionBank->replicate();
        $newQuestion->question_text = $questionBank->question_text . ' (Copy)';
        $newQuestion->times_used = 0;
        $newQuestion->average_score = null;
        $newQuestion->times_correct = 0;
        $newQuestion->times_incorrect = 0;
        $newQuestion->is_verified = false;
        $newQuestion->save();

        return redirect()
            ->route('admin.question-bank.edit', $newQuestion)
            ->with('success', 'Question duplicated! You can now edit it.');
    }

    /**
     * Show statistics dashboard
     */
    public function statistics()
    {
        $this->authorize('viewAny', QuestionBank::class);

        $stats = [
            'total' => QuestionBank::count(),
            'active' => QuestionBank::where('is_active', true)->count(),
            'verified' => QuestionBank::where('is_verified', true)->count(),
            'by_type' => QuestionBank::selectRaw('type, COUNT(*) as count')
                ->groupBy('type')
                ->pluck('count', 'type'),
            'by_difficulty' => QuestionBank::selectRaw('difficulty, COUNT(*) as count')
                ->groupBy('difficulty')
                ->pluck('count', 'difficulty'),
            'by_category' => QuestionBankCategory::withCount('questions')
                ->having('questions_count', '>', 0)
                ->get(),
            'most_used' => QuestionBank::where('times_used', '>', 0)
                ->orderBy('times_used', 'desc')
                ->limit(10)
                ->get(),
            'best_performing' => QuestionBank::whereNotNull('average_score')
                ->where('times_used', '>=', 5)
                ->orderBy('average_score', 'desc')
                ->limit(10)
                ->get(),
            'worst_performing' => QuestionBank::whereNotNull('average_score')
                ->where('times_used', '>=', 5)
                ->orderBy('average_score', 'asc')
                ->limit(10)
                ->get(),
        ];

        return view('admin.question-bank.statistics', compact('stats'));
    }

    /**
     * Get questions for import modal (AJAX)
     */
    public function getForImport()
    {
        $this->authorize('viewAny', QuestionBank::class);

        $questions = QuestionBank::with('category')
            ->where('is_active', true)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($q) {
                return [
                    'id' => $q->id,
                    'question_text' => $q->question_text,
                    'type' => $q->type,
                    'difficulty' => $q->difficulty,
                    'default_points' => $q->default_points,
                    'category_id' => $q->category_id,
                    'category_name' => $q->category ? $q->category->name : null,
                    'times_used' => $q->times_used,
                ];
            });

        return response()->json([
            'success' => true,
            'questions' => $questions,
        ]);
    }

    /**
     * Get random questions for AJAX
     */
    public function getRandom(Request $request)
    {
        $this->authorize('viewAny', QuestionBank::class);

        $request->validate([
            'category_id' => 'nullable|exists:question_bank_categories,id',
            'easy' => 'required|integer|min:0',
            'medium' => 'required|integer|min:0',
            'hard' => 'required|integer|min:0',
        ]);

        $questions = collect();

        $baseQuery = QuestionBank::active();
        if ($request->filled('category_id')) {
            $baseQuery = $baseQuery->where('category_id', $request->category_id);
        }

        if ($request->easy > 0) {
            $easy = (clone $baseQuery)->where('difficulty', 'easy')
                ->inRandomOrder()
                ->limit($request->easy)
                ->get();
            $questions = $questions->concat($easy);
        }

        if ($request->medium > 0) {
            $medium = (clone $baseQuery)->where('difficulty', 'medium')
                ->inRandomOrder()
                ->limit($request->medium)
                ->get();
            $questions = $questions->concat($medium);
        }

        if ($request->hard > 0) {
            $hard = (clone $baseQuery)->where('difficulty', 'hard')
                ->inRandomOrder()
                ->limit($request->hard)
                ->get();
            $questions = $questions->concat($hard);
        }

        return response()->json([
            'success' => true,
            'questions' => $questions,
            'count' => $questions->count(),
        ]);
    }

    /**
     * Export question bank (supports multiple formats)
     */
    public function export(Request $request)
    {
        $this->authorize('viewAny', QuestionBank::class);

        $filters = $request->only(['category_id', 'type', 'difficulty', 'is_verified', 'is_active']);
        $format = $request->get('format', 'excel'); // excel, pdf, json

        $timestamp = date('Y-m-d-His');
        $filename = 'question-bank-' . $timestamp;

        switch ($format) {
            case 'pdf':
                return (new QuestionBankPdfExport($filters))->download($filename . '.pdf');

            case 'json':
                $data = (new QuestionBankJsonExport($filters))->export();
                return response()->json($data)
                    ->header('Content-Disposition', 'attachment; filename="' . $filename . '.json"');

            case 'excel':
            default:
                return Excel::download(new QuestionBankExport($filters), $filename . '.xlsx');
        }
    }

    /**
     * Import questions from Excel (with optional queuing)
     */
    public function import(Request $request)
    {
        $this->authorize('import', QuestionBank::class);

        $request->validate([
            'file' => 'required|mimes:xlsx,xls,csv|max:10240', // 10MB max
            'use_queue' => 'nullable|boolean',
        ]);

        $file = $request->file('file');
        $useQueue = $request->boolean('use_queue');

        // Create import history record
        $importHistory = QuestionBankImportHistory::create([
            'user_id' => Auth::id(),
            'filename' => $file->getClientOriginalName(),
            'file_size' => $file->getSize(),
            'status' => 'pending',
        ]);

        if ($useQueue) {
            // Store file temporarily
            $path = $file->store('temp-imports');
            $importHistory->update(['file_path' => $path]);

            // Dispatch to queue
            ProcessQuestionBankImport::dispatch($importHistory, $path);

            return redirect()->back()->with('success', 'Import queued successfully! Check import history for progress.');
        } else {
            // Process immediately
            try {
                $importHistory->markAsProcessing();

                $import = new QuestionBankImport();
                Excel::import($import, $file);

                $stats = $import->getStats();
                $importHistory->markAsCompleted($stats);

                if ($stats['imported'] > 0) {
                    $message = "{$stats['imported']} questions imported successfully.";

                    if ($stats['skipped'] > 0) {
                        $message .= " {$stats['skipped']} questions were skipped.";
                    }

                    return redirect()->back()->with('success', $message);
                } else {
                    return redirect()->back()->with('error', 'No questions were imported. ' . implode(' ', $stats['errors']));
                }
            } catch (\Exception $e) {
                $importHistory->markAsFailed($e->getMessage());
                return redirect()->back()->with('error', 'Import failed: ' . $e->getMessage());
            }
        }
    }

    /**
     * Download import template.
     *
     * Untuk CSV, skema kolom diambil langsung dari QuestionBankTemplateExport::COLUMNS
     * agar CSV dan XLSX SELALU identik (23 kolom, termasuk pair1_left..pair3_right).
     */
    public function downloadTemplate(Request $request)
    {
        $this->authorize('import', QuestionBank::class);

        $format = strtolower($request->get('format', 'excel'));
        $export = new QuestionBankTemplateExport();

        if ($format === 'excel' || $format === 'xlsx') {
            return Excel::download($export, 'question-bank-import-template.xlsx');
        }

        // Baris pertama = headings, sisanya = baris contoh dari export yang sama.
        $rows = array_merge([$export->headings()], $export->array());

        $filename = 'question-bank-import-template.csv';
        $handle = fopen('php://temp', 'r+');

        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return response($csv, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * Pre-check (dry-run) import file sebelum import asli.
     *
     * PENTING: method ini TIDAK menulis apa pun ke database — tidak membuat soal
     * maupun kategori dan tidak membuat record riwayat import. Sebelumnya method
     * ini menjalankan import sungguhan sehingga data menjadi GANDA ketika user
     * kemudian menekan tombol Import.
     */
    public function validateImport(Request $request)
    {
        $this->authorize('import', QuestionBank::class);

        $request->validate([
            'file' => 'required|mimes:xlsx,xls,csv|max:10240',
        ]);

        try {
            $import = new QuestionBankImport();
            $import->dryRun = true;
            Excel::import($import, $request->file('file'));

            $stats = $import->getStats();

            $validRows = $stats['imported'];
            $invalidRows = $stats['skipped'];

            return response()->json([
                'success' => true,
                'dry_run' => true,
                'validation' => [
                    'total_rows' => $stats['total'] ?? ($validRows + $invalidRows),
                    'valid_rows' => $validRows,
                    'invalid_rows' => $invalidRows,
                    'errors' => $stats['errors'],
                ],
                'message' => sprintf(
                    'Pre-check selesai: %d baris valid, %d baris bermasalah. Data BELUM disimpan — klik "Import Questions" untuk menyimpan.',
                    $validRows,
                    $invalidRows
                ),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Pre-check gagal: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * View import history
     */
    public function importHistory(Request $request)
    {
        $this->authorize('viewAny', QuestionBank::class);

        $imports = $this->scopeImportHistoryForUser(QuestionBankImportHistory::with('user'))
            ->when($request->filled('status'), function ($query) use ($request) {
                $query->where('status', $request->status);
            })
            ->latest()
            ->paginate(20);

        return view('admin.question-bank.import-history', compact('imports'));
    }

    /**
     * Show import history details
     */
    public function importHistoryShow(QuestionBankImportHistory $importHistory)
    {
        $this->authorizeImportHistoryAccess($importHistory);

        $importHistory->load('user');

        return view('admin.question-bank.import-history-show', compact('importHistory'));
    }

    /**
     * Delete import history record
     */
    public function importHistoryDelete(QuestionBankImportHistory $importHistory)
    {
        // IDOR fix: admin sekolah A tidak boleh menghapus riwayat milik sekolah B.
        $this->authorizeImportHistoryAccess($importHistory);

        // Delete associated file if exists
        if ($importHistory->file_path && Storage::exists($importHistory->file_path)) {
            Storage::delete($importHistory->file_path);
        }

        $importHistory->delete();

        return redirect()->back()->with('success', 'Import history deleted successfully.');
    }

    /**
     * Batasi query riwayat import sesuai kepemilikan.
     *
     * Skema `question_bank_imports` TIDAK punya kolom `school_id`; kepemilikan
     * diturunkan dari `user_id` → `users.school_id` (lihat migrasi
     * 2025_10_23_203952_create_question_bank_imports_table & schools).
     * Admin global (school_id null) melihat semua riwayat.
     */
    private function scopeImportHistoryForUser($query)
    {
        $user = Auth::user();

        // Admin global (tanpa sekolah) → akses penuh.
        if ($user && $user->isAdmin() && $user->school_id === null) {
            return $query;
        }

        return $query->where(function ($q) use ($user) {
            $q->where('user_id', $user->id);

            if ($user->school_id !== null) {
                $q->orWhereHas('user', function ($qq) use ($user) {
                    $qq->where('school_id', $user->school_id);
                });
            }
        });
    }

    /**
     * Pastikan user boleh melihat/menghapus record riwayat import tertentu.
     */
    private function authorizeImportHistoryAccess(QuestionBankImportHistory $importHistory): void
    {
        $user = Auth::user();

        if (!$user) {
            abort(403, 'Anda tidak memiliki akses ke riwayat import ini.');
        }

        // Admin global (tanpa sekolah) → akses penuh.
        if ($user->isAdmin() && $user->school_id === null) {
            return;
        }

        // Pemilik record.
        if ($importHistory->user_id === $user->id) {
            return;
        }

        // Admin sekolah yang sama dengan pemilik record.
        $ownerSchoolId = $importHistory->user?->school_id;

        if ($user->isAdmin() && $ownerSchoolId !== null && $ownerSchoolId === $user->school_id) {
            return;
        }

        abort(403, 'Anda tidak memiliki akses ke riwayat import ini.');
    }

    /**
     * Export by specific category
     */
    public function exportByCategory(Request $request, QuestionBankCategory $category)
    {
        $this->authorize('viewAny', QuestionBank::class);

        $format = $request->get('format', 'excel');
        $filters = ['category_id' => $category->id];

        $timestamp = date('Y-m-d-His');
        $categorySlug = \Str::slug($category->name);
        $filename = "question-bank-{$categorySlug}-{$timestamp}";

        switch ($format) {
            case 'pdf':
                return (new QuestionBankPdfExport($filters))->download($filename . '.pdf');

            case 'json':
                $data = (new QuestionBankJsonExport($filters))->export();
                return response()->json($data)
                    ->header('Content-Disposition', 'attachment; filename="' . $filename . '.json"');

            case 'excel':
            default:
                return Excel::download(new QuestionBankExport($filters), $filename . '.xlsx');
        }
    }
}
