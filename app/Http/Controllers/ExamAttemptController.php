<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\NormalizesExamAnswers;
use App\Models\Answer;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ExamAttemptController extends Controller
{
    use NormalizesExamAnswers;

    /**
     * Start a new exam attempt
     */
    public function start(Request $request, Exam $exam)
    {
        $blockedResponse = $this->handleBlockedUser($request);
        if ($blockedResponse) {
            return $blockedResponse;
        }

        // Check if student is enrolled in the course
        $enrollment = $request->user()->enrollments()
            ->where('course_id', $exam->course_id)
            ->where('status', 'active')
            ->first();

        if (!$enrollment) {
            abort(403, 'You must be enrolled in this course to take this exam.');
        }

        // Check if exam is active
        if (!$exam->isActive()) {
            return back()->with('error', 'This exam is not currently available.');
        }

        // Check if user can take the exam
        if (!$exam->canUserTake($request->user()->id)) {
            return back()->with('error', 'You have reached the maximum number of attempts for this exam.');
        }

        // ✅ FIX BUG #2 & #4: Use transaction with lock to prevent race condition
        return DB::transaction(function () use ($exam) {
            // Lock the rows to prevent race condition
            $inProgressAttempt = ExamAttempt::where('exam_id', $exam->id)
                ->where('user_id', auth()->id())
                ->whereIn('status', ['in_progress', 'paused'])
                ->lockForUpdate()
                ->first();

            if ($inProgressAttempt) {
                $prefix = auth()->user()->getRolePrefix();

                // Attempt yang dijeda tidak boleh dibuka ulang lewat take().
                if ($inProgressAttempt->isPaused()) {
                    return redirect()->route("{$prefix}.exams.blocked", $inProgressAttempt);
                }

                return redirect()->route("{$prefix}.exams.take", $inProgressAttempt);
            }

            // Create new attempt
            $attempt = ExamAttempt::create([
                'exam_id' => $exam->id,
                'user_id' => auth()->id(),
            ]);

            $attempt->start();

            $prefix = auth()->user()->getRolePrefix();
            return redirect()->route("{$prefix}.exams.take", $attempt);
        });
    }

    /**
     * Display the exam taking interface
     */
    public function take(ExamAttempt $attempt)
    {
        // Check if attempt belongs to this user
        if ($attempt->user_id !== auth()->id()) {
            abort(403, 'Unauthorized action.');
        }

        $prefix = auth()->user()->getRolePrefix();

        // OPSI C: attempt yang dijeda TIDAK boleh dibuka di halaman ujian.
        if ($attempt->isPaused()) {
            return redirect()->route("{$prefix}.exams.blocked", $attempt);
        }

        // Check if attempt is still in progress
        if ($attempt->status !== 'in_progress') {
            return redirect()->route("{$prefix}.exams.review-attempt", $attempt);
        }

        // Check if time is up
        // ✅ FIX: Gunakan hasTimeExpired() agar auto-submit HANYA terjadi bila
        // waktu benar-benar habis (bukan karena status anomali / bukan in_progress).
        if ($attempt->hasTimeExpired()) {
            $attempt->submit();
            return redirect()
                ->route("{$prefix}.exams.review-attempt", $attempt)
                ->with('info', 'Time is up! Your exam has been automatically submitted.');
        }

        $exam = $attempt->exam;
        $questions = $attempt->getOrderedQuestions();
        $answers = $attempt->answers()->with('question')->get();

        // OPSI C: state awal anti-cheat untuk banner peringatan di halaman ujian.
        // Nilai threshold memakai satu sumber kebenaran (effectiveThreshold).
        $antiCheatCounters = [
            'tab_switch' => [
                'label' => 'Perpindahan tab',
                'count' => (int) $attempt->tab_switches,
                'threshold' => $attempt->effectiveThreshold('tab_switch'),
                'action' => 'pause_block',
            ],
            'window_blur' => [
                'label' => 'Keluar jendela ujian',
                'count' => (int) $attempt->window_blurs,
                'threshold' => $attempt->effectiveThreshold('window_blur'),
                'action' => 'pause_block',
            ],
            'multiple_screen' => [
                'label' => 'Layar ganda terdeteksi',
                'count' => (int) $attempt->multiple_screen_detections,
                'threshold' => $attempt->effectiveThreshold('multiple_screen'),
                'action' => 'pause_block',
            ],
            'inactivity' => [
                'label' => 'Tidak ada aktivitas',
                'count' => (int) $attempt->inactivity_triggers,
                'threshold' => $attempt->effectiveThreshold('inactivity'),
                'action' => 'pause_block',
            ],
            'fullscreen_exit' => [
                'label' => 'Keluar mode layar penuh',
                'count' => (int) $attempt->fullscreen_exits,
                'threshold' => $attempt->effectiveThreshold('fullscreen_exit'),
                'action' => 'warning',
            ],
            'key_block' => [
                'label' => 'Shortcut/copy diblokir',
                'count' => (int) $attempt->key_blocks,
                'threshold' => $attempt->effectiveThreshold('key_block'),
                'action' => 'warning',
            ],
        ];

        return view(
            'siswa.exams.take',
            compact('attempt', 'exam', 'questions', 'answers', 'antiCheatCounters')
        );
    }

    /**
     * Save an answer during the exam
     */
    public function saveAnswer(Request $request, ExamAttempt $attempt)
    {
        // Check if attempt belongs to this user
        if ($attempt->user_id !== auth()->id()) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        // OPSI C: attempt dijeda → tolak penyimpanan jawaban (423 Locked).
        if ($attempt->isPaused()) {
            $prefix = auth()->user()->getRolePrefix();

            return response()->json([
                'success' => false,
                'paused' => true,
                'message' => 'Ujian sedang dijeda.',
                'blocked_url' => route("{$prefix}.exams.blocked", $attempt),
            ], 423);
        }

        // Check if attempt is still in progress
        if ($attempt->status !== 'in_progress') {
            return response()->json(['success' => false, 'message' => 'Exam already submitted'], 400);
        }

        // ✅ FIX BUG #5: Server-side time validation (cannot be bypassed)
        // ✅ FIX: Gunakan hasTimeExpired() (bukan isTimeUp()) agar status
        // non-in_progress tidak salah dianggap waktu habis. getTimeRemaining()
        // kini bisa null, sehingga perbandingan `<= 0` tidak lagi dipakai.
        if ($attempt->hasTimeExpired()) {
            // Force submit if time is up
            if ($attempt->status === 'in_progress') {
                $attempt->submit();
            }
            return response()->json([
                'success' => false,
                'message' => 'Time is up! Exam has been automatically submitted.',
                'timeUp' => true,
            ], 400);
        }

        // ✅ FIX BUG #3: Validate question belongs to this exam
        $validated = $request->validate([
            'question_id' => [
                'required',
                Rule::exists('questions', 'id')->where('exam_id', $attempt->exam_id),
            ],
            'answer' => 'nullable',
        ]);

        $answer = Answer::with('question')
            ->where('attempt_id', $attempt->id)
            ->where('question_id', $validated['question_id'])
            ->firstOrFail();

        // Normalisasi ke id opsi untuk MCQ/true_false agar cocok dengan kunci
        // (data lama bisa berisi teks opsi / format berbeda).
        $answerValue = $validated['answer'] ?? null;

        if ($answer->question) {
            $answerValue = $this->normalizeAnswerValue($answer->question, $answerValue);
        }

        $answer->update(['answer' => $answerValue]);

        $attempt->load('answers.question');
        $answeredCount = $attempt->answers->filter(function (Answer $ans) {
            $value = $ans->answer;

            if (is_null($value)) {
                return false;
            }

            if (is_string($value)) {
                return trim($value) !== '';
            }

            if (is_array($value)) {
                return collect($value)->filter(function ($item) {
                    if (is_array($item)) {
                        return collect($item)->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
                    }
                    return $item !== null && $item !== '';
                })->isNotEmpty();
            }

            return true;
        })->count();

        return response()->json([
            'success' => true,
            'message' => 'Answer saved',
            'answered_count' => $answeredCount,
        ]);
    }

    /**
     * Submit the exam
     */
    public function submit(ExamAttempt $attempt)
    {
        // Check if attempt belongs to this user
        if ($attempt->user_id !== auth()->id()) {
            abort(403, 'Unauthorized action.');
        }

        $prefix = auth()->user()->getRolePrefix();

        // OPSI C: submit manual tidak boleh membajak attempt yang sedang dijeda.
        if ($attempt->isPaused()) {
            if (request()->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'paused' => true,
                    'message' => 'Ujian sedang dijeda. Hubungi guru/admin.',
                    'blocked_url' => route("{$prefix}.exams.blocked", $attempt),
                ], 423);
            }

            return back()->with('error', 'Ujian sedang dijeda karena pelanggaran. Hubungi guru/admin.');
        }

        // ✅ FIX BUG #8: Atomic update to prevent double submission
        $updated = ExamAttempt::where('id', $attempt->id)
            ->where('status', 'in_progress')
            ->update([
                'submitted_at' => now(),
                'status' => 'submitted',
            ]);

        if (!$updated) {
            // Already submitted or not in progress
            return redirect()->route("{$prefix}.exams.review-attempt", $attempt)
                ->with('info', 'Exam has already been submitted.');
        }

        // Reload and auto-grade
        $attempt->refresh();

        // Calculate time spent (dikurangi total waktu jeda anti-cheat)
        if ($attempt->started_at) {
            $attempt->time_spent = max(
                0,
                $attempt->started_at->diffInSeconds($attempt->submitted_at) - (int) $attempt->paused_seconds
            );
            $attempt->save();
        }

        // Normalisasi jawaban yang tersimpan sebelum deploy (autosave lama)
        // agar tidak salah dinilai.
        $this->normalizeAttemptAnswers($attempt);

        $attempt->autoGrade();

        return redirect()
            ->route("{$prefix}.exams.review-attempt", $attempt)
            ->with('success', 'Ujian berhasil dikumpulkan!');
    }

    /**
     * Halaman "Ujian Dijeda" — dipakai saat attempt dipause karena pelanggaran.
     */
    public function blocked(ExamAttempt $attempt)
    {
        abort_unless($attempt->user_id === auth()->id(), 403);

        $prefix = auth()->user()->getRolePrefix();

        if (! $attempt->isPaused()) {
            return redirect()->route("{$prefix}.exams.take", $attempt);
        }

        $incident = $attempt->blockedIncident;

        return view('siswa.exams.blocked', compact('attempt', 'incident'));
    }

    /**
     * Lanjutkan sendiri attempt yang dijeda (default: MATI).
     *
     * Hanya berjalan bila setting `anti_cheat_self_resume` aktif dan akun
     * tidak sedang diblokir. Default kebijakan: resume harus dilakukan admin.
     */
    public function resume(ExamAttempt $attempt)
    {
        abort_unless($attempt->user_id === auth()->id(), 403);

        $user = auth()->user();
        $prefix = $user->getRolePrefix();

        $selfResumeEnabled = filter_var(
            Setting::get('anti_cheat_self_resume', false),
            FILTER_VALIDATE_BOOLEAN
        );

        if (! $selfResumeEnabled || $user->is_login_blocked || ! $attempt->isPaused()) {
            return redirect()->route("{$prefix}.exams.blocked", $attempt)
                ->with('error', 'Ujian hanya dapat dilanjutkan oleh guru/admin.');
        }

        $attempt->resumeFromPause($user, 'Self-resume');

        return redirect()->route("{$prefix}.exams.take", $attempt)
            ->with('success', 'Ujian dilanjutkan dengan sisa waktu terkunci.');
    }

    /**
     * Track tab switch violation
     */
    public function trackTabSwitch(Request $request, ExamAttempt $attempt)
    {
        return $this->violationResponse($attempt, 'tab_switch');
    }

    /**
     * Track fullscreen exit violation
     */
    public function trackFullscreenExit(Request $request, ExamAttempt $attempt)
    {
        return $this->violationResponse($attempt, 'fullscreen_exit');
    }

    /**
     * Track window blur focus loss violation
     */
    public function trackWindowBlur(Request $request, ExamAttempt $attempt)
    {
        return $this->violationResponse($attempt, 'window_blur');
    }

    /**
     * Track multiple screens detection violation
     */
    public function trackMultipleScreen(Request $request, ExamAttempt $attempt)
    {
        return $this->violationResponse($attempt, 'multiple_screen');
    }

    /**
     * Track user inactivity violation
     */
    public function trackInactivity(Request $request, ExamAttempt $attempt)
    {
        return $this->violationResponse($attempt, 'inactivity');
    }

    /**
     * Track keyboard or inspect key blocks violation
     */
    public function trackKeyBlock(Request $request, ExamAttempt $attempt)
    {
        return $this->violationResponse($attempt, 'key_block');
    }

    /**
     * Payload seragam untuk seluruh endpoint pelanggaran anti-cheat.
     *
     * Tidak ada lagi auto-submit karena pelanggaran: pelanggaran berat
     * mem-pause attempt, pelanggaran ringan hanya mencatat peringatan.
     */
    protected function violationResponse(ExamAttempt $attempt, string $type)
    {
        if ($attempt->user_id !== auth()->id()) {
            return response()->json(['success' => false], 403);
        }

        $prefix = auth()->user()->getRolePrefix();
        $result = $attempt->recordViolation($type);
        $attempt->refresh();

        return response()->json([
            'success' => true,
            'type' => $result['type'],
            'count' => $result['count'],
            'threshold' => $result['threshold'],
            'remaining' => $result['remaining'],
            'action' => $result['action'],
            'paused' => $attempt->isPaused(),
            'status' => $result['status'],
            'blocked_url' => route("{$prefix}.exams.blocked", $attempt),
        ]);
    }

    /**
     * Get time remaining for an attempt
     */
    public function getTimeRemaining(ExamAttempt $attempt)
    {
        // Check if attempt belongs to this user
        if ($attempt->user_id !== auth()->id()) {
            return response()->json(['success' => false], 403);
        }

        $prefix = auth()->user()->getRolePrefix();
        $remainingSeconds = $attempt->getTimeRemaining();
        $paused = $attempt->isPaused();

        // ✅ FIX: getTimeRemaining() mengembalikan null bila attempt tidak valid
        // / bukan in_progress. Jangan laporkan sebagai 0 (waktu habis) agar
        // client tidak auto-submit. Beri tahu status & URL review agar client
        // dapat redirect dengan benar.
        if ($remainingSeconds === null) {
            // Attempt yang dijeda tidak boleh diarahkan ke halaman review.
            if ($paused) {
                return response()->json([
                    'success' => false,
                    'status' => $attempt->status,
                    'isTimeUp' => false,
                    'paused' => true,
                    'blocked_url' => route("{$prefix}.exams.blocked", $attempt),
                ]);
            }

            return response()->json([
                'success' => false,
                'status' => $attempt->status,
                'isTimeUp' => false,
                'paused' => false,
                'redirect_url' => route("{$prefix}.exams.review-attempt", $attempt),
            ]);
        }

        return response()->json([
            'success' => true,
            'status' => $attempt->status,
            'seconds_remaining' => $remainingSeconds,
            'timeRemaining' => $remainingSeconds,
            // Saat dijeda, waktu dibekukan → jangan pernah dilaporkan habis.
            'isTimeUp' => ! $paused && $remainingSeconds === 0,
            'paused' => $paused,
            'blocked_url' => $paused ? route("{$prefix}.exams.blocked", $attempt) : null,
        ]);
    }

    protected function handleBlockedUser(Request $request)
    {
        $user = $request->user();

        if (!$user || !$user->is_login_blocked) {
            return null;
        }

        $message = $user->login_blocked_reason
            ? 'Akun Anda diblokir: ' . $user->login_blocked_reason . '. Hubungi admin untuk reset.'
            : 'Akun Anda diblokir. Hubungi admin untuk reset.';

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('error', $message);
    }
}
