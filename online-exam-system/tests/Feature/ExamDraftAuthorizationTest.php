<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

use Illuminate\Support\Facades\Route;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
class ExamDraftAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_teacher_can_open_and_update_their_draft(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $exam = Exam::create([
            'creator_id' => $teacher->id,
            'title' => 'Original draft',
        ]);

        $this->actingAs($teacher)
            ->get(route('teacher.edit', $exam))
            ->assertOk();

        $this->actingAs($teacher)
            ->put(route('teacher.update', $exam), [
                'title' => 'Updated draft',
            ])
            ->assertRedirect(route('teacher.index'));

        $this->assertDatabaseHas('exams', [
            'id' => $exam->id,
            'creator_id' => $teacher->id,
            'title' => 'Updated draft',
            'status' => 'draft',
        ]);
    }

    public function test_other_teachers_and_students_cannot_read_or_mutate_a_draft(): void
    {
        $owner = User::factory()->create(['role' => 'teacher']);
        $otherTeacher = User::factory()->create(['role' => 'teacher']);
        $student = User::factory()->create(['role' => 'student']);
        $exam = Exam::create([
            'creator_id' => $owner->id,
            'title' => 'Owner draft',
        ]);

        foreach ([$otherTeacher, $student] as $user) {
            $this->actingAs($user)
                ->get(route('teacher.edit', $exam))
                ->assertForbidden();

            $this->actingAs($user)
                ->put(route('teacher.update', $exam), ['title' => 'Hijacked draft'])
                ->assertForbidden();

            $this->actingAs($user)
                ->delete(route('teacher.destroy', $exam))
                ->assertForbidden();

            $this->actingAs($user)
                ->patch(route('teacher.publish', $exam))
                ->assertForbidden();
        }

        $this->assertDatabaseHas('exams', [
            'id' => $exam->id,
            'creator_id' => $owner->id,
            'title' => 'Owner draft',
            'status' => 'draft',
        ]);
    }

    public function test_published_exam_is_locked_until_owner_unpublishes_it(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $exam = Exam::create([
            'creator_id' => $teacher->id,
            'title' => 'Published exam',
            'status' => 'live',
        ]);

        $this->actingAs($teacher)
            ->get(route('teacher.edit', $exam))
            ->assertForbidden();

        $this->actingAs($teacher)
            ->put(route('teacher.update', $exam), ['title' => 'Changed after publication'])
            ->assertForbidden();

        $this->actingAs($teacher)
            ->delete(route('teacher.destroy', $exam))
            ->assertForbidden();

        $this->actingAs($teacher)
            ->patch(route('teacher.publish', $exam))
            ->assertRedirect(route('teacher.index'));

        $this->assertDatabaseHas('exams', [
            'id' => $exam->id,
            'title' => 'Published exam',
            'status' => 'draft',
        ]);

        $this->actingAs($teacher)
            ->get(route('teacher.index'))
            ->assertOk()
            ->assertSee('Edit')
            ->assertSee('Publish')
            ->assertDontSee('Unpublish');

        $this->actingAs($teacher)
            ->put(route('teacher.update', $exam), ['title' => 'Updated after unpublishing'])
            ->assertRedirect(route('teacher.index'));

        $this->assertDatabaseHas('exams', [
            'id' => $exam->id,
            'title' => 'Updated after unpublishing',
            'status' => 'draft',
        ]);
    }

    public function test_published_exam_register_shows_unpublish_without_edit_actions(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        Exam::create([
            'creator_id' => $teacher->id,
            'title' => 'Published exam',
            'status' => 'live',
        ]);

        $this->actingAs($teacher)
            ->get(route('teacher.index'))
            ->assertOk()
            ->assertSee('Unpublish')
            ->assertDontSee('Published and locked')
            ->assertDontSee('Edit')
            ->assertDontSee('use Illuminate\\Database\\Eloquent');
    }

    public function test_teacher_can_save_an_incomplete_title_only_draft(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);

        $this->actingAs($teacher)
            ->post(route('teacher.store'), ['title' => 'Title-only draft'])
            ->assertRedirect(route('teacher.index'));

        $exam = Exam::where('title', 'Title-only draft')->firstOrFail();

        $this->assertSame('draft', $exam->status);
        $this->assertSame([], $exam->groups()->pluck('groups.id')->all());
        $this->assertNull($exam->starts_at);
        $this->assertNull($exam->ends_at);
    }

    public function test_invalid_group_ids_and_schedule_formats_return_errors(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);

        $this->actingAs($teacher)
            ->from(route('teacher.create'))
            ->post(route('teacher.store'), [
                'title' => 'Invalid schedule draft',
                'groups' => [99999],
                'starts_at' => 'not-a-datetime',
                'ends_at' => 'also-not-a-datetime',
            ])
            ->assertRedirect(route('teacher.create'))
            ->assertSessionHasErrors(['groups.0', 'starts_at', 'ends_at']);

        $this->assertDatabaseMissing('exams', ['title' => 'Invalid schedule draft']);
    }

    public function test_valid_end_time_is_allowed_without_a_start_time(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);

        $this->actingAs($teacher)
            ->post(route('teacher.store'), [
                'title' => 'Partial schedule draft',
                'ends_at' => '2026-12-10T11:00',
            ])
            ->assertRedirect(route('teacher.index'));

        $exam = Exam::where('title', 'Partial schedule draft')->firstOrFail();
        $this->assertNull($exam->starts_at);
        $this->assertSame('2026-12-10 11:00', $exam->ends_at->format('Y-m-d H:i'));
    }

    public function test_student_cannot_create_an_exam(): void
    {
        $student = User::factory()->create(['role' => 'student']);

        $this->actingAs($student)
            ->get(route('teacher.create'))
            ->assertForbidden();

        $this->actingAs($student)
            ->post(route('teacher.store'), ['title' => 'Student draft'])
            ->assertForbidden();

        $this->assertDatabaseMissing('exams', ['title' => 'Student draft']);
    }
}
