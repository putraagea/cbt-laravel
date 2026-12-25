<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'exam_id',
    'user_id',
    'status',
    'started_at',
    'expires_at',
    'submitted_at',
    'question_order',
    'option_orders',
    'active_token',
    'answered_count',
    'violation_count',
    'score_mcq',
    'score_essay',
    'score_total',
    'ip_address',
    'last_seen_at',
])]
class ExamSession extends Model
{
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_FORCE_SUBMITTED = 'force_submitted';

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'submitted_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'question_order' => 'array',
            'option_orders' => 'array',
            'answered_count' => 'integer',
            'violation_count' => 'integer',
            'score_mcq' => 'decimal:2',
            'score_essay' => 'decimal:2',
            'score_total' => 'decimal:2',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(ExamAnswer::class);
    }

    public function violations(): HasMany
    {
        return $this->hasMany(ExamViolation::class)->orderByDesc('created_at');
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [self::STATUS_SUBMITTED, self::STATUS_FORCE_SUBMITTED], true);
    }

    public function remainingSeconds(): int
    {
        if ($this->isFinished()) {
            return 0;
        }
        return max(0, now()->diffInSeconds($this->expires_at, false));
    }
}
