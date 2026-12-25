<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamAnswer;
use App\Models\ExamSession;
use App\Models\Question;
use App\Services\ExamCacheService;
use App\Services\ExamGradingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MonitorController extends Controller
{
    public function __construct(
        private readonly ExamCacheService $cache,
        private readonly ExamGradingService $grading,
    ) {
    }

    public function index(Request $request, Exam $exam): View
    {
        $statusFilter = trim((string) $request->query('status', ''));
        $search = trim((string) $request->query('q', ''));
        $classroom = trim((string) $request->query('classroom', ''));

        $sessions = ExamSession::query()
            ->with('user:id,name,username,classroom')
            ->where('exam_id', $exam->id)
            ->when($statusFilter !== '', fn ($q) => $q->where('status', $statusFilter))
            ->when($search !== '', function ($q) use ($search) {
                $q->whereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('username', 'like', "%{$search}%"));
            })
            ->when($classroom !== '', function ($q) use ($classroom) {
                $q->whereHas('user', fn ($u) => $u->where('classroom', $classroom));
            })
            ->orderByDesc('violation_count')
            ->orderByDesc('last_seen_at')
            ->paginate(50)
            ->withQueryString();

        $summary = $this->cache->getExamSummary($exam);
        $hasEssay = $exam->questions()->where('type', Question::TYPE_ESSAY)->exists();

        return view('admin.monitor.index', compact('exam', 'sessions', 'summary', 'statusFilter', 'search', 'classroom', 'hasEssay'));
    }

    /**
     * Lightweight JSON polling endpoint backed by a 5-second Redis cache.
     */
    public function stats(Exam $exam): JsonResponse
    {
        return response()->json($this->cache->getExamSummary($exam));
    }

    public function resetLogin(ExamSession $session): RedirectResponse
    {
        $session->forceFill(['active_token' => null])->save();
        return back()->with('status', "Kunci perangkat untuk {$session->user->name} telah di-reset.");
    }

    public function extendTime(Request $request, ExamSession $session): RedirectResponse
    {
        $validated = $request->validate([
            'minutes' => ['required', 'integer', 'min:1', 'max:120'],
        ]);

        if ($session->isFinished()) {
            return back()->withErrors(['time' => 'Sesi sudah selesai, tidak bisa ditambah waktu.']);
        }

        $base = $session->expires_at->gt(now()) ? $session->expires_at : now();
        $session->forceFill([
            'expires_at' => $base->copy()->addMinutes($validated['minutes']),
        ])->save();

        return back()->with('status', "Waktu {$session->user->name} ditambah {$validated['minutes']} menit.");
    }

    public function forceSubmit(ExamSession $session): RedirectResponse
    {
        $this->grading->submitAndGrade($session, ExamSession::STATUS_FORCE_SUBMITTED);
        $this->cache->forgetExam($session->exam_id);
        return back()->with('status', "Sesi {$session->user->name} telah dipaksa selesai dan dinilai.");
    }

    public function reopen(ExamSession $session): RedirectResponse
    {
        $newExpiry = now()->addMinutes(15);
        $session->forceFill([
            'status' => ExamSession::STATUS_IN_PROGRESS,
            'submitted_at' => null,
            'expires_at' => $session->expires_at->gt($newExpiry) ? $session->expires_at : $newExpiry,
            'active_token' => null,
        ])->save();

        return back()->with('status', "Sesi {$session->user->name} dibuka kembali (+15 menit minimum).");
    }

    public function gradeEssayForm(ExamSession $session): View
    {
        $exam = $session->exam;
        $essayQuestions = $exam->questions()->where('type', Question::TYPE_ESSAY)->get();
        $answers = $session->answers()
            ->whereIn('question_id', $essayQuestions->pluck('id'))
            ->get()
            ->keyBy('question_id');

        return view('admin.monitor.grade-essay', compact('exam', 'session', 'essayQuestions', 'answers'));
    }

    public function saveEssayGrades(Request $request, ExamSession $session): RedirectResponse
    {
        $validated = $request->validate([
            'scores' => ['required', 'array'],
            'scores.*' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $questions = $session->exam->questions()
            ->where('type', Question::TYPE_ESSAY)
            ->get()
            ->keyBy('id');

        foreach ($validated['scores'] as $qId => $score) {
            $question = $questions->get((int) $qId);
            if (! $question || $score === null || $score === '') {
                continue;
            }
            $clamped = min((float) $question->points, max(0.0, (float) $score));

            ExamAnswer::query()->updateOrCreate(
                ['exam_session_id' => $session->id, 'question_id' => $question->id],
                ['score_earned' => $clamped]
            );
        }

        $this->grading->recalculate($session);

        return redirect()
            ->route('admin.exams.monitor', $session->exam)
            ->with('status', "Nilai esai untuk {$session->user->name} berhasil disimpan.");
    }

    public function exportCsv(Exam $exam): StreamedResponse
    {
        $filename = 'hasil-' . str($exam->title)->slug() . '-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($exam) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM so Microsoft Excel reads Indonesian accents properly
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'No', 'Username / NISN', 'Nama Peserta', 'Kelas', 'Status',
                'Terjawab', 'Pelanggaran', 'Skor PG', 'Skor Esai', 'Nilai Akhir (0-100)',
                'Lulus KKM', 'Mulai', 'Selesai',
            ]);

            $no = 1;
            ExamSession::query()
                ->with('user:id,name,username,classroom')
                ->where('exam_id', $exam->id)
                ->orderByDesc('score_total')
                ->chunk(500, function ($chunk) use ($out, $exam, &$no) {
                    foreach ($chunk as $s) {
                        $passed = $s->score_total !== null && (float) $s->score_total >= (float) $exam->passing_score
                            ? 'Lulus'
                            : ($s->score_total !== null ? 'Belum Lulus' : '-');

                        fputcsv($out, [
                            $no++,
                            $this->csvSafe($s->user?->username),
                            $this->csvSafe($s->user?->name),
                            $this->csvSafe($s->user?->classroom),
                            $s->status,
                            $s->answered_count,
                            $s->violation_count,
                            $s->score_mcq ?? '',
                            $s->score_essay ?? '',
                            $s->score_total ?? '',
                            $passed,
                            $s->started_at?->format('Y-m-d H:i:s'),
                            $s->submitted_at?->format('Y-m-d H:i:s'),
                        ]);
                    }
                });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Guard against CSV formula injection in spreadsheet tools.
     */
    private function csvSafe(?string $value): string
    {
        $str = (string) ($value ?? '');
        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $str;
        }
        return $str;
    }
}
