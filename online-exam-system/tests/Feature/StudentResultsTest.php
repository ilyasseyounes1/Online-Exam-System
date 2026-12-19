<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\Group;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentResultsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_my_results_shows_pending_until_results_are_released_without_exposing_scores(): void
    {
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->student()->create();
        $group = Group::factory()->create();
        $exam = Exam::factory()->for($teacher, 'creator')->published()->create([
            'title' => 'Unreleased results exam',
            'starts_at' => '2030-01-15 10:30:00',
            'results_published_at' => null,
        ]);
        $enrollment = Enrollment::factory()->snapshotFor($exam, $student, $group)->create();
        $enrollment->attempt()->create([
            'started_at' => '2030-01-15 10:30:00',
            'deadline_at' => '2030-01-15 11:30:00',
            'submitted_at' => '2030-01-15 11:00:00',
            'score' => 8.76,
            'max_score' => 10.25,
        ]);

        $this->actingAs($student)
            ->get(route('student.results'))
            ->assertOk()
            ->assertSee('Unreleased results exam')
            ->assertSee('Jan 15, 2030 10:30 AM')
            ->assertSee('Pending')
            ->assertDontSee('8.76')
            ->assertDontSee('10.25');
    }

    public function test_released_results_show_only_the_students_score_and_absence(): void
    {
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->student()->create();
        $anotherStudent = User::factory()->student()->create();
        $group = Group::factory()->create();

        $gradedExam = Exam::factory()->for($teacher, 'creator')->published()->create([
            'title' => 'Released graded exam',
            'starts_at' => '2030-01-15 10:30:00',
            'results_published_at' => now(),
        ]);
        $gradedEnrollment = Enrollment::factory()
            ->snapshotFor($gradedExam, $student, $group)
            ->create();
        $gradedEnrollment->attempt()->create([
            'started_at' => '2030-01-15 10:30:00',
            'deadline_at' => '2030-01-15 11:30:00',
            'submitted_at' => '2030-01-15 11:00:00',
            'score' => 0,
            'max_score' => 10,
        ]);

        $absentExam = Exam::factory()->for($teacher, 'creator')->published()->create([
            'title' => 'Released absent exam',
            'starts_at' => '2030-01-16 10:30:00',
            'results_published_at' => now(),
        ]);
        Enrollment::factory()->snapshotFor($absentExam, $student, $group)->create();

        $otherStudentExam = Exam::factory()->for($teacher, 'creator')->published()->create([
            'title' => 'Another student exam',
            'results_published_at' => now(),
        ]);
        $otherEnrollment = Enrollment::factory()
            ->snapshotFor($otherStudentExam, $anotherStudent, $group)
            ->create();
        $otherEnrollment->attempt()->create([
            'started_at' => now()->subHour(),
            'deadline_at' => now()->addHour(),
            'submitted_at' => now(),
            'score' => 99,
            'max_score' => 100,
        ]);

        $this->actingAs($student)
            ->get(route('student.results'))
            ->assertOk()
            ->assertSee('Released graded exam')
            ->assertSee('Jan 15, 2030 10:30 AM')
            ->assertSee('Released absent exam')
            ->assertSee('Published')
            ->assertSee('0.00')
            ->assertSee('10.00')
            ->assertSee('Absent')
            ->assertDontSee('Another student exam')
            ->assertDontSee('99.00')
            ->assertDontSee('100.00');
    }

    public function test_only_students_can_access_my_results_and_guests_are_redirected(): void
    {
        $this->get(route('student.results'))
            ->assertRedirect(route('login'));

        $this->actingAs(User::factory()->teacher()->create())
            ->get(route('student.results'))
            ->assertForbidden();

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('student.results'))
            ->assertForbidden();
    }

    public function test_student_without_enrollments_sees_an_empty_results_list(): void
    {
        $this->actingAs(User::factory()->student()->create())
            ->get(route('student.results'))
            ->assertOk()
            ->assertSee('You have no exam results yet.');
    }
}
