<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\ExamAnswer;
use App\Models\ExamSession;
use App\Models\Question;
use Illuminate\Support\Facades\DB;

class ExamGradingService
{
    public function __construct(private readonly ExamCacheService $cache)
    {
    }

    /**
     * Grade all MCQ answers in memory using the cached answer key and persist in a single transaction.
     */
    public function submitAndGrade(
        ExamSession $session,
        string $status = ExamSession::STATUS_SUBMITTED
    ): ExamSession {
        return DB::transaction(function () use ($session, $status) {
            /** @var ExamSession $locked */
            $locked = ExamSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if ($locked->isFinished()) {
                return $locked;
            }

            $exam = $locked->exam()->firstOrFail();
            $answerKey = $this->cache->getAnswerKey($exam);
            $answers = $locked->answers()->get()->keyBy('question_id');

            $scoreMcq = 0.0;
            $scoreEssay = 0.0;
            $answeredCount = 0;
            $upsertRows = [];
            $now = now();

            foreach ($answerKey['questions'] as $questionId => $meta) {
                /** @var ExamAnswer|null $ans */
                $ans = $answers->get($questionId);
                if (! $ans) {
                    continue;
                }

                $hasAnswer = ($meta['type'] === Question::TYPE_MCQ && filled($ans->selected_option))
                    || ($meta['type'] === Question::TYPE_ESSAY && filled(trim((string) $ans->essay_answer)));

                if ($hasAnswer) {
                    $answeredCount++;
                }

                if ($meta['type'] === Question::TYPE_MCQ) {
                    $isCorrect = filled($ans->selected_option)
                        && strtoupper($ans->selected_option) === strtoupper((string) $meta['correct_option']);
                    $earned = $isCorrect ? $meta['points'] : 0.0;
                    $scoreMcq += $earned;

                    $upsertRows[] = [
                        'exam_session_id' => $locked->id,
                        'question_id' => $questionId,
                        'selected_option' => $ans->selected_option,
                        'essay_answer' => $ans->essay_answer,
                        'is_flagged' => (bool) $ans->is_flagged,
                        'is_correct' => $isCorrect,
                        'score_earned' => $earned,
                        'answered_at' => $ans->answered_at,
                        'created_at' => $ans->created_at ?? $now,
                        'updated_at' => $now,
                    ];
                } elseif ($ans->score_earned !== null) {
                    $scoreEssay += (float) $ans->score_earned;
                }
            }

            if ($upsertRows !== []) {
                ExamAnswer::query()->upsert(
                    $upsertRows,
                    ['exam_session_id', 'question_id'],
                    ['is_correct', 'score_earned', 'updated_at']
                );
            }

            $totalPossible = $answerKey['total_points'];
            $finalScore = $totalPossible > 0
                ? round((($scoreMcq + $scoreEssay) / $totalPossible) * 100, 2)
                : 0.0;

            $locked->forceFill([
                'status' => $status,
                'submitted_at' => $now,
                'last_seen_at' => $now,
                'answered_count' => $answeredCount,
                'score_mcq' => round($scoreMcq, 2),
                'score_essay' => $answerKey['has_essay'] ? round($scoreEssay, 2) : null,
                'score_total' => $finalScore,
            ])->save();

            return $locked->fresh();
        });
    }

    /**
     * Recalculate final score after an admin/proctor manually grades essay items.
     */
    public function recalculate(ExamSession $session): ExamSession
    {
        $exam = $session->exam()->firstOrFail();
        $answerKey = $this->cache->getAnswerKey($exam);
        $answers = $session->answers()->get();

        $scoreMcq = 0.0;
        $scoreEssay = 0.0;

        foreach ($answers as $ans) {
            $meta = $answerKey['questions'][$ans->question_id] ?? null;
            if (! $meta) {
                continue;
            }
            if ($meta['type'] === Question::TYPE_MCQ) {
                $scoreMcq += (float) ($ans->score_earned ?? 0);
            } else {
                $scoreEssay += (float) ($ans->score_earned ?? 0);
            }
        }

        $totalPossible = $answerKey['total_points'];
        $finalScore = $totalPossible > 0
            ? round((($scoreMcq + $scoreEssay) / $totalPossible) * 100, 2)
            : 0.0;

        $session->forceFill([
            'score_mcq' => round($scoreMcq, 2),
            'score_essay' => $answerKey['has_essay'] ? round($scoreEssay, 2) : null,
            'score_total' => $finalScore,
        ])->save();

        return $session;
    }
}
