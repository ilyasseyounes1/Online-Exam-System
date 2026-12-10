<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveAccountRequest;
use App\Models\Group;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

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

        DB::transaction(function () use ($validated) {
            $groupId = $validated['group_id'] ?? null;
            $this->lockGroups($groupId === null ? [] : [$groupId]);

            User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'role' => 'student',
                'group_id' => $groupId,
            ]);
        }, 3);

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

        $candidateGroupId = $student->group_id;
        $newGroupId = $validated['group_id'] ?? null;

        DB::transaction(function () use ($student, $validated, $candidateGroupId, $newGroupId) {
            $this->lockGroups(array_filter([$candidateGroupId, $newGroupId], fn ($id) => $id !== null));

            $lockedStudent = User::query()->whereKey($student->getKey())->lockForUpdate()->firstOrFail();
            $this->ensureStudent($lockedStudent);

            if ($lockedStudent->group_id !== $candidateGroupId) {
                throw ValidationException::withMessages([
                    'group_id' => 'The student group changed concurrently. Please retry the update.',
                ]);
            }

            $lockedStudent->name = $validated['name'];
            $lockedStudent->email = $validated['email'];
            $lockedStudent->group_id = $newGroupId;

            if (! empty($validated['password'])) {
                $lockedStudent->password = $validated['password'];
            }

            $lockedStudent->save();
        }, 3);

        return to_route('admin.students.show', $student)
            ->with('status', 'Student account updated.');
    }

    public function destroy(User $student): RedirectResponse
    {
        $this->ensureStudent($student);

        $candidateGroupId = $student->group_id;

        DB::transaction(function () use ($student, $candidateGroupId) {
            $this->lockGroups($candidateGroupId === null ? [] : [$candidateGroupId]);

            $lockedStudent = User::query()->whereKey($student->getKey())->lockForUpdate()->firstOrFail();
            $this->ensureStudent($lockedStudent);

            if ($lockedStudent->group_id !== $candidateGroupId) {
                throw ValidationException::withMessages([
                    'student' => 'The student group changed concurrently. Please retry the deletion.',
                ]);
            }

            if ($lockedStudent->enrollments()->exists()) {
                throw ValidationException::withMessages([
                    'student' => 'This student has exam enrollment snapshots and cannot be deleted.',
                ]);
            }

            $lockedStudent->delete();
        }, 3);

        return to_route('admin.students.index')
            ->with('status', 'Student account deleted.');
    }

    private function ensureStudent(User $student): void
    {
        abort_unless($student->role === 'student', 404);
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
                'group_id' => 'The selected group is no longer available.',
            ]);
        }
    }
}
