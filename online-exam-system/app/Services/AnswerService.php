<?php

namespace App\Services;

use App\Models\Answer;
use App\Models\Attempt;
use App\Models\Question;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * EXAM-12: Save a student's answer to one question.
 *
 * Rules:
 *   - The attempt must still be open (not submitted, deadline not passed).
 *     The caller checks this; the server clock decides, never the browser.
 *   - Every choice id must belong to that question.
 *   - A "single" question accepts at most one choice.
 *   - An empty list clears the answer (the student unchecked everything).
 */
class AnswerService
{
    /** @param array<int, int|string> $choiceIds */
    public function save(Attempt $attempt, Question $question, array $choiceIds): ?Answer
    {
        $choiceIds = array_values(array_unique(array_map('intval', $choiceIds)));
        sort($choiceIds);

        return DB::transaction(function () use ($attempt, $question, $choiceIds) {
            $lockedAttempt = Attempt::query()
                ->whereKey($attempt->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($lockedAttempt->isOpen(), 409, 'Time is up. This answer was not saved.');

            if ($choiceIds === []) {
                $lockedAttempt->answers()->where('question_id', $question->getKey())->delete();

                return null;
            }

            if ($question->type !== 'multiple' && count($choiceIds) > 1) {
                throw ValidationException::withMessages([
                    'choice_ids' => 'This question accepts only one answer.',
                ]);
            }

            $validIds = $question->choices()->whereIn('id', $choiceIds)->count();

            if ($validIds !== count($choiceIds)) {
                throw ValidationException::withMessages([
                    'choice_ids' => 'One of the selected choices does not belong to this question.',
                ]);
            }

            return $lockedAttempt->answers()->updateOrCreate(
                ['question_id' => $question->getKey()],
                ['choice_ids' => $choiceIds],
            );
        }, 3);
    }
}
