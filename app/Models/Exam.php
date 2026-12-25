<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'title',
    'subject',
    'description',
    'token',
    'duration_minutes',
    'starts_at',
    'ends_at',
    'is_published',
    'shuffle_questions',
    'shuffle_options',
    'show_result',
    'max_violations',
    'passing_score',
    'total_questions',
])]
class Exam extends Model
{
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_published' => 'boolean',
            'shuffle_questions' => 'boolean',
            'shuffle_options' => 'boolean',
            'show_result' => 'boolean',
            'passing_score' => 'decimal:2',
            'duration_minutes' => 'integer',
            'max_violations' => 'integer',
            'total_questions' => 'integer',
        ];
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class)->orderBy('order_no')->orderBy('id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(ExamSession::class);
    }

    public static function generateToken(): string
    {
        // Unambiguous uppercase alphanumeric characters (excludes 0/O, 1/I)
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $token = '';
        for ($i = 0; $i < 6; $i++) {
            $token .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        return $token;
    }

    public function isOpenNow(): bool
    {
        $now = now();
        return $this->is_published && $now->between($this->starts_at, $this->ends_at);
    }

    public function statusLabel(): string
    {
        if (! $this->is_published) {
            return 'Draft';
        }
        $now = now();
        if ($now->lt($this->starts_at)) {
            return 'Terjadwal';
        }
        if ($now->gt($this->ends_at)) {
            return 'Selesai';
        }
        return 'Aktif';
    }

    public function refreshQuestionCount(): void
    {
        $this->forceFill([
            'total_questions' => $this->questions()->count(),
        ])->save();
    }
}
