<?php

namespace App\Services;

use App\Models\Attempt;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * EXAM-9: Start (or resume) a student's timed attempt.
 *
 * Rules:
 *   - Only an enrolled student can start, and only while the exam is "Available".
 *   - One attempt per enrollment: starting again returns the same attempt,
 *     so a refresh or a double click never resets the timer.
 *   - deadline = the earlier of (exam end time) and (start time + duration).
 */
class AttemptService
{
    public function start(User $student, Exam $exam): Attempt
    {
        return DB::transaction(function () use ($student, $exam) {
            // Lock the enrollment row so two simultaneous requests
            // cannot both create an attempt.
            $enrollment = Enrollment::query()
                ->where('exam_id', $exam->getKey())
                ->where('student_id', $student->getKey())
                ->lockForUpdate()
                ->first();

            abort_if($enrollment === null, 403, 'You are not enrolled in this exam.');

            // Already started: resume with the same deadline.
            if ($attempt = $enrollment->attempt) {
                return $attempt;
            }

            $now = CarbonImmutable::now();

            abort_unless($exam->availabilityStatus($now) === 'Available', 403, 'This exam is not available.');

            return $enrollment->attempt()->create([
                'started_at' => $now,
                'deadline_at' => $this->deadlineFor($exam, $now),
            ]);
        });
    }

    // The student's attempt for this exam, or null if not started (or not enrolled).
    public function findFor(User $student, Exam $exam): ?Attempt
    {
        return Attempt::query()
            ->whereHas('enrollment', fn ($q) => $q
                ->where('exam_id', $exam->getKey())
                ->where('student_id', $student->getKey()))
            ->first();
    }

    public function deadlineFor(Exam $exam, CarbonImmutable $startedAt): CarbonImmutable
    {
        $examEnd = CarbonImmutable::instance($exam->ends_at);

        if (! $exam->duration_minutes) {
            return $examEnd;
        }

        return $startedAt->addMinutes($exam->duration_minutes)->min($examEnd);
    }
}
