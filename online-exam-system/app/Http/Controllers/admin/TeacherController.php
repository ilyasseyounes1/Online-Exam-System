<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveAccountRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class TeacherController extends Controller
{
    public function index(): View
    {
        $teachers = User::query()
            ->where('role', 'teacher')
            ->orderBy('name')
            ->paginate(15);

        return view('admin.accounts.teachers.index', compact('teachers'));
    }

    public function create(): View
    {
        return view('admin.accounts.teachers.create');
    }

    public function store(SaveAccountRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'role' => 'teacher',
        ]);

        return to_route('admin.teachers.index')
            ->with('status', 'Teacher account created.');
    }

    public function show(User $teacher): View
    {
        $this->ensureTeacher($teacher);

        return view('admin.accounts.teachers.show', compact('teacher'));
    }

    public function edit(User $teacher): View
    {
        $this->ensureTeacher($teacher);

        return view('admin.accounts.teachers.edit', compact('teacher'));
    }

    public function update(SaveAccountRequest $request, User $teacher): RedirectResponse
    {
        $this->ensureTeacher($teacher);
        $validated = $request->validated();

        $teacher->name = $validated['name'];
        $teacher->email = $validated['email'];

        if (! empty($validated['password'])) {
            $teacher->password = $validated['password'];
        }

        $teacher->save();

        return to_route('admin.teachers.show', $teacher)
            ->with('status', 'Teacher account updated.');
    }

    public function destroy(User $teacher): RedirectResponse
    {
        $this->ensureTeacher($teacher);
        $teacher->delete();

        return to_route('admin.teachers.index')
            ->with('status', 'Teacher account deleted.');
    }

    private function ensureTeacher(User $teacher): void
    {
        abort_unless($teacher->role === 'teacher', 404);
    }
}
