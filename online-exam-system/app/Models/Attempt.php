<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Attempt extends Model
{
    protected $fillable = [
        'enrollment_id',
        'started_at',
        'deadline_at',
        'submitted_at',
        'score',
        'max_score',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'deadline_at' => 'datetime',
            'submitted_at' => 'datetime',
            'score' => 'decimal:2',
            'max_score' => 'decimal:2',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    // EXAM-12: saved answers, one per question.
    public function answers(): HasMany
    {
        return $this->hasMany(Answer::class);
    }

    // EXAM-12: [question_id => [choice_id, ...]] to re-check the inputs after a refresh.
    public function selectedChoices(): array
    {
        return $this->answers->mapWithKeys(fn (Answer $answer) => [
            $answer->question_id => array_map('intval', $answer->choice_ids),
        ])->all();
    }

    // EXAM-9: an attempt is open until it is submitted or its deadline passes.
    public function isOpen(?DateTimeInterface $now = null): bool
    {
        $now ??= now();

        return $this->submitted_at === null && $now < $this->deadline_at;
    }

    // Seconds left before the deadline (never negative). Used by the timer (EXAM-30).
    public function secondsRemaining(?DateTimeInterface $now = null): int
    {
        $now ??= now();

        return max(0, $this->deadline_at->getTimestamp() - $now->getTimestamp());
    }

    // EXAM-30: "29:59" or "1:05:00". Same format as the JavaScript countdown.
    public function timeRemainingLabel(?DateTimeInterface $now = null): string
    {
        $seconds = $this->secondsRemaining($now);
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $secs = $seconds % 60;

        return $hours > 0
            ? sprintf('%d:%02d:%02d', $hours, $minutes, $secs)
            : sprintf('%02d:%02d', $minutes, $secs);
    }

    // EXAM-30: timer colour. Warning under 5 minutes, danger under 1 minute.
    public function timerState(?DateTimeInterface $now = null): string
    {
        $seconds = $this->secondsRemaining($now);

        return match (true) {
            $seconds <= 60 => 'danger',
            $seconds <= 300 => 'warning',
            default => 'normal',
        };
    }
}
