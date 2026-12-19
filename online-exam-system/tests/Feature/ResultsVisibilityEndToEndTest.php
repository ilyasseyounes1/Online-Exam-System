<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\Group;
use App\Models\Question;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResultsVisibilityEndToEndTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2030-01-15 12:00:00', config('app.timezone')));
    }

    public function test_results_stay_pending_until_release_then_show_grades_and_absence(): void
    {
        $teacher = User::factory()->teacher()->create();
        $completedStudent = User::factory()->student()->create(['name' => 'Completed student']);
        $expiredStudent = User::factory()->student()->create(['name' => 'Expired student']);
        $absentStudent = User::factory()->student()->create(['name' => 'Absent student']);
        $group = Group::factory()->create();

        $exam = Exam::factory()->for($teacher, 'creator')->published()->create([
            'title' => 'End-to-end results exam',
            'status' => 'closed',
            'starts_at' => now()->subHours(2),
            'ends_at' => now()->subHour(),
        ]);
        $exam->groups()->attach($group);

        $completedEnrollment = Enrollment::factory()
            ->snapshotFor($exam, $completedStudent, $group)
            ->create();
        $expiredEnrollment = Enrollment::factory()
            ->snapshotFor($exam, $expiredStudent, $group)
            ->create();
        Enrollment::factory()->snapshotFor($exam, $absentStudent, $group)->create();

        $question = Question::factory()->for($exam)->multiple()->create([
            'prompt' => 'End-to-end grading question',
            'points' => 7,
        ]);
        $correctChoice = $question->choices()->create([
            'text' => 'Correct answer A',
            'is_correct' => true,
            'position' => 1,
        ]);
        $question->choices()->create([
            'text' => 'Correct answer B',
            'is_correct' => true,
            'position' => 2,
        ]);
        $incorrectChoice = $question->choices()->create([
            'text' => 'Incorrect answer',
            'is_correct' => false,
            'position' => 3,
        ]);

        $completedAttempt = $completedEnrollment->attempt()->create([
            'started_at' => now()->subHour(),
            'deadline_at' => now()->addMinutes(15),
        ]);
        $completedAttempt->answers()->create([
            'question_id' => $question->id,
            'choice_ids' => [$correctChoice->id],
        ]);

        $expiredAttempt = $expiredEnrollment->attempt()->create([
            'started_at' => now()->subHour(),
            'deadline_at' => now()->subMinute(),
        ]);
        $expiredAttempt->answers()->create([
            'question_id' => $question->id,
            'choice_ids' => [$incorrectChoice->id],
        ]);

        $this->actingAs($completedStudent)
            ->post(route('student.exams.submit', $exam))
            ->assertRedirect(route('student.exams.index'))
            ->assertSessionHas('status', 'Exam submitted. Results pending.');
        $this->assertSame('3.50', $completedAttempt->fresh()->score);

        $this->actingAs($completedStudent)
            ->get(route('student.results'))
            ->assertOk()
            ->assertSee('End-to-end results exam')
            ->assertSee('Pending')
            ->assertDontSee('3.50');
        $this->actingAs($expiredStudent)
            ->get(route('student.results'))
            ->assertOk()
            ->assertSee('Pending')
            ->assertDontSee('0.00');
        $this->actingAs($absentStudent)
            ->get(route('student.results'))
            ->assertOk()
            ->assertSee('Pending');

        $resultsUrl = route('teacher.results', $exam);
        $publishUrl = route('teacher.results.publish', $exam);
        $this->actingAs($teacher)
            ->from($resultsUrl)
            ->patch($publishUrl)
            ->assertRedirect($resultsUrl)
            ->assertSessionHasErrors('results');
        $this->assertNull($exam->fresh()->results_published_at);

        $this->actingAs($expiredStudent)
            ->postJson(route('student.exams.expire', $exam))
            ->assertOk()
            ->assertJsonMissingPath('score')
            ->assertJsonMissingPath('max_score');
        $this->assertSame('0.00', $expiredAttempt->fresh()->score);
        $this->assertSame('7.00', $expiredAttempt->fresh()->max_score);

        $this->actingAs($teacher)
            ->patch($publishUrl)
            ->assertRedirect($resultsUrl);
        $this->assertNotNull($exam->fresh()->results_published_at);

        $this->actingAs($teacher)
            ->get($resultsUrl)
            ->assertOk()
            ->assertSee('Completed')
            ->assertSee('Absent')
            ->assertSee('3.50')
            ->assertSee('0.00');

        $this->actingAs($completedStudent)
            ->get(route('student.results'))
            ->assertOk()
            ->assertSee('Published')
            ->assertSee('3.50')
            ->assertDontSee('0.00');
        $this->actingAs($expiredStudent)
            ->get(route('student.results'))
            ->assertOk()
            ->assertSee('Published')
            ->assertSee('0.00')
            ->assertDontSee('3.50');
        $this->actingAs($absentStudent)
            ->get(route('student.results'))
            ->assertOk()
            ->assertSee('Absent')
            ->assertDontSee('3.50')
            ->assertDontSee('0.00');
    }

    public function test_unrelated_student_and_teacher_cannot_access_another_students_or_exams_results(): void
    {
        $owner = User::factory()->teacher()->create();
        $otherTeacher = User::factory()->teacher()->create();
        $student = User::factory()->student()->create();
        $unrelatedStudent = User::factory()->student()->create();
        $group = Group::factory()->create();
        $exam = Exam::factory()->for($owner, 'creator')->published()->create([
            'title' => 'Private results exam',
            'results_published_at' => now(),
        ]);
        $enrollment = Enrollment::factory()->snapshotFor($exam, $student, $group)->create();
        $attempt = $enrollment->attempt()->create([
            'started_at' => now()->subHour(),
            'deadline_at' => now()->subMinute(),
            'submitted_at' => now()->subMinute(),
            'score' => 6,
            'max_score' => 7,
        ]);

        $this->actingAs($unrelatedStudent)
            ->get(route('student.exams.attempt', $exam))
            ->assertForbidden();
        $this->actingAs($unrelatedStudent)
            ->get(route('student.results'))
            ->assertOk()
            ->assertDontSee('Private results exam')
            ->assertDontSee((string) $attempt->score);

        $this->actingAs($otherTeacher)
            ->get(route('teacher.results', $exam))
            ->assertForbidden();
        $this->actingAs($otherTeacher)
            ->patch(route('teacher.results.publish', $exam))
            ->assertForbidden();
    }
}
