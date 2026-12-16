<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\User;
use DateTime;
use DateTimeZone;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExamController extends Controller
{
    public function index(Request $request): View
    {
        $student = $this->student($request);
        $now = $this->currentDateTime();

        $exams = $student->enrollments()
            ->with(['exam:id,title,instructions,starts_at,ends_at,duration_minutes,status'])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($enrollment) => [
                'exam' => $enrollment->exam,
                'availability' => $enrollment->exam->availabilityStatus($now),
            ]);

        return view('student.my-exams', [
            'title' => 'My Exams',
            'exams' => $exams,
        ]);
    }

    public function start(Request $request, Exam $exam): View
    {
        $student = $this->student($request);

        abort_unless(
            $student->enrollments()->where('exam_id', $exam->getKey())->exists(),
            403
        );

        abort_unless($exam->availabilityStatus($this->currentDateTime()) === 'Available', 403);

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
        ]);
    }

    private function student(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->role === 'student', 403);

        return $user;
    }

    private function currentDateTime(): DateTime
    {
        return new DateTime('now', new DateTimeZone(config('app.timezone')));
    }
}
