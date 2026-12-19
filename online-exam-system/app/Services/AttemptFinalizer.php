<?php

namespace App\Services;

use App\Models\Attempt;
use Illuminate\Support\Facades\DB;

class AttemptFinalizer
{
    public function __construct(private ExamGrader $grader) {}

    public function submit(Attempt $attempt): Attempt
    {
        return $this->finalize($attempt, false)
            ?? throw new \LogicException('A manual submission cannot be skipped.');
    }

    public function expire(Attempt $attempt): ?Attempt
    {
        return $this->finalize($attempt, true);
    }

    private function finalize(Attempt $attempt, bool $requireExpired): ?Attempt
    {
        return DB::transaction(function () use ($attempt, $requireExpired) {
            $lockedAttempt = Attempt::query()
                ->whereKey($attempt->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedAttempt->submitted_at !== null) {
                return $lockedAttempt;
            }

            $now = now();

            if ($requireExpired && $now->lt($lockedAttempt->deadline_at)) {
                return null;
            }

            $result = $this->grader->grade($lockedAttempt);
            $lockedAttempt->forceFill([
                'score' => $result['score'],
                'max_score' => $result['max_score'],
                'submitted_at' => $now->gte($lockedAttempt->deadline_at)
                    ? $lockedAttempt->deadline_at
                    : $now,
            ])->save();

            return $lockedAttempt;
        }, 3);
    }
}
