<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\Group;
use App\Models\Question;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * EXAM-9: Start a timed attempt.
 */
class ExamAttemptStartTest extends TestCase
{
    use RefreshDatabase;

    private CarbonImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        // Freeze the clock so deadlines are exact.
        $this->now = CarbonImmutable::parse('2030-01-15 10:00:00', config('app.timezone'));
        $this->travelTo($this->now);
    }

    public function test_starting_creates_one_attempt_with_duration_deadline(): void
    {
        [$student, $exam] = $this->enrolledStudent(duration: 30, endsIn: '+2 hours');

        $this->actingAs($student)
            ->post(route('student.exams.start', $exam))
            ->assertRedirect(route('student.exams.attempt', $exam));

        $attempt = Attempt::sole();
        $this->assertTrue($attempt->started_at->equalTo($this->now));
        // start + 30 min is earlier than the exam end, so it wins.
        $this->assertTrue($attempt->deadline_at->equalTo($this->now->addMinutes(30)));
        $this->assertNull($attempt->submitted_at);
    }

    public function test_deadline_is_capped_by_the_exam_end_time(): void
    {
        // 60-minute exam, but the window closes in 20 minutes.
        [$student, $exam] = $this->enrolledStudent(duration: 60, endsIn: '+20 minutes');

        $this->actingAs($student)->post(route('student.exams.start', $exam));

        $this->assertTrue(Attempt::sole()->deadline_at->equalTo($this->now->addMinutes(20)));
    }

    public function test_starting_twice_or_refreshing_keeps_the_same_attempt_and_deadline(): void
    {
        [$student, $exam] = $this->enrolledStudent(duration: 30, endsIn: '+2 hours');

        $this->actingAs($student)->post(route('student.exams.start', $exam));
        $deadline = Attempt::sole()->deadline_at;

        // 10 minutes later the student clicks Start again and refreshes.
        $this->travel(10)->minutes();
        $this->actingAs($student)->post(route('student.exams.start', $exam))
            ->assertRedirect(route('student.exams.attempt', $exam));
        $this->actingAs($student)->get(route('student.exams.attempt', $exam))
            ->assertOk()
            ->assertSee($deadline->toIso8601String(), false)
            ->assertSee('data-seconds-remaining="1200"', false); // 20 minutes left

        $this->assertSame(1, Attempt::count());
        $this->assertTrue(Attempt::sole()->deadline_at->equalTo($deadline));
    }

    public function test_attempt_page_shows_questions_without_the_answer_key(): void
    {
        [$student, $exam] = $this->enrolledStudent(duration: 30, endsIn: '+2 hours');
        Question::factory()->for($exam)->complete()->create(['prompt' => 'Capital of Morocco?']);

        $this->actingAs($student)->post(route('student.exams.start', $exam));

        $this->actingAs($student)->get(route('student.exams.attempt', $exam))
            ->assertOk()
            ->assertSee('Capital of Morocco?')
            ->assertDontSee('is_correct');
    }

    public function test_opening_the_attempt_page_without_starting_redirects_to_my_exams(): void
    {
        [$student, $exam] = $this->enrolledStudent(duration: 30, endsIn: '+2 hours');

        $this->actingAs($student)->get(route('student.exams.attempt', $exam))
            ->assertRedirect(route('student.exams.index'));

        $this->assertSame(0, Attempt::count());
    }

    public function test_after_the_deadline_the_attempt_page_is_closed(): void
    {
        [$student, $exam] = $this->enrolledStudent(duration: 30, endsIn: '+2 hours');
        $this->actingAs($student)->post(route('student.exams.start', $exam));

        $this->travel(31)->minutes();

        $this->actingAs($student)->get(route('student.exams.attempt', $exam))
            ->assertRedirect(route('student.exams.index'));
        $this->actingAs($student)->get(route('student.exams.index'))
            ->assertSee('Attempt finished.')
            ->assertDontSee('Resume exam');
    }

    public function test_my_exams_shows_resume_for_a_running_attempt(): void
    {
        [$student, $exam] = $this->enrolledStudent(duration: 30, endsIn: '+2 hours');
        $this->actingAs($student)->post(route('student.exams.start', $exam));

        $this->actingAs($student)->get(route('student.exams.index'))
            ->assertSee('Resume exam')
            ->assertDontSee('Start exam');
    }

    public function test_student_cannot_start_an_exam_they_are_not_enrolled_in(): void
    {
        [, $exam] = $this->enrolledStudent(duration: 30, endsIn: '+2 hours');
        $outsider = User::factory()->student()->create();

        $this->actingAs($outsider)->post(route('student.exams.start', $exam))->assertForbidden();
        $this->actingAs($outsider)->get(route('student.exams.attempt', $exam))->assertForbidden();
        $this->assertSame(0, Attempt::count());
    }

    public function test_student_cannot_start_before_opening_or_after_closing(): void
    {
        [$student, $upcoming] = $this->enrolledStudent(duration: 30, endsIn: '+3 hours', startsIn: '+1 hour');
        [$student2, $closed] = $this->enrolledStudent(duration: 30, endsIn: '-1 hour', startsIn: '-2 hours');

        $this->actingAs($student)->post(route('student.exams.start', $upcoming))->assertForbidden();
        $this->actingAs($student2)->post(route('student.exams.start', $closed))->assertForbidden();
        $this->assertSame(0, Attempt::count());
    }

    public function test_teacher_and_guest_cannot_start_an_attempt(): void
    {
        [, $exam] = $this->enrolledStudent(duration: 30, endsIn: '+2 hours');

        $this->post(route('student.exams.start', $exam))->assertRedirect(route('login'));
        $this->actingAs($exam->creator)->post(route('student.exams.start', $exam))->assertForbidden();
        $this->assertSame(0, Attempt::count());
    }

    /** @return array{0: User, 1: Exam} */
    private function enrolledStudent(int $duration, string $endsIn, string $startsIn = '-1 hour'): array
    {
        $teacher = User::factory()->teacher()->create();
        $group = Group::factory()->create();
        $student = User::factory()->student($group)->create();

        $exam = Exam::factory()->for($teacher, 'creator')->published()->create([
            'duration_minutes' => $duration,
            'starts_at' => $this->now->modify($startsIn),
            'ends_at' => $this->now->modify($endsIn),
        ]);
        Enrollment::factory()->snapshotFor($exam, $student, $group)->create();

        return [$student, $exam];
    }
}
