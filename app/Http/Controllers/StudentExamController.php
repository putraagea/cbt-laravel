<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\ExamAnswer;
use App\Models\ExamSession;
use App\Models\ExamViolation;
use App\Models\Question;
use App\Services\ExamCacheService;
use App\Services\ExamGradingService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class StudentExamController extends Controller
{
    public function __construct(
        private readonly ExamCacheService $cache,
        private readonly ExamGradingService $grading,
    ) {
    }

    public function index(Request $request): View
    {
        $user = $request->user();

        $exams = Exam::query()
            ->where('is_published', true)
            ->orderByDesc('starts_at')
            ->get();

        $sessions = ExamSession::query()
            ->where('user_id', $user->id)
            ->whereIn('exam_id', $exams->pluck('id'))
            ->get()
            ->keyBy('exam_id');

        return view('student.exams.index', [
            'exams' => $exams,
            'sessions' => $sessions,
            'serverNow' => now(),
        ]);
    }

    public function start(Request $request, Exam $exam): RedirectResponse
    {
        $user = $request->user();

        if (! $exam->is_published) {
            return back()->withErrors(['token' => 'Ujian ini belum dipublikasikan.']);
        }

        $existing = ExamSession::query()
            ->where('exam_id', $exam->id)
            ->where('user_id', $user->id)
            ->first();

        if ($existing && $existing->isFinished()) {
            return redirect()->route('student.sessions.result', $existing);
        }

        if (! $existing) {
            $validated = $request->validate([
                'token' => ['required', 'string', 'size:6'],
            ], [
                'token.required' => 'Token ujian 6 karakter wajib diisi.',
                'token.size' => 'Token ujian harus tepat 6 karakter.',
            ]);

            if (strtoupper(trim($validated['token'])) !== strtoupper($exam->token)) {
                return back()
                    ->withErrors(['token' => 'Token ujian tidak sesuai. Minta token terbaru kepada pengawas.'])
                    ->with('exam_id', $exam->id);
            }

            if (! $exam->isOpenNow()) {
                $msg = now()->lt($exam->starts_at)
                    ? 'Ujian belum dimulai.'
                    : 'Waktu jadwal ujian sudah berakhir.';
                return back()->withErrors(['token' => $msg])->with('exam_id', $exam->id);
            }
        }

        $sessionKey = "cbt_device_token_{$exam->id}";

        if ($existing) {
            // Single-device lock: allow resume if same device or admin cleared active_token
            $currentDeviceToken = $request->session()->get($sessionKey);
            if ($existing->active_token && $existing->active_token !== $currentDeviceToken) {
                return back()
                    ->withErrors(['token' => 'Akun Anda masih aktif di perangkat lain. Hubungi pengawas untuk Reset Login.'])
                    ->with('exam_id', $exam->id);
            }

            if (! $existing->active_token) {
                $newToken = Str::random(48);
                $existing->forceFill([
                    'active_token' => $newToken,
                    'ip_address' => $request->ip(),
                    'last_seen_at' => now(),
                ])->save();
                $request->session()->put($sessionKey, $newToken);
            }

            return redirect()->route('student.sessions.take', $existing);
        }

        // Load questions from cache so 1,000 students starting together don't hit MySQL for question text
        $questions = $this->cache->getPublicQuestions($exam);
        if ($questions === []) {
            return back()->withErrors(['token' => 'Ujian ini belum memiliki soal.'])->with('exam_id', $exam->id);
        }

        $questionIds = array_keys($questions);
        if ($exam->shuffle_questions) {
            shuffle($questionIds);
        }

        $optionOrders = [];
        if ($exam->shuffle_options) {
            foreach ($questions as $qId => $q) {
                if ($q['type'] === Question::TYPE_MCQ && ! empty($q['options'])) {
                    $keys = array_column($q['options'], 'key');
                    shuffle($keys);
                    $optionOrders[$qId] = $keys;
                }
            }
        }

        $startedAt = now();
        $computedEnd = $startedAt->copy()->addMinutes($exam->duration_minutes);
        $expiresAt = $computedEnd->gt($exam->ends_at) ? $exam->ends_at->copy() : $computedEnd;
        $deviceToken = Str::random(48);

        try {
            $session = ExamSession::query()->create([
                'exam_id' => $exam->id,
                'user_id' => $user->id,
                'status' => ExamSession::STATUS_IN_PROGRESS,
                'started_at' => $startedAt,
                'expires_at' => $expiresAt,
                'question_order' => $questionIds,
                'option_orders' => $optionOrders,
                'active_token' => $deviceToken,
                'answered_count' => 0,
                'violation_count' => 0,
                'ip_address' => $request->ip(),
                'last_seen_at' => $startedAt,
            ]);
            $request->session()->put($sessionKey, $deviceToken);
        } catch (QueryException $e) {
            // Double-click protection via unique(exam_id, user_id)
            $session = ExamSession::query()
                ->where('exam_id', $exam->id)
                ->where('user_id', $user->id)
                ->firstOrFail();

            if (! $session->active_token) {
                $session->forceFill(['active_token' => $deviceToken])->save();
                $request->session()->put($sessionKey, $deviceToken);
            }
        }

        return redirect()->route('student.sessions.take', $session);
    }

    public function take(Request $request, ExamSession $session): View|RedirectResponse
    {
        $this->authorizeOwner($request, $session);

        if ($session->isFinished()) {
            return redirect()->route('student.sessions.result', $session);
        }

        $exam = $session->exam;
        $sessionKey = "cbt_device_token_{$exam->id}";
        $deviceToken = $request->session()->get($sessionKey);

        if (! $session->active_token) {
            $newToken = Str::random(48);
            $session->forceFill(['active_token' => $newToken])->save();
            $request->session()->put($sessionKey, $newToken);
            $deviceToken = $newToken;
        } elseif ($session->active_token !== $deviceToken) {
            return redirect()->route('student.exams.index')
                ->withErrors(['token' => 'Sesi ujian Anda sedang dibuka di perangkat lain atau telah di-reset oleh pengawas.']);
        }

        // Auto-submit if time already ran out
        if (now()->gt($session->expires_at->copy()->addSeconds(5))) {
            $this->grading->submitAndGrade($session, ExamSession::STATUS_FORCE_SUBMITTED);
            return redirect()->route('student.sessions.result', $session)
                ->with('status', 'Waktu ujian telah berakhir. Jawaban Anda otomatis dikumpulkan.');
        }

        $publicQuestions = $this->cache->getPublicQuestions($exam);
        $order = $session->question_order ?: array_keys($publicQuestions);
        $optionOrders = $session->option_orders ?: [];

        $orderedQuestions = [];
        foreach ($order as $idx => $qId) {
            if (! isset($publicQuestions[$qId])) {
                continue;
            }
            $q = $publicQuestions[$qId];
            $q['number'] = $idx + 1;

            if ($q['type'] === Question::TYPE_MCQ && ! empty($q['options'])) {
                $optsByKey = [];
                foreach ($q['options'] as $opt) {
                    $optsByKey[$opt['key']] = $opt;
                }
                $optOrder = $optionOrders[$qId] ?? array_keys($optsByKey);
                $letters = ['A', 'B', 'C', 'D', 'E', 'F'];
                $arranged = [];
                foreach ($optOrder as $pos => $origKey) {
                    if (! isset($optsByKey[$origKey])) {
                        continue;
                    }
                    $arranged[] = [
                        'key' => $origKey,
                        'display' => $letters[$pos] ?? $origKey,
                        'text' => $optsByKey[$origKey]['text'],
                    ];
                }
                $q['options'] = $arranged;
            }

            $orderedQuestions[] = $q;
        }

        $existingAnswers = $session->answers()
            ->get(['question_id', 'selected_option', 'essay_answer', 'is_flagged'])
            ->mapWithKeys(fn (ExamAnswer $a) => [
                $a->question_id => [
                    'selected_option' => $a->selected_option,
                    'essay_answer' => $a->essay_answer,
                    'is_flagged' => (bool) $a->is_flagged,
                ],
            ])
            ->all();

        $session->forceFill(['last_seen_at' => now()])->save();

        return view('student.exams.take', [
            'exam' => $exam,
            'session' => $session,
            'questions' => $orderedQuestions,
            'existingAnswers' => $existingAnswers,
            'serverNowIso' => now()->toIso8601String(),
            'expiresAtIso' => $session->expires_at->toIso8601String(),
            'deviceToken' => $deviceToken,
        ]);
    }

    /**
     * Ultra-light batch auto-save endpoint: 1 bulk upsert per batch keeps MySQL writes tiny at 1,000 CCU.
     */
    public function syncAnswers(Request $request, ExamSession $session): JsonResponse
    {
        $this->authorizeOwner($request, $session);

        if ($session->isFinished()) {
            return response()->json([
                'ok' => false,
                'finished' => true,
                'redirect' => route('student.sessions.result', $session),
                'message' => 'Ujian sudah selesai.',
            ], 409);
        }

        $deviceToken = $request->header('X-Device-Token') ?? $request->input('device_token');
        if ($session->active_token && $deviceToken !== $session->active_token) {
            return response()->json([
                'ok' => false,
                'locked' => true,
                'message' => 'Sesi berpindah ke perangkat lain atau di-reset pengawas.',
            ], 423);
        }

        // Server-side timer enforcement with 20s network grace window
        if (now()->gt($session->expires_at->copy()->addSeconds(20))) {
            $this->grading->submitAndGrade($session, ExamSession::STATUS_FORCE_SUBMITTED);
            return response()->json([
                'ok' => false,
                'expired' => true,
                'redirect' => route('student.sessions.result', $session),
                'message' => 'Waktu ujian habis. Jawaban telah dikumpulkan otomatis.',
            ], 410);
        }

        $validated = $request->validate([
            'answers' => ['nullable', 'array', 'max:200'],
            'answers.*.question_id' => ['required', 'integer'],
            'answers.*.selected_option' => ['nullable', 'string', 'max:1'],
            'answers.*.essay_answer' => ['nullable', 'string', 'max:20000'],
            'answers.*.is_flagged' => ['nullable', 'boolean'],
        ]);

        $savedIds = $this->upsertAnswerBatch($session, $validated['answers'] ?? []);

        return response()->json([
            'ok' => true,
            'saved_ids' => $savedIds,
            'answered_count' => $session->fresh()->answered_count,
            'server_now' => now()->toIso8601String(),
            'expires_at' => $session->expires_at->toIso8601String(),
            'remaining_seconds' => $session->remainingSeconds(),
        ]);
    }

    public function reportViolation(Request $request, ExamSession $session): JsonResponse
    {
        $this->authorizeOwner($request, $session);

        if ($session->isFinished()) {
            return response()->json(['ok' => true, 'finished' => true]);
        }

        $validated = $request->validate([
            'type' => ['required', 'string', 'in:tab_switch,window_blur,exit_fullscreen'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $max = $session->exam->max_violations;
        $forceSubmitted = false;

        DB::transaction(function () use ($session, $validated, $max, &$forceSubmitted) {
            /** @var ExamSession $locked */
            $locked = ExamSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            if ($locked->isFinished()) {
                return;
            }

            ExamViolation::query()->create([
                'exam_session_id' => $locked->id,
                'type' => $validated['type'],
                'note' => $validated['note'] ?? null,
                'created_at' => now(),
            ]);

            $locked->increment('violation_count');
            $locked->refresh();
            $locked->forceFill(['last_seen_at' => now()])->save();

            if ($max > 0 && $locked->violation_count >= $max) {
                $forceSubmitted = true;
            }
        });

        if ($forceSubmitted) {
            $this->grading->submitAndGrade($session, ExamSession::STATUS_FORCE_SUBMITTED);
            return response()->json([
                'ok' => true,
                'violation_count' => $session->fresh()->violation_count,
                'max_violations' => $max,
                'force_submitted' => true,
                'redirect' => route('student.sessions.result', $session),
            ]);
        }

        return response()->json([
            'ok' => true,
            'violation_count' => $session->fresh()->violation_count,
            'max_violations' => $max,
            'force_submitted' => false,
        ]);
    }

    public function submit(Request $request, ExamSession $session): RedirectResponse|JsonResponse
    {
        $this->authorizeOwner($request, $session);

        // Flush any unsaved answers sent with the final submit payload
        if ($request->filled('answers_json')) {
            $decoded = json_decode((string) $request->input('answers_json'), true);
            if (is_array($decoded)) {
                $this->upsertAnswerBatch($session, array_slice($decoded, 0, 200));
            }
        } elseif (is_array($request->input('answers'))) {
            $this->upsertAnswerBatch($session, array_slice($request->input('answers'), 0, 200));
        }

        $status = now()->gt($session->expires_at->copy()->addSeconds(5))
            ? ExamSession::STATUS_FORCE_SUBMITTED
            : ExamSession::STATUS_SUBMITTED;

        $this->grading->submitAndGrade($session, $status);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'redirect' => route('student.sessions.result', $session),
            ]);
        }

        return redirect()->route('student.sessions.result', $session)
            ->with('status', 'Ujian berhasil dikumpulkan. Terima kasih sudah mengerjakan dengan jujur.');
    }

    public function result(Request $request, ExamSession $session): View|RedirectResponse
    {
        $this->authorizeOwner($request, $session);

        if (! $session->isFinished()) {
            return redirect()->route('student.sessions.take', $session);
        }

        $exam = $session->exam;
        $answerKey = $this->cache->getAnswerKey($exam);

        return view('student.exams.result', [
            'exam' => $exam,
            'session' => $session,
            'totalQuestions' => count($answerKey['questions']),
            'hasEssay' => $answerKey['has_essay'],
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, int>
     */
    private function upsertAnswerBatch(ExamSession $session, array $items): array
    {
        $validQuestionIds = array_flip(array_keys($this->cache->getPublicQuestions($session->exam)));
        $now = now();
        $rows = [];
        $savedIds = [];

        foreach ($items as $item) {
            if (! isset($item['question_id'])) {
                continue;
            }
            $qId = (int) $item['question_id'];
            if (! isset($validQuestionIds[$qId])) {
                continue;
            }

            $selected = isset($item['selected_option']) && $item['selected_option'] !== ''
                ? strtoupper(substr((string) $item['selected_option'], 0, 1))
                : null;
            $essay = isset($item['essay_answer']) && $item['essay_answer'] !== null
                ? (string) $item['essay_answer']
                : null;
            $flagged = ! empty($item['is_flagged']);

            $rows[] = [
                'exam_session_id' => $session->id,
                'question_id' => $qId,
                'selected_option' => $selected,
                'essay_answer' => $essay,
                'is_flagged' => $flagged,
                'answered_at' => ($selected !== null || filled($essay)) ? $now : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $savedIds[] = $qId;
        }

        if ($rows !== []) {
            ExamAnswer::query()->upsert(
                $rows,
                ['exam_session_id', 'question_id'],
                ['selected_option', 'essay_answer', 'is_flagged', 'answered_at', 'updated_at']
            );
        }

        $answeredCount = ExamAnswer::query()
            ->where('exam_session_id', $session->id)
            ->where(function ($q) {
                $q->whereNotNull('selected_option')
                    ->orWhere(function ($q2) {
                        $q2->whereNotNull('essay_answer')->where('essay_answer', '!=', '');
                    });
            })
            ->count();

        $session->forceFill([
            'answered_count' => $answeredCount,
            'last_seen_at' => $now,
        ])->save();

        return $savedIds;
    }

    private function authorizeOwner(Request $request, ExamSession $session): void
    {
        if ((int) $session->user_id !== (int) $request->user()->id) {
            abort(403, 'Anda tidak berhak mengakses sesi ujian ini.');
        }
    }
}
