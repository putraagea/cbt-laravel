<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\Question;
use App\Services\ExamCacheService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QuestionController extends Controller
{
    public function __construct(private readonly ExamCacheService $cache)
    {
    }

    public function index(Exam $exam): View
    {
        $questions = $exam->questions()->paginate(30);
        return view('admin.questions.index', compact('exam', 'questions'));
    }

    public function store(Request $request, Exam $exam): RedirectResponse
    {
        $data = $this->validateAndBuild($request, $exam);
        $exam->questions()->create($data);
        $exam->refreshQuestionCount();
        $this->cache->forgetExam($exam->id);

        return back()->with('status', 'Soal berhasil ditambahkan.');
    }

    public function edit(Exam $exam, Question $question): View
    {
        abort_unless((int) $question->exam_id === (int) $exam->id, 404);
        return view('admin.questions.edit', compact('exam', 'question'));
    }

    public function update(Request $request, Exam $exam, Question $question): RedirectResponse
    {
        abort_unless((int) $question->exam_id === (int) $exam->id, 404);
        $data = $this->validateAndBuild($request, $exam, $question);
        $question->update($data);
        $exam->refreshQuestionCount();
        $this->cache->forgetExam($exam->id);

        return redirect()
            ->route('admin.exams.questions.index', $exam)
            ->with('status', 'Soal berhasil diperbarui.');
    }

    public function destroy(Exam $exam, Question $question): RedirectResponse
    {
        abort_unless((int) $question->exam_id === (int) $exam->id, 404);
        if ($question->image_path) {
            Storage::disk('public')->delete($question->image_path);
        }
        $question->delete();
        $exam->refreshQuestionCount();
        $this->cache->forgetExam($exam->id);

        return back()->with('status', 'Soal berhasil dihapus.');
    }

    public function importCsv(Request $request, Exam $exam): RedirectResponse
    {
        $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ]);

        $handle = fopen($request->file('csv_file')->getRealPath(), 'r');
        if (! $handle) {
            return back()->withErrors(['csv_file' => 'File CSV tidak dapat dibaca.']);
        }

        $header = fgetcsv($handle);
        if (! $header) {
            fclose($handle);
            return back()->withErrors(['csv_file' => 'File CSV kosong.']);
        }

        // Normalize header and strip UTF-8 BOM
        $header = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $header);

        $nextOrder = (int) ($exam->questions()->max('order_no') ?? 0) + 1;
        $batch = [];
        $now = now();
        $imported = 0;

        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) < 2 || trim(implode('', $row)) === '') {
                continue;
            }
            $assoc = [];
            foreach ($header as $i => $col) {
                $assoc[$col] = isset($row[$i]) ? trim((string) $row[$i]) : '';
            }

            $type = strtolower($assoc['type'] ?? 'mcq') === 'essay' ? Question::TYPE_ESSAY : Question::TYPE_MCQ;
            $body = $assoc['body'] ?? '';
            if ($body === '') {
                continue;
            }

            $options = null;
            $correct = null;
            if ($type === Question::TYPE_MCQ) {
                $options = [];
                foreach (['a', 'b', 'c', 'd', 'e'] as $letter) {
                    $text = $assoc["option_{$letter}"] ?? '';
                    if ($text !== '') {
                        $options[] = ['key' => strtoupper($letter), 'text' => $text];
                    }
                }
                if (count($options) < 2) {
                    continue;
                }
                $correct = strtoupper(substr($assoc['correct_option'] ?? 'A', 0, 1));
            }

            $points = is_numeric($assoc['points'] ?? null) ? max(0.5, (float) $assoc['points']) : 1.0;

            $batch[] = [
                'exam_id' => $exam->id,
                'type' => $type,
                'body' => $body,
                'image_path' => null,
                'options' => $options !== null ? json_encode($options, JSON_UNESCAPED_UNICODE) : null,
                'correct_option' => $correct,
                'points' => $points,
                'order_no' => $nextOrder++,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $imported++;
        }
        fclose($handle);

        foreach (array_chunk($batch, 250) as $chunk) {
            Question::query()->insert($chunk);
        }

        $exam->refreshQuestionCount();
        $this->cache->forgetExam($exam->id);

        return back()->with('status', "{$imported} soal berhasil diimpor dari CSV.");
    }

    public function downloadTemplate(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['type', 'body', 'option_a', 'option_b', 'option_c', 'option_d', 'option_e', 'correct_option', 'points']);
            fputcsv($out, ['mcq', 'Berapa hasil dari 12 × 8?', '84', '92', '96', '104', '108', 'C', '2']);
            fputcsv($out, ['essay', 'Jelaskan secara singkat perbedaan HTTP dan HTTPS.', '', '', '', '', '', '', '10']);
            fclose($out);
        }, 'template-soal-cbt.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateAndBuild(Request $request, Exam $exam, ?Question $existing = null): array
    {
        $type = $request->input('type', Question::TYPE_MCQ);

        $rules = [
            'type' => ['required', 'in:mcq,essay'],
            'body' => ['required', 'string', 'max:10000'],
            'points' => ['required', 'numeric', 'min:0.5', 'max:100'],
            'order_no' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'image' => ['nullable', 'image', 'max:2048'],
        ];

        if ($type === Question::TYPE_MCQ) {
            $rules['option_a'] = ['required', 'string', 'max:2000'];
            $rules['option_b'] = ['required', 'string', 'max:2000'];
            $rules['option_c'] = ['nullable', 'string', 'max:2000'];
            $rules['option_d'] = ['nullable', 'string', 'max:2000'];
            $rules['option_e'] = ['nullable', 'string', 'max:2000'];
            $rules['correct_option'] = ['required', 'in:A,B,C,D,E'];
        }

        $validated = $request->validate($rules);

        $options = null;
        $correct = null;
        if ($type === Question::TYPE_MCQ) {
            $options = [];
            foreach (['A', 'B', 'C', 'D', 'E'] as $letter) {
                $val = trim((string) ($validated['option_' . strtolower($letter)] ?? ''));
                if ($val !== '') {
                    $options[] = ['key' => $letter, 'text' => $val];
                }
            }
            $correct = $validated['correct_option'];
        }

        $imagePath = $existing?->image_path;
        if ($request->boolean('remove_image') && $imagePath) {
            Storage::disk('public')->delete($imagePath);
            $imagePath = null;
        }
        if ($request->hasFile('image')) {
            if ($imagePath) {
                Storage::disk('public')->delete($imagePath);
            }
            $imagePath = $request->file('image')->store('questions', 'public');
        }

        return [
            'type' => $type,
            'body' => $validated['body'],
            'image_path' => $imagePath,
            'options' => $options,
            'correct_option' => $correct,
            'points' => $validated['points'],
            'order_no' => $validated['order_no'] ?? ($existing?->order_no ?? ((int) $exam->questions()->max('order_no') + 1)),
        ];
    }
}
