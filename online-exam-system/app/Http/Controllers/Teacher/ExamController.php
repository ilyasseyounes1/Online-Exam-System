<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Http\Requests\ExamRequest;
use App\Models\Exam;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

use App\Models\User;
use App\Models\Group;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
class ExamController extends Controller
{


public function index(Request $request)
{
    $user    = $request->user();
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
        $groups = Group::query()->orderBy('name')->get();

        return view('teacher.createExam', [
            'title' => 'New exam',
            'groups' => $groups,
        ]);
    }

    public function store(ExamRequest $request)
    {
        $data = $request->validated();
        $groupIds = $data['groups'] ?? [];
        unset($data['groups']);

        $data['creator_id'] = Auth::id();
        $exam = Exam::create($data);
        $exam->groups()->sync($groupIds);

        return redirect()->route('teacher.index');
    }

    public function edit(Exam $exam)
    {
        Gate::authorize('update', $exam);
        $groups = Group::query()->orderBy('name')->get();

        return view('teacher.editExam', [
            'title' => 'Edit exam',
            'exam' => $exam,
            'groups' => $groups,
        ]);

    }

    public function update(ExamRequest $request, Exam $exam)
    {
        $data = $request->validated();
        $groupIds = $data['groups'] ?? [];
        unset($data['groups']);

        $exam->update($data);
        $exam->groups()->sync($groupIds);

        return to_route('teacher.index');
    }

    public function destroy(Exam $exam)
    {
        Gate::authorize('delete', $exam);
        $exam->delete();

        return to_route('teacher.index');

    }

    public function publish(Request $request, Exam $exam)
    {
        Gate::authorize('publish', $exam);

        $exam->update([
            'status' => $exam->status === 'live' ? 'draft' : 'live',
        ]);

        return redirect()->route('teacher.index');
    }
}
