<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExamPublicationAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_can_publish_another_teachers_valid_exam(): void
    {
        $admin = User::factory()->admin()->create();
        $owner = User::factory()->teacher()->create();
        $exam = Exam::factory()->for($owner, 'creator')->ready()->create();

        $this->actingAs($admin)
            ->patch(route('teacher.publish', $exam))
            ->assertRedirect(route('admin.index'));

        $this->assertDatabaseHas('exams', [
            'id' => $exam->id,
            'creator_id' => $owner->id,
            'status' => 'open',
        ]);
        $this->assertNotNull($exam->fresh()->published_at);
    }

    public function test_administrator_cannot_bypass_readiness_validation(): void
    {
        $admin = User::factory()->admin()->create();
        $owner = User::factory()->teacher()->create();
        $exam = Exam::factory()
            ->for($owner, 'creator')
            ->ready()
            ->create(['duration_minutes' => null]);

        $this->actingAs($admin)
            ->from(route('teacher.index'))
            ->patch(route('teacher.publish', $exam))
            ->assertRedirect(route('teacher.index'))
            ->assertSessionHasErrors('duration_minutes');

        $this->assertDatabaseHas('exams', [
            'id' => $exam->id,
            'status' => 'draft',
            'published_at' => null,
        ]);
        $this->assertDatabaseMissing('enrollments', ['exam_id' => $exam->id]);
    }

    public function test_non_owner_teacher_cannot_publish_even_an_incomplete_exam(): void
    {
        $owner = User::factory()->teacher()->create();
        $otherTeacher = User::factory()->teacher()->create();
        $exam = Exam::factory()->for($owner, 'creator')->create();

        $this->actingAs($otherTeacher)
            ->patch(route('teacher.publish', $exam))
            ->assertForbidden();

        $this->assertDatabaseHas('exams', [
            'id' => $exam->id,
            'status' => 'draft',
            'published_at' => null,
        ]);
        $this->assertDatabaseMissing('enrollments', ['exam_id' => $exam->id]);
    }

    public function test_student_cannot_publish_an_exam(): void
    {
        $owner = User::factory()->teacher()->create();
        $student = User::factory()->student()->create();
        $exam = Exam::factory()->for($owner, 'creator')->ready()->create();

        $this->actingAs($student)
            ->patch(route('teacher.publish', $exam))
            ->assertForbidden();

        $this->assertDatabaseHas('exams', [
            'id' => $exam->id,
            'status' => 'draft',
            'published_at' => null,
        ]);
        $this->assertDatabaseMissing('enrollments', ['exam_id' => $exam->id]);
    }

    public function test_guest_is_redirected_from_the_publication_action(): void
    {
        $owner = User::factory()->teacher()->create();
        $exam = Exam::factory()->for($owner, 'creator')->ready()->create();

        $this->patch(route('teacher.publish', $exam))
            ->assertRedirect(route('login'));

        $this->assertDatabaseHas('exams', [
            'id' => $exam->id,
            'status' => 'draft',
            'published_at' => null,
        ]);
        $this->assertSame(0, Enrollment::query()->where('exam_id', $exam->id)->count());
    }
}
