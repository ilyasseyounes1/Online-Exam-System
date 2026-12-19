<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\Group;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherExamResultsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_roster_displays_enrolled_students_with_attempt_status_and_scores(): void
    {
        $teacher = User::factory()->teacher()->create();
        $group = Group::factory()->create(['code' => 'ROSTER-A', 'name' => 'Roster Group']);
        $exam = Exam::factory()->for($teacher, 'creator')->published()->create();

        $completed = User::factory()->student($group)->create(['name' => 'Completed Student']);
        $inProgress = User::factory()->student($group)->create(['name' => 'In Progress Student']);
        $notStarted = User::factory()->student($group)->create(['name' => 'Not Started Student']);

        $completedEnrollment = Enrollment::factory()
            ->snapshotFor($exam, $completed, $group)
            ->create();
        $inProgressEnrollment = Enrollment::factory()
            ->snapshotFor($exam, $inProgress, $group)
            ->create();
        Enrollment::factory()->snapshotFor($exam, $notStarted, $group)->create();

        Attempt::create([
            'enrollment_id' => $completedEnrollment->id,
            'started_at' => now()->subHour(),
            'deadline_at' => now()->subMinutes(30),
            'submitted_at' => now()->subMinutes(30),
            'score' => 0,
            'max_score' => 10,
        ]);
        Attempt::create([
            'enrollment_id' => $inProgressEnrollment->id,
            'started_at' => now()->subMinutes(10),
            'deadline_at' => now()->addMinutes(20),
        ]);

        $this->actingAs($teacher)
            ->get(route('teacher.results', $exam))
            ->assertOk()
            ->assertSee('Completed Student')
            ->assertSee('In Progress Student')
            ->assertSee('Not Started Student')
            ->assertSee('Completed')
            ->assertSee('In Progress')
            ->assertSee('Not Started')
            ->assertSee('ROSTER-A - Roster Group')
            ->assertSee('0.00')
            ->assertSee('10.00');
    }

    public function test_student_without_an_attempt_is_absent_when_exam_is_closed(): void
    {
        $teacher = User::factory()->teacher()->create();
        $group = Group::factory()->create(['code' => 'ROSTER-C', 'name' => 'Closed Group']);
        $student = User::factory()->student($group)->create(['name' => 'Absent Student']);
        $exam = Exam::factory()->for($teacher, 'creator')->closed()->create();
        Enrollment::factory()->snapshotFor($exam, $student, $group)->create();

        $this->actingAs($teacher)
            ->get(route('teacher.results', $exam))
            ->assertOk()
            ->assertSee('Absent Student')
            ->assertSee('Absent');
    }

    public function test_roster_displays_the_enrollment_group_snapshot(): void
    {
        $teacher = User::factory()->teacher()->create();
        $enrollmentGroup = Group::factory()->create([
            'code' => 'ORIGINAL-GROUP',
            'name' => 'Original Group',
        ]);
        $currentGroup = Group::factory()->create([
            'code' => 'CURRENT-GROUP',
            'name' => 'Current Group',
        ]);
        $student = User::factory()->student($enrollmentGroup)->create(['name' => 'Moved Student']);
        $exam = Exam::factory()->for($teacher, 'creator')->published()->create();
        Enrollment::factory()->snapshotFor($exam, $student, $enrollmentGroup)->create();
        $student->update(['group_id' => $currentGroup->id]);

        $this->actingAs($teacher)
            ->get(route('teacher.results', $exam))
            ->assertOk()
            ->assertSee('ORIGINAL-GROUP - Original Group')
            ->assertDontSee('CURRENT-GROUP - Current Group');
    }

    public function test_only_exam_owner_and_administrators_can_view_the_roster(): void
    {
        $owner = User::factory()->teacher()->create();
        $otherTeacher = User::factory()->teacher()->create();
        $admin = User::factory()->admin()->create();
        $exam = Exam::factory()->for($owner, 'creator')->published()->create();

        $this->actingAs($owner)
            ->get(route('teacher.results', $exam))
            ->assertOk();

        $this->actingAs($otherTeacher)
            ->get(route('teacher.results', $exam))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('teacher.results', $exam))
            ->assertOk();
    }
}
