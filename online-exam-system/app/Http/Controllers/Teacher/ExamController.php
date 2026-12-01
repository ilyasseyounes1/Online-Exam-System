<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Http\Requests\ExamRequest;
use App\Models\Exam;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ExamController extends Controller
{
    

public function index(Request $request)
{
    $user    = $request->user();
    $isAdmin = $user->role === 'admin';

    // Admin: all exams. Teacher: only their own.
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
        'title'   => $isAdmin ? 'All Exams' : 'My Exams',
        'isAdmin' => $isAdmin,
        'exams'   => $exams,
        'stats'   => [
            'drafts' => $counts->get('draft', 0),
            'open'   => $counts->get('live', 0),
            'closed' => $counts->get('closed', 0),
        ],
    ]);
}

    public function create()
    {
        $groups = ['ISI-M1-A', 'ISI-M1-B', 'ISI-M1-C'];   // static for now

        return view('teacher.createExam', [
            'title' => 'New exam',
            'groups' => $groups,
            'title' => 'Create Exam',
        ]);
    }

    public function store(ExamRequest $request)
    {
        $data = $request->validated();
        $data['creator_id'] = Auth::id();
        $exam = Exam::create($data);

        return redirect()->route('teacher.index');
    }

    public function edit(Exam $exam)
    {
        return view('teacher.editExam', [
            'title' => 'Edit exam',
            'exam' => $exam,
            'groups' => Exam::GROUPS,
        ]);

    }

    public function update(ExamRequest $request, Exam $exam)
    {
        $data = $request->validated();
        $data['creator_id'] = Auth::id();
        $exam->update($data);

        return to_route('teacher.index');
    }

    public function destroy(Exam $exam)
    {
        $exam->delete();

        return to_route('teacher.index');

    }

    public function publish(Request $request, Exam $exam)
    {

        $exam->update([
            'status' => $exam->status === 'live' ? 'draft' : 'live',
        ]);

        return redirect()->route('teacher.index');
    }
}
