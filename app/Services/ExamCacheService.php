<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Question;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Central cache layer designed to keep hot-path reads (1,000+ concurrent exam takers)
 * off MySQL by serving immutable exam packages and answer keys from Redis/cache memory.
 */
class ExamCacheService
{
    public const TTL_HOURS = 6;
    public const MONITOR_TTL_SECONDS = 5;

    public static function publicQuestionsKey(int $examId): string
    {
        return "cbt:exam:{$examId}:questions_public";
    }

    public static function answerKeyKey(int $examId): string
    {
        return "cbt:exam:{$examId}:answer_key";
    }

    public static function summaryKey(int $examId): string
    {
        return "cbt:exam:{$examId}:summary";
    }

    /**
     * Returns ordered list of questions without correct answers, keyed by question ID.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPublicQuestions(Exam $exam): array
    {
        return Cache::remember(
            self::publicQuestionsKey($exam->id),
            now()->addHours(self::TTL_HOURS),
            function () use ($exam) {
                return $exam->questions()
                    ->get()
                    ->mapWithKeys(fn (Question $q) => [$q->id => $q->toStudentPayload()])
                    ->all();
            }
        );
    }

    /**
     * Returns cached answer key and total possible points for ultra-fast grading spikes.
     *
     * @return array{questions: array<int, array{type:string, correct_option:?string, points:float}>, total_points: float, has_essay: bool}
     */
    public function getAnswerKey(Exam $exam): array
    {
        return Cache::remember(
            self::answerKeyKey($exam->id),
            now()->addHours(self::TTL_HOURS),
            function () use ($exam) {
                $questions = [];
                $totalPoints = 0.0;
                $hasEssay = false;

                foreach ($exam->questions()->get(['id', 'type', 'correct_option', 'points']) as $q) {
                    $pts = (float) $q->points;
                    $questions[$q->id] = [
                        'type' => $q->type,
                        'correct_option' => $q->correct_option,
                        'points' => $pts,
                    ];
                    $totalPoints += $pts;
                    if ($q->type === Question::TYPE_ESSAY) {
                        $hasEssay = true;
                    }
                }

                return [
                    'questions' => $questions,
                    'total_points' => $totalPoints,
                    'has_essay' => $hasEssay,
                ];
            }
        );
    }

    /**
     * Short-lived summary stats so multiple proctors polling simultaneously don't hammer MySQL.
     */
    public function getExamSummary(Exam $exam): array
    {
        return Cache::remember(
            self::summaryKey($exam->id),
            now()->addSeconds(self::MONITOR_TTL_SECONDS),
            function () use ($exam) {
                $stats = DB::table('exam_sessions')
                    ->where('exam_id', $exam->id)
                    ->selectRaw("
                        COUNT(*) as total_sessions,
                        SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress,
                        SUM(CASE WHEN status IN ('submitted', 'force_submitted') THEN 1 ELSE 0 END) as submitted,
                        SUM(violation_count) as total_violations,
                        AVG(score_total) as avg_score
                    ")
                    ->first();

                $onlineThreshold = now()->subSeconds(90);
                $onlineNow = DB::table('exam_sessions')
                    ->where('exam_id', $exam->id)
                    ->where('status', ExamSession::STATUS_IN_PROGRESS)
                    ->where('last_seen_at', '>=', $onlineThreshold)
                    ->count();

                return [
                    'total_sessions' => (int) ($stats->total_sessions ?? 0),
                    'in_progress' => (int) ($stats->in_progress ?? 0),
                    'submitted' => (int) ($stats->submitted ?? 0),
                    'online_now' => $onlineNow,
                    'total_violations' => (int) ($stats->total_violations ?? 0),
                    'avg_score' => $stats->avg_score !== null ? round((float) $stats->avg_score, 2) : null,
                    'generated_at' => now()->toIso8601String(),
                ];
            }
        );
    }

    public function forgetExam(int $examId): void
    {
        Cache::forget(self::publicQuestionsKey($examId));
        Cache::forget(self::answerKeyKey($examId));
        Cache::forget(self::summaryKey($examId));
    }

    /**
     * Pre-warms exam cache before an exam begins (recommended before 1,000 students click Mulai).
     */
    public function warmExam(Exam $exam): void
    {
        $this->forgetExam($exam->id);
        $this->getPublicQuestions($exam);
        $this->getAnswerKey($exam);
    }
}
