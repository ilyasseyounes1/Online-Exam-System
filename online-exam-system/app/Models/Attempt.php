<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attempt extends Model
{
    protected $fillable = ['enrollment_id', 'started_at', 'deadline_at', 'submitted_at'];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'deadline_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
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
}
