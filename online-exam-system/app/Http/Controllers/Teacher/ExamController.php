<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Http\Requests\ExamRequest;
use App\Models\Exam;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

use Illuminate\Support\Facades\Route;
class ExamController extends Controller
{
    // List of exams (admin: all exams, teacher: only their own)
    public function index(Request $request)
    {
        $user = $request->user();
        $isAdmin = $user->role === 'admin';

        $query = $isAdmin ? Exam::query() : $user->exams();

        $exams = (clone $query)
            ->with('creator')          // needed to show the teacher's name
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
                'open' => $counts->get('live', 0),
                'closed' => $counts->get('closed', 0),
            ],
        ]);
    }

    // Empty form
    public function create()
    {
        return view('teacher.createExam', [
            'title' => 'Create Exam',
            'groups' => Exam::GROUPS,
        ]);
    }

    // Save a new exam with its questions
    public function store(ExamRequest $request)
    {
        $data = $request->validated();

        // Separate the questions from the exam fields
        $questions = Arr::pull($data, 'questions', []);
        $data['creator_id'] = Auth::id();

        // Transaction: if anything fails, nothing is saved
        // (no exam without questions, no question without choices)
        DB::transaction(function () use ($data, $questions) {
            $exam = Exam::create($data);
            $this->saveQuestions($exam, $questions);
        });

        return redirect()->route('teacher.index');
    }

    // Form filled with the exam and its questions
    public function edit(Exam $exam)
    {
        if($exam->status == 'live'){return 'you have to unplish the exam';};
        // Load questions and their choices to pre-fill the form
        $exam->load('questions.choices');

        return view('teacher.editExam', [
            'title' => 'Edit exam',
            'exam' => $exam,
            'groups' => Exam::GROUPS,
        ]);
    }

    // Update the exam and replace its questions
    public function update(ExamRequest $request, Exam $exam)
    {
        $data = $request->validated();
        $questions = Arr::pull($data, 'questions', []);

        DB::transaction(function () use ($exam, $data, $questions) {
            $exam->update($data);

            // Replace all questions: the old ones are deleted (their choices too,
            // thanks to cascadeOnDelete), then recreated from the form.
            $exam->questions()->delete();
            $this->saveQuestions($exam, $questions);
        });

        return to_route('teacher.index')->with('status', 'Exam updated.');
    }

    public function destroy(Exam $exam)
    {
        $exam->delete();

        return to_route('teacher.index');
    }

    // Toggle between draft and live
    public function publish(Request $request, Exam $exam)
    {
        $exam->update([
            'status' => $exam->status === 'live' ? 'draft' : 'live',
        ]);

        return redirect()->route('teacher.index');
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
