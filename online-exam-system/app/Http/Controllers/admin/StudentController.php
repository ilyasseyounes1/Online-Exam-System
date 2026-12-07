<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveAccountRequest;
use App\Models\Group;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

use Illuminate\Support\Facades\Hash;
use App\Models\Exam;
class StudentController extends Controller
{
    public function index(): View
    {
        $students = User::query()
            ->with('group')
            ->where('role', 'student')
            ->orderBy('name')
            ->paginate(15);

        return view('admin.accounts.students.index', compact('students'));
    }

    public function create(): View
    {
        $groups = Group::query()->orderBy('name')->get();

        return view('admin.accounts.students.create', compact('groups'));
    }

    public function store(SaveAccountRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'role' => 'student',
            'group_id' => $validated['group_id'] ?? null,
        ]);

        return to_route('admin.students.index')
            ->with('status', 'Student account created.');
    }

    public function show(User $student): View
    {
        $this->ensureStudent($student);
        $student->load('group');

        return view('admin.accounts.students.show', compact('student'));
    }

    public function edit(User $student): View
    {
        $this->ensureStudent($student);
        $groups = Group::query()->orderBy('name')->get();

        return view('admin.accounts.students.edit', compact('student', 'groups'));
    }

    public function update(SaveAccountRequest $request, User $student): RedirectResponse
    {
        $this->ensureStudent($student);
        $validated = $request->validated();

        $student->name = $validated['name'];
        $student->email = $validated['email'];
        $student->group_id = $validated['group_id'] ?? null;

        if (! empty($validated['password'])) {
            $student->password = $validated['password'];
        }

        $student->save();

        return to_route('admin.students.show', $student)
            ->with('status', 'Student account updated.');
    }

    public function destroy(User $student): RedirectResponse
    {
        $this->ensureStudent($student);
        $student->delete();

        return to_route('admin.students.index')
            ->with('status', 'Student account deleted.');
    }

    private function ensureStudent(User $student): void
    {
        abort_unless($student->role === 'student', 404);
    }
}
