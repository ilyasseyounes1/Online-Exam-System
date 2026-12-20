<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveAnswerRequest;
use App\Models\Exam;
use App\Models\Question;
use App\Models\User;
use App\Services\AnswerService;
use App\Services\AttemptFinalizer;
use App\Services\AttemptService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExamController extends Controller
{
    public function __construct(
        private AttemptService $attempts,
        private AnswerService $answers,
        private AttemptFinalizer $finalizer,
    ) {}

    public function index(Request $request): View
    {
        $student = $this->student($request);
        $now = $this->currentDateTime();

        $exams = $student->enrollments()
            ->with(['exam:id,title,instructions,starts_at,ends_at,duration_minutes,status', 'attempt'])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($enrollment) => [
                'exam' => $enrollment->exam,
                'availability' => $enrollment->exam->availabilityStatus($now),
                // EXAM-9: lets the page show Start, Resume or "Time is up".
                'attempt' => $enrollment->attempt,
            ]);

        return view('student.my-exams', [
            'title' => 'My Exams',
            'exams' => $exams,
        ]);
    }

    public function results(Request $request): View
    {
        $enrollments = $this->student($request)->enrollments()
            ->with(['exam:id,title,starts_at,results_published_at'])
            ->orderByDesc('created_at')
            ->get();

        $enrollments
            ->filter(fn ($enrollment) => $enrollment->exam->results_published_at !== null)
            ->load(['attempt:id,enrollment_id,score,max_score']);

        $results = $enrollments->map(function ($enrollment): array {
            $exam = $enrollment->exam;
            $isReleased = $exam->results_published_at !== null;
            $attempt = $isReleased ? $enrollment->attempt : null;

            return [
                'title' => $exam->title,
                'date' => $exam->starts_at?->format('M j, Y g:i A') ?? 'Not scheduled',
                'status' => ! $isReleased ? 'Pending' : ($attempt === null ? 'Absent' : 'Published'),
                'score' => $attempt?->score,
                'max_score' => $attempt?->max_score,
            ];
        });

        return view('student.my-results', [
            'title' => 'My Results',
            'results' => $results,
        ]);
    }

    // EXAM-9: POST — create the attempt (or reuse it) and open the exam page.
    public function start(Request $request, Exam $exam): RedirectResponse
    {
        $this->attempts->start($this->student($request), $exam);

        return to_route('student.exams.attempt', $exam);
    }

    // EXAM-9: GET — show the running attempt. A refresh keeps the same deadline.
    public function show(Request $request, Exam $exam): View|RedirectResponse
    {
        $student = $this->student($request);

        abort_unless(
            $student->enrollments()->where('exam_id', $exam->getKey())->exists(),
            403
        );

        $attempt = $this->attempts->findFor($student, $exam);

        if ($attempt === null) {
            // Not started yet: the student must use the Start button (POST).
            abort_unless($exam->availabilityStatus($this->currentDateTime()) === 'Available', 403);

            return to_route('student.exams.index')
                ->with('status', 'Start the exam from My Exams first.');
        }

        if (! $attempt->isOpen()) {
            if ($attempt->submitted_at !== null && $attempt->submitted_at->lt($attempt->deadline_at)) {
                return to_route('student.exams.index')->with('status', 'Exam already submitted.');
            }

            if ($attempt->submitted_at === null) {
                $this->finalizer->expire($attempt);
            }

            return to_route('student.exams.index')
                ->with('status', 'Time is up for "'.$exam->title.'".');
        }

        $exam->load([
            'questions' => fn ($query) => $query->select([
                'id',
                'exam_id',
                'prompt',
                'type',
                'points',
                'position',
            ]),
            'questions.choices' => fn ($query) => $query->select([
                'id',
                'question_id',
                'text',
                'position',
            ])->orderBy('position'),
        ]);

        return view('student.exam-attempt', [
            'title' => $exam->title,
            'exam' => $exam,
            'attempt' => $attempt,
            // EXAM-12: answers saved before a refresh come back checked.
            'selected' => $attempt->selectedChoices(),
        ]);
    }

    // EXAM-12: PUT (JSON) — save the answer to one question while the attempt is open.
    public function saveAnswer(SaveAnswerRequest $request, Exam $exam, Question $question): JsonResponse
    {
        $attempt = $this->attempts->findFor($this->student($request), $exam);

        abort_if($attempt === null, 403, 'Start the exam first.');

        // The server clock decides: after the deadline nothing is saved.
        if (! $attempt->isOpen()) {
            if ($attempt->submitted_at === null) {
                $this->finalizer->expire($attempt);
            }

            return response()->json(['message' => 'Time is up. This answer was not saved.'], 409);
        }

        $answer = $this->answers->save($attempt, $question, $request->choiceIds());

        return response()->json([
            'question_id' => $question->getKey(),
            'choice_ids' => $answer?->choice_ids ?? [],
            'saved_at' => now()->toIso8601String(),
        ]);
    }

    public function submit(Request $request, Exam $exam): RedirectResponse
    {
        $student = $this->student($request);
        $attempt = $this->attempts->findFor($student, $exam);

        abort_if($attempt === null, 403, 'Start the exam first.');

        $finalAttempt = $this->finalizer->submit($attempt);

        if ($exam->results_published_at === null) {
            return to_route('student.exams.index')->with('status', 'Exam submitted. Results pending.');
        }

        return to_route('student.exams.index')->with(
            'status',
            'Exam submitted. Score: '.$finalAttempt->score.' / '.$finalAttempt->max_score.'.'
        );
    }

    public function expire(Request $request, Exam $exam): JsonResponse
    {
        $student = $this->student($request);
        $attempt = $this->attempts->findFor($student, $exam);

        abort_if($attempt === null, 403, 'Start the exam first.');

        $finalAttempt = $this->finalizer->expire($attempt);

        if ($finalAttempt === null) {
            return response()->json(['message' => 'The attempt deadline has not passed.'], 409);
        }

        $result = [
            'submitted_at' => $finalAttempt->submitted_at?->toIso8601String(),
        ];
        if ($exam->results_published_at !== null) {
            $result['score'] = $finalAttempt->score;
            $result['max_score'] = $finalAttempt->max_score;
        }

        return response()->json($result);
    }

    private function student(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->role === 'student', 403);

        return $user;
    }

    // Laravel's clock (app timezone). Same clock as AttemptService, and tests can freeze it.
    private function currentDateTime(): DateTimeInterface
    {
        return now();
    }
}
