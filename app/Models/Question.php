<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'exam_id',
    'type',
    'body',
    'image_path',
    'options',
    'correct_option',
    'points',
    'order_no',
])]
class Question extends Model
{
    public const TYPE_MCQ = 'mcq';
    public const TYPE_ESSAY = 'essay';

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'points' => 'decimal:2',
            'order_no' => 'integer',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(ExamAnswer::class);
    }

    /**
     * Public representation safe to cache and send to students (never includes correct_option).
     */
    public function toStudentPayload(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'body' => $this->body,
            'image_url' => $this->image_path ? asset('storage/' . $this->image_path) : null,
            'options' => $this->options ?? [],
            'points' => (float) $this->points,
            'order_no' => $this->order_no,
        ];
    }
}
