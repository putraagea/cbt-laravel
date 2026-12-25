<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Services\ExamCacheService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExamController extends Controller
{
    public function __construct(private readonly ExamCacheService $cache)
    {
    }

    public function index(): View
    {
        $exams = Exam::query()
            ->withCount(['questions', 'sessions'])
            ->orderByDesc('created_at')
            ->paginate(20);

        return view('admin.exams.index', compact('exams'));
    }

    public function create(): View
    {
        return view('admin.exams.form', ['exam' => new Exam([
            'duration_minutes' => 90,
            'starts_at' => now()->startOfHour(),
            'ends_at' => now()->addDays(7)->endOfDay(),
            'is_published' => true,
            'shuffle_questions' => true,
            'shuffle_options' => true,
            'show_result' => true,
            'max_violations' => 3,
            'passing_score' => 75,
        ])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateExam($request);
        $data['token'] = Exam::generateToken();
        $data['total_questions'] = 0;

        $exam = Exam::query()->create($data);

        return redirect()
            ->route('admin.exams.questions.index', $exam)
            ->with('status', "Ujian \"{$exam->title}\" berhasil dibuat dengan token {$exam->token}.");
    }

    public function edit(Exam $exam): View
    {
        return view('admin.exams.form', compact('exam'));
    }

    public function update(Request $request, Exam $exam): RedirectResponse
    {
        $data = $this->validateExam($request);
        $exam->update($data);
        $this->cache->forgetExam($exam->id);

        return redirect()
            ->route('admin.exams.index')
            ->with('status', "Ujian \"{$exam->title}\" berhasil diperbarui.");
    }

    public function destroy(Exam $exam): RedirectResponse
    {
        $title = $exam->title;
        $examId = $exam->id;
        $exam->delete();
        $this->cache->forgetExam($examId);

        return redirect()
            ->route('admin.exams.index')
            ->with('status', "Ujian \"{$title}\" telah dihapus.");
    }

    public function regenerateToken(Exam $exam): RedirectResponse
    {
        $token = Exam::generateToken();
        $exam->forceFill(['token' => $token])->save();

        return back()->with('status', "Token ujian diperbarui menjadi: {$token}");
    }

    public function warmCache(Exam $exam): RedirectResponse
    {
        $this->cache->warmExam($exam);

        return back()->with('status', 'Cache paket soal & kunci jawaban sudah dihangatkan di Redis/memori.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateExam(Request $request): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'subject' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:480'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'max_violations' => ['required', 'integer', 'min:0', 'max:50'],
            'passing_score' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        $validated['is_published'] = $request->boolean('is_published');
        $validated['shuffle_questions'] = $request->boolean('shuffle_questions');
        $validated['shuffle_options'] = $request->boolean('shuffle_options');
        $validated['show_result'] = $request->boolean('show_result');

        return $validated;
    }
}
