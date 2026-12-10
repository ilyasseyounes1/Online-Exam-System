<?php

namespace App\Services;

use App\Models\Choice;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\Group;
use App\Models\Question;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ExamPublicationService
{
    public function publish(User $actor, Exam $exam): void
    {
        DB::transaction(function () use ($actor, $exam) {
            $lockedExam = Exam::query()
                ->whereKey($exam->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            Gate::forUser($actor)->authorize('publish', $lockedExam);

            if ($lockedExam->status !== 'draft') {
                $this->reject('status', 'Only draft exams can be published.');
            }

            $groupIds = DB::table('exam_group')
                ->where('exam_id', $lockedExam->getKey())
                ->orderBy('group_id')
                ->pluck('group_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            if ($groupIds === []) {
                $this->reject('groups', 'Select at least one group before publishing.');
            }

            $groups = Group::query()
                ->whereIn('id', $groupIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($groups->count() !== count($groupIds)) {
                $this->reject('groups', 'One or more selected groups are no longer available.');
            }

            $pivotRows = DB::table('exam_group')
                ->where('exam_id', $lockedExam->getKey())
                ->orderBy('group_id')
                ->lockForUpdate()
                ->get();

            if ($pivotRows->count() !== count($groupIds)) {
                $this->reject('groups', 'The exam groups changed during publication. Please retry.');
            }

            if (! $lockedExam->duration_minutes || $lockedExam->duration_minutes < 1) {
                $this->reject('duration_minutes', 'The exam duration must be greater than zero.');
            }

            if ($lockedExam->starts_at === null) {
                $this->reject('starts_at', 'A start date is required before publishing.');
            }

            if ($lockedExam->ends_at === null) {
                $this->reject('ends_at', 'An end date is required before publishing.');
            }

            if (! $lockedExam->ends_at->greaterThan($lockedExam->starts_at)) {
                $this->reject('ends_at', 'The end date must be after the start date.');
            }

            $questions = Question::query()
                ->where('exam_id', $lockedExam->getKey())
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($questions->isEmpty()) {
                $this->reject('questions', 'Add at least one question before publishing.');
            }

            $choicesByQuestion = Choice::query()
                ->whereIn('question_id', $questions->modelKeys())
                ->orderBy('question_id')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->groupBy('question_id');

            foreach ($questions as $question) {
                $questionKey = "questions.{$question->getKey()}";

                if (trim((string) $question->prompt) === '') {
                    $this->reject("{$questionKey}.prompt", 'Every question must have a statement.');
                }

                $choices = $choicesByQuestion->get($question->getKey(), collect());

                if ($choices->count() < 2) {
                    $this->reject("{$questionKey}.choices", 'Every question must have at least two choices.');
                }

                foreach ($choices as $choice) {
                    if (trim((string) $choice->text) === '') {
                        $this->reject("{$questionKey}.choices", 'Choice text cannot be empty.');
                    }
                }

                $correctCount = $choices->where('is_correct', true)->count();

                if ($question->type === 'single' && $correctCount !== 1) {
                    $this->reject("{$questionKey}.correct", 'A single-answer question must have exactly one correct choice.');
                }

                if ($question->type === 'multiple' && $correctCount < 1) {
                    $this->reject("{$questionKey}.correct", 'A multiple-answer question must have at least one correct choice.');
                }

                if (! in_array($question->type, ['single', 'multiple'], true)) {
                    $this->reject("{$questionKey}.type", 'The question type is not supported.');
                }
            }

            $students = User::query()
                ->where('role', 'student')
                ->whereIn('group_id', $groupIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'group_id']);

            $studentsById = $students->keyBy('id');

            foreach ($studentsById as $student) {
                Enrollment::query()->create([
                    'exam_id' => $lockedExam->getKey(),
                    'student_id' => $student->getKey(),
                    'group_id' => $student->group_id,
                ]);
            }

            $lockedExam->status = 'open';
            $lockedExam->published_at = now();
            $lockedExam->save();
        }, 3);
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
