<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Http\Requests\ExamRequest;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\Group;
use App\Services\ExamPublicationService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ExamController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $isAdmin = $user->role === 'admin';

        // Admin: all exams. Teacher: only their own.
        $query = $isAdmin ? Exam::query() : $user->exams();

        $exams = (clone $query)
            ->with(['creator', 'groups'])
            ->latest()
            ->get();

        $counts = (clone $query)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return view('teacher.exam', [
            'title' => $isAdmin ? 'All Exams' : 'My Exams',
            'isAdmin' => $isAdmin,
            'exams' => $exams,
            'stats' => [
                'drafts' => $counts->get('draft', 0),
                'open' => $counts->get('open', 0),
                'closed' => $counts->get('closed', 0),
            ],
        ]);
    }

    public function create()
    {
        $groups = Group::query()->orderBy('name')->get();

        return view('teacher.createExam', [
            'title' => 'New exam',
            'groups' => $groups,

        ]);
    }

    // Save a new exam with its questions
    public function store(ExamRequest $request)
    {
        $data = $request->validated();
        $groupIds = $data['groups'] ?? [];
        unset($data['groups']);
        $questions = Arr::pull($data, 'questions', []);
        $data['creator_id'] = Auth::id();

        DB::transaction(function () use ($data, $groupIds, $questions) {
            $exam = Exam::create($data);
            Exam::query()->whereKey($exam->getKey())->lockForUpdate()->firstOrFail();
            $this->lockGroups($groupIds);
            $exam->groups()->sync($groupIds);
            $this->saveQuestions($exam, $questions);
        });

        return redirect()->route('teacher.index');
    }

    // Form filled with the exam and its questions
    public function edit(Exam $exam)
    {
        Gate::authorize('update', $exam);
        $groups = Group::query()->orderBy('name')->get();

        // Load questions and their choices to pre-fill the form
        $exam->load('questions.choices');

        return view('teacher.editExam', [
            'title' => 'Edit exam',
            'exam' => $exam,
            'groups' => $groups,
        ]);
    }

    // Update the exam and replace its questions
    public function update(ExamRequest $request, Exam $exam)
    {
        $data = $request->validated();
        $groupIds = $data['groups'] ?? [];
        unset($data['groups']);
        $hasQuestions = array_key_exists('questions', $data);
        $questions = Arr::pull($data, 'questions', []);

        DB::transaction(function () use ($exam, $data, $groupIds, $hasQuestions, $questions) {
            $lockedExam = Exam::query()->whereKey($exam->getKey())->lockForUpdate()->firstOrFail();
            Gate::authorize('update', $lockedExam);

            $existingGroupIds = DB::table('exam_group')
                ->where('exam_id', $lockedExam->getKey())
                ->orderBy('group_id')
                ->pluck('group_id')
                ->all();
            $this->lockGroups(array_merge($existingGroupIds, $groupIds));
            DB::table('exam_group')
                ->where('exam_id', $lockedExam->getKey())
                ->orderBy('group_id')
                ->lockForUpdate()
                ->get();

            $lockedExam->update($data);
            $lockedExam->groups()->sync($groupIds);

            if ($hasQuestions) {
                $this->lockQuestionTree($lockedExam);
                $lockedExam->questions()->delete();
                $this->saveQuestions($lockedExam, $questions);
            }
        });

        return to_route('teacher.index')->with('status', 'Exam updated.');
    }

    public function destroy(Exam $exam)
    {
        Gate::authorize('delete', $exam);

        DB::transaction(function () use ($exam) {
            $lockedExam = Exam::query()->whereKey($exam->getKey())->lockForUpdate()->firstOrFail();
            Gate::authorize('delete', $lockedExam);

            $groupIds = DB::table('exam_group')
                ->where('exam_id', $lockedExam->getKey())
                ->orderBy('group_id')
                ->pluck('group_id')
                ->all();
            $this->lockGroups($groupIds);
            DB::table('exam_group')
                ->where('exam_id', $lockedExam->getKey())
                ->orderBy('group_id')
                ->lockForUpdate()
                ->get();
            $this->lockQuestionTree($lockedExam);

            $lockedExam->delete();
        });

        return to_route('teacher.index');
    }

    public function publish(Request $request, Exam $exam)
    {
        app(ExamPublicationService::class)->publish($request->user(), $exam);

        return redirect()->route(
            $request->user()->role === 'admin' ? 'admin.index' : 'teacher.index'
        );
    }

    public function publishResults(Exam $exam)
    {
        DB::transaction(function () use ($exam) {
            $lockedExam = Exam::lockForUpdate()->findOrFail($exam->id);

            if ($lockedExam->results_published_at !== null) {
                return;
            }

            if (! $lockedExam->hasEnded()) {
                throw ValidationException::withMessages([
                    'results' => 'Wait until the exam has closed before publishing results.',
                ]);
            }

            // AttemptService locks the same enrollments when students start an attempt.
            $enrollments = $lockedExam->enrollments()->lockForUpdate()->with('attempt')->get();
            foreach ($enrollments as $enrollment) {
                $attempt = $enrollment->attempt;
                if ($attempt === null) {
                    continue;
                }

                if ($attempt->submitted_at === null || $attempt->score === null || $attempt->max_score === null) {
                    throw ValidationException::withMessages([
                        'results' => 'Wait until every started attempt has been submitted and graded.',
                    ]);
                }
            }

            $lockedExam->results_published_at = now();
            $lockedExam->save();
        });

        return to_route('teacher.results', $exam);
    }

    public function results(Request $request, Exam $exam)
    {
        Gate::authorize('viewResults', $exam);

        $enrollments = $exam->enrollments()
            ->with(['student', 'group', 'attempt'])
            ->orderBy('student_id')
            ->get();

        $enrollments->each(function (Enrollment $enrollment) use ($exam): void {
            $attempt = $enrollment->attempt;
            $enrollment->setAttribute('participation_status', match (true) {
                $attempt?->submitted_at !== null => 'Completed',
                $attempt !== null => 'In Progress',
                $exam->hasEnded() => 'Absent',
                default => 'Not Started',
            });
        });

        return view('teacher.results', [
            'exam' => $exam,
            'enrollments' => $enrollments,
            'isAdmin' => $request->user()->role === 'admin',
        ]);
    }

    private function lockGroups(array $groupIds): void
    {
        $groupIds = array_values(array_unique(array_map('intval', $groupIds)));

        if ($groupIds === []) {
            return;
        }

        $lockedCount = Group::query()
            ->whereIn('id', $groupIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->count();

        if ($lockedCount !== count($groupIds)) {
            throw ValidationException::withMessages([
                'groups' => 'One or more selected groups are no longer available.',
            ]);
        }
    }

    private function lockQuestionTree(Exam $exam): void
    {
        $questionIds = DB::table('questions')
            ->where('exam_id', $exam->getKey())
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id')
            ->all();

        if ($questionIds !== []) {
            DB::table('choices')
                ->whereIn('question_id', $questionIds)
                ->orderBy('question_id')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
        }
    }

    // ----- Helper used by store() and update() -----

    // Create the questions of an exam, and the choices of each question
    private function saveQuestions(Exam $exam, array $questions): void
    {
        // array_values() makes sure the indexes are 0,1,2... (used for "position")
        foreach (array_values($questions) as $qIndex => $q) {
            $question = $exam->questions()->create([
                'prompt' => $q['prompt'],
                'type' => $q['type'],
                'points' => $q['points'],
                'position' => $qIndex + 1,
            ]);

            // The form sends the INDEXES of the correct choices, e.g. correct = [0, 2]
            $correctIndexes = array_map('intval', $q['correct'] ?? []);

            foreach (array_values($q['choices']) as $cIndex => $choice) {
                $question->choices()->create([
                    'text' => $choice['text'],
                    'is_correct' => in_array($cIndex, $correctIndexes, true),
                    'position' => $cIndex + 1,
                ]);
            }
        }
    }
}
