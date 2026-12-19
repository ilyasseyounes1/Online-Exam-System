<?php

namespace App\Services;

use App\Models\Attempt;
use App\Models\Enrollment;

class ExamGrader
{
    /**
     * @return array{score: string, max_score: string}
     */
    public function grade(Attempt $attempt): array
    {
        $enrollment = Enrollment::query()
            ->with('exam.questions.choices')
            ->whereKey($attempt->enrollment_id)
            ->firstOrFail();

        $answers = $attempt->answers()
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['question_id', 'choice_ids'])
            ->keyBy('question_id');

        $score = 0.0;
        $maxScore = 0;

        foreach ($enrollment->exam->questions as $question) {
            $points = (int) $question->points;
            $maxScore += $points;

            $correctChoiceIds = $question->choices
                ->where('is_correct', true)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            if ($correctChoiceIds === []) {
                continue;
            }

            $selectedChoiceIds = array_values(array_unique(array_map(
                'intval',
                $answers->get($question->getKey())?->choice_ids ?? []
            )));
            $correctSelections = count(array_intersect($selectedChoiceIds, $correctChoiceIds));
            $incorrectSelections = count(array_diff($selectedChoiceIds, $correctChoiceIds));
            $questionScore = $points * (
                ($correctSelections - $incorrectSelections) / count($correctChoiceIds)
            );

            $score += max(0, $questionScore);
        }

        return [
            'score' => number_format(round($score, 2, PHP_ROUND_HALF_UP), 2, '.', ''),
            'max_score' => number_format($maxScore, 2, '.', ''),
        ];
    }
}
