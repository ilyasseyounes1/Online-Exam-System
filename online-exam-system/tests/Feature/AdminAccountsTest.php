<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\Group;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminAccountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_browse_student_and_teacher_accounts(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $student = User::factory()->create([
            'name' => 'Student Account',
            'email' => 'student@example.test',
            'role' => 'student',
        ]);
        $teacher = User::factory()->create([
            'name' => 'Teacher Account',
            'email' => 'teacher@example.test',
            'role' => 'teacher',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.students.index'))
            ->assertOk()
            ->assertSee('Student Account')
            ->assertDontSee('Teacher Account');

        $this->actingAs($admin)
            ->get(route('admin.teachers.index'))
            ->assertOk()
            ->assertSee('Teacher Account')
            ->assertDontSee('Student Account');

        $this->actingAs($admin)
            ->get(route('admin.students.create'))
            ->assertOk()
            ->assertSee('Create student');

        $this->actingAs($admin)
            ->get(route('admin.students.show', $student))
            ->assertOk()
            ->assertSee('Student Account');

        $this->actingAs($admin)
            ->get(route('admin.students.edit', $student))
            ->assertOk()
            ->assertSee('Edit student');

        $this->actingAs($admin)
            ->get(route('admin.teachers.create'))
            ->assertOk()
            ->assertSee('Create teacher');

        $this->actingAs($admin)
            ->get(route('admin.teachers.show', $teacher))
            ->assertOk()
            ->assertSee('Teacher Account');

        $this->actingAs($admin)
            ->get(route('admin.teachers.edit', $teacher))
            ->assertOk()
            ->assertSee('Edit teacher');
    }

    public function test_account_lists_are_paginated(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        foreach (range(1, 16) as $number) {
            User::factory()->create([
                'name' => sprintf('Student %02d', $number),
                'email' => sprintf('student%02d@example.test', $number),
                'role' => 'student',
            ]);
        }

        $this->actingAs($admin)
            ->get(route('admin.students.index'))
            ->assertOk()
            ->assertSee('Student 01')
            ->assertDontSee('Student 16')
            ->assertSee('page=2', false);
    }

    public function test_admin_can_create_and_update_both_account_types(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.students.store'), [
                'name' => 'New Student',
                'email' => 'new-student@example.test',
                'password' => 'StudentPass123!',
                'password_confirmation' => 'StudentPass123!',
                'role' => 'admin',
            ])
            ->assertRedirect(route('admin.students.index'));

        $student = User::where('email', 'new-student@example.test')->firstOrFail();
        $this->assertSame('student', $student->role);
        $this->assertTrue(Hash::check('StudentPass123!', $student->password));

        $originalPassword = $student->password;
        $this->actingAs($admin)
            ->put(route('admin.students.update', $student), [
                'name' => 'Updated Student',
                'email' => $student->email,
                'password' => '',
                'password_confirmation' => '',
                'role' => 'teacher',
            ])
            ->assertRedirect(route('admin.students.show', $student));

        $student->refresh();
        $this->assertSame('Updated Student', $student->name);
        $this->assertSame('student', $student->role);
        $this->assertSame($originalPassword, $student->password);

        $this->actingAs($admin)
            ->post(route('admin.teachers.store'), [
                'name' => 'New Teacher',
                'email' => 'new-teacher@example.test',
                'password' => 'TeacherPass123!',
                'password_confirmation' => 'TeacherPass123!',
            ])
            ->assertRedirect(route('admin.teachers.index'));

        $teacher = User::where('email', 'new-teacher@example.test')->firstOrFail();
        $this->assertSame('teacher', $teacher->role);
        $this->assertTrue(Hash::check('TeacherPass123!', $teacher->password));

        $this->actingAs($admin)
            ->put(route('admin.teachers.update', $teacher), [
                'name' => 'Updated Teacher',
                'email' => 'updated-teacher@example.test',
                'password' => 'UpdatedPass123!',
                'password_confirmation' => 'UpdatedPass123!',
            ])
            ->assertRedirect(route('admin.teachers.show', $teacher));

        $teacher->refresh();
        $this->assertSame('Updated Teacher', $teacher->name);
        $this->assertSame('teacher', $teacher->role);
        $this->assertTrue(Hash::check('UpdatedPass123!', $teacher->password));
    }

    public function test_email_must_be_unique_on_create_and_update(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $existing = User::factory()->create(['email' => 'taken@example.test']);
        $student = User::factory()->create(['role' => 'student']);

        $this->actingAs($admin)
            ->from(route('admin.teachers.create'))
            ->post(route('admin.teachers.store'), [
                'name' => 'New Teacher',
                'email' => $existing->email,
                'password' => 'TeacherPass123!',
                'password_confirmation' => 'TeacherPass123!',
            ])
            ->assertRedirect(route('admin.teachers.create'))
            ->assertSessionHasErrors('email');

        $this->actingAs($admin)
            ->from(route('admin.students.edit', $student))
            ->put(route('admin.students.update', $student), [
                'name' => $student->name,
                'email' => $existing->email,
                'password' => '',
                'password_confirmation' => '',
            ])
            ->assertRedirect(route('admin.students.edit', $student))
            ->assertSessionHasErrors('email');
    }

    public function test_admin_can_reassign_student_without_changing_exam_group_assignments(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $teacher = User::factory()->create(['role' => 'teacher']);
        $currentGroup = Group::create(['code' => 'G-A', 'name' => 'Group A']);
        $nextGroup = Group::create(['code' => 'G-B', 'name' => 'Group B']);
        $student = User::factory()->create([
            'role' => 'student',
            'group_id' => $currentGroup->id,
        ]);
        $exam = Exam::create([
            'creator_id' => $teacher->id,
            'title' => 'Group A exam',
        ]);
        $exam->groups()->attach($currentGroup);

        $this->actingAs($admin)
            ->get(route('admin.students.edit', $student))
            ->assertOk()
            ->assertSee('G-A - Group A')
            ->assertSee('G-B - Group B');

        $this->actingAs($admin)
            ->put(route('admin.students.update', $student), [
                'name' => $student->name,
                'email' => $student->email,
                'password' => '',
                'password_confirmation' => '',
                'group_id' => $nextGroup->id,
            ])
            ->assertRedirect(route('admin.students.show', $student));

        $this->assertSame($nextGroup->id, $student->fresh()->group_id);
        $this->assertSame([$currentGroup->id], $exam->fresh()->groups()->pluck('groups.id')->all());

        $this->actingAs($admin)
            ->get(route('admin.students.show', $student))
            ->assertOk()
            ->assertSee('G-B - Group B');
    }

    public function test_student_group_assignment_rejects_nonexistent_group(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $group = Group::create(['code' => 'G-A', 'name' => 'Group A']);
        $student = User::factory()->create([
            'role' => 'student',
            'group_id' => $group->id,
        ]);

        $this->actingAs($admin)
            ->from(route('admin.students.edit', $student))
            ->put(route('admin.students.update', $student), [
                'name' => $student->name,
                'email' => $student->email,
                'password' => '',
                'password_confirmation' => '',
                'group_id' => 99999,
            ])
            ->assertRedirect(route('admin.students.edit', $student))
            ->assertSessionHasErrors('group_id');

        $this->assertSame($group->id, $student->fresh()->group_id);
    }

    public function test_admin_can_delete_accounts_and_teacher_exams_are_cascade_deleted(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $student = User::factory()->create(['role' => 'student']);
        $teacher = User::factory()->create(['role' => 'teacher']);
        $exam = Exam::create([
            'creator_id' => $teacher->id,
            'title' => 'Teacher exam',
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.students.destroy', $student))
            ->assertRedirect(route('admin.students.index'));

        $this->actingAs($admin)
            ->delete(route('admin.teachers.destroy', $teacher))
            ->assertRedirect(route('admin.teachers.index'));

        $this->assertDatabaseMissing('users', ['id' => $student->id]);
        $this->assertDatabaseMissing('users', ['id' => $teacher->id]);
        $this->assertDatabaseMissing('exams', ['id' => $exam->id]);
    }

    public function test_teacher_and_student_cannot_access_admin_account_resources(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $teacher = User::factory()->create(['role' => 'teacher']);

        foreach ([$student, $teacher] as $user) {
            $studentAccount = User::factory()->create(['role' => 'student']);
            $teacherAccount = User::factory()->create(['role' => 'teacher']);
            $this->actingAs($user);

            foreach ([
                ['get', route('admin.students.index')],
                ['get', route('admin.students.create')],
                ['post', route('admin.students.store')],
                ['get', route('admin.students.show', $studentAccount)],
                ['get', route('admin.students.edit', $studentAccount)],
                ['put', route('admin.students.update', $studentAccount)],
                ['delete', route('admin.students.destroy', $studentAccount)],
                ['get', route('admin.teachers.index')],
                ['get', route('admin.teachers.create')],
                ['post', route('admin.teachers.store')],
                ['get', route('admin.teachers.show', $teacherAccount)],
                ['get', route('admin.teachers.edit', $teacherAccount)],
                ['put', route('admin.teachers.update', $teacherAccount)],
                ['delete', route('admin.teachers.destroy', $teacherAccount)],
            ] as [$method, $url]) {
                $this->call($method, $url)->assertForbidden();
            }
        }
    }

    public function test_account_resource_routes_only_expose_expected_actions(): void
    {
        $routes = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->getName() ?? '', 'admin.students.')
                || str_starts_with($route->getName() ?? '', 'admin.teachers.'));

        $resource = fn (string $name) => array_map(
            fn (string $action) => "admin.{$name}.{$action}",
            ['index', 'create', 'store', 'show', 'edit', 'update', 'destroy'],
        );

        $expected = [
            ...$resource('students'),
            ...$resource('teachers'),
            // EXAM-16: CSV import of students.
            'admin.students.import',
            'admin.students.import.store',
            'admin.students.import.template',
        ];

        $this->assertEqualsCanonicalizing($expected, $routes->map->getName()->values()->all());
    }
}
