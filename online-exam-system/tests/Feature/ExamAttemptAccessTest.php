<?php

namespace Tests\Feature;

use App\Models\Answer;
use App\Models\Attempt;
use App\Models\Choice;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\Group;
use App\Models\Question;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * EXAM-28: Attempt access and refresh.
 *
 * The basic cases are in ExamAttemptStartTest, ExamPageTimerTest and
 * ExamAnswersTest. This file covers what is left:
 *   - who may open, start or save (admin, other students, removed enrollment)
 *   - a refresh, a new login or a second Start never changes the deadline
 *   - the deadline boundary (1 second before / exactly at)
 *   - teacher edits after the start do not move a running deadline
 *   - the database itself refuses a second attempt
 */
class ExamAttemptAccessTest extends TestCase
{
    use RefreshDatabase;

    private CarbonImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->now = CarbonImmutable::parse('2030-01-15 10:00:00', config('app.timezone'));
        $this->travelTo($this->now);
    }

    // ── Access ─────────────────────────────────────────────

    public function test_admin_cannot_open_start_or_save_a_student_attempt(): void
    {
        [, $exam, $question] = $this->startedAttempt();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('student.exams.start', $exam))->assertForbidden();
        $this->actingAs($admin)->get(route('student.exams.attempt', $exam))->assertForbidden();
        $this->actingAs($admin)
            ->putJson(route('student.exams.answers.save', [$exam, $question]), ['choice_ids' => []])
            ->assertForbidden();
    }

    public function test_guest_cannot_save_answers(): void
    {
        [, $exam, $question] = $this->startedAttempt();
        $this->logOut(); // the setup logged the student in

        $this->putJson(route('student.exams.answers.save', [$exam, $question]), ['choice_ids' => []])
            ->assertUnauthorized();
    }

    public function test_a_student_only_ever_sees_their_own_attempt(): void
    {
        [$alice, $exam] = $this->startedAttempt();

        // Bob starts 10 minutes later: he gets his own attempt and his own deadline.
        $this->travel(10)->minutes();
        $bob = $this->enrol($exam);
        $this->actingAs($bob)->post(route('student.exams.start', $exam))->assertRedirect();

        $this->assertSame(2, Attempt::count());
        $this->assertSame(1800, (int) $this->now->diffInSeconds($this->attemptOf($alice)->deadline_at));
        $this->assertSame(1800, (int) $this->now->addMinutes(10)->diffInSeconds($this->attemptOf($bob)->deadline_at));

        $this->actingAs($alice)->get(route('student.exams.attempt', $exam))
            ->assertSee('data-seconds-remaining="1200"', false); // 20 min left for Alice
        $this->actingAs($bob)->get(route('student.exams.attempt', $exam))
            ->assertSee('data-seconds-remaining="1800"', false); // 30 min left for Bob
    }

    public function test_student_removed_from_the_exam_loses_access_to_the_attempt(): void
    {
        [$student, $exam, $question] = $this->startedAttempt();

        $student->enrollments()->where('exam_id', $exam->id)->delete();

        $this->actingAs($student)->get(route('student.exams.attempt', $exam))->assertForbidden();
        $this->actingAs($student)->post(route('student.exams.start', $exam))->assertForbidden();
        $this->actingAs($student)
            ->putJson(route('student.exams.answers.save', [$exam, $question]), ['choice_ids' => []])
            ->assertForbidden();
        $this->assertSame(0, Attempt::count()); // removed with the enrollment (cascade)
    }

    public function test_starting_is_rate_limited(): void
    {
        [$student, $exam] = $this->startedAttempt(); // that was request 1

        for ($i = 2; $i <= 10; $i++) {
            $this->actingAs($student)->post(route('student.exams.start', $exam))->assertRedirect();
        }

        $this->actingAs($student)->post(route('student.exams.start', $exam))->assertStatus(429);
        $this->assertSame(1, Attempt::count());
    }

    // ── Refresh / resume ───────────────────────────────────

    public function test_logging_out_and_back_in_resumes_the_same_attempt(): void
    {
        [$student, $exam, $question] = $this->startedAttempt();
        $deadline = $this->attemptOf($student)->deadline_at;
        $this->actingAs($student)->putJson(
            route('student.exams.answers.save', [$exam, $question]),
            ['choice_ids' => [$question->choices[1]->id]],
        )->assertOk();

        $this->travel(5)->minutes();
        $this->post(route('logout'));
        $this->logOut();

        $html = $this->actingAs($student)->get(route('student.exams.attempt', $exam))
            ->assertOk()
            ->assertSee('data-seconds-remaining="1500"', false)
            ->getContent();
        $this->assertChecked($html, $question->choices[1]->id);

        $this->assertTrue($deadline->equalTo($this->attemptOf($student)->deadline_at));
    }

    public function test_pressing_start_again_after_time_is_up_does_not_give_a_new_attempt(): void
    {
        [$student, $exam] = $this->startedAttempt();
        $this->travel(31)->minutes(); // past the 30 min deadline, exam still open

        $this->actingAs($student)->post(route('student.exams.start', $exam))
            ->assertRedirect(route('student.exams.attempt', $exam));

        $this->actingAs($student)->get(route('student.exams.attempt', $exam))
            ->assertRedirect(route('student.exams.index'))
            ->assertSessionHas('status', 'Time is up for "'.$exam->title.'".');

        $this->assertSame(1, Attempt::count());

        $this->actingAs($student)->get(route('student.exams.index'))
            ->assertSee('Attempt finished.')
            ->assertDontSee('Resume');
    }

    public function test_deadline_boundary_one_second_before_and_exactly_at(): void
    {
        [$student, $exam, $question] = $this->startedAttempt();
        $save = fn () => $this->actingAs($student)->putJson(
            route('student.exams.answers.save', [$exam, $question]),
            ['choice_ids' => [$question->choices[0]->id]],
        );

        $this->travelTo($this->now->addMinutes(30)->subSecond());
        $this->actingAs($student)->get(route('student.exams.attempt', $exam))
            ->assertOk()
            ->assertSee('>00:01<', false);
        $save()->assertOk();

        $this->travelTo($this->now->addMinutes(30));
        $this->actingAs($student)->get(route('student.exams.attempt', $exam))
            ->assertRedirect(route('student.exams.index'));
        $save()->assertStatus(409);
    }

    public function test_teacher_changes_after_the_start_do_not_move_the_running_deadline(): void
    {
        [$student, $exam] = $this->startedAttempt();
        $deadline = $this->attemptOf($student)->deadline_at;

        $exam->update(['duration_minutes' => 90, 'ends_at' => $this->now->addMinutes(15)]);
        $this->travel(5)->minutes();

        $this->actingAs($student)->get(route('student.exams.attempt', $exam))
            ->assertOk()
            ->assertSee('data-seconds-remaining="1500"', false);
        $this->assertTrue($deadline->equalTo($this->attemptOf($student)->fresh()->deadline_at));
    }

    public function test_refresh_keeps_timer_and_answers_together(): void
    {
        [$student, $exam, $question] = $this->startedAttempt();
        $rabat = $question->choices[1];

        $this->travel(7)->minutes();
        $this->actingAs($student)->putJson(
            route('student.exams.answers.save', [$exam, $question]),
            ['choice_ids' => [$rabat->id]],
        )->assertOk();

        for ($i = 0; $i < 3; $i++) {
            $html = $this->actingAs($student)->get(route('student.exams.attempt', $exam))
                ->assertOk()
                ->assertSee('data-seconds-remaining="1380"', false)
                ->assertSee('>23:00<', false)
                ->getContent();
            $this->assertChecked($html, $rabat->id);
        }

        $this->assertSame(1, Attempt::count());
        $this->assertSame(1, Answer::count());
    }

    // ── Database safety net ────────────────────────────────

    public function test_database_refuses_a_second_attempt_for_the_same_enrollment(): void
    {
        [$student] = $this->startedAttempt();
        $enrollment = $student->enrollments()->first();

        $this->expectException(QueryException::class);

        Attempt::create([
            'enrollment_id' => $enrollment->id,
            'started_at' => $this->now,
            'deadline_at' => $this->now->addHour(),
        ]);
    }

    // ── Helpers ────────────────────────────────────────────

    /** @return array{0: User, 1: Exam, 2: Question} */
    private function startedAttempt(): array
    {
        $exam = Exam::factory()->for(User::factory()->teacher()->create(), 'creator')->published()->create([
            'title' => 'Networks',
            'duration_minutes' => 30,
            'starts_at' => $this->now->subHour(),
            'ends_at' => $this->now->addHours(2),
        ]);

        $question = Question::factory()->for($exam)->create(['prompt' => 'Capital of Morocco?', 'position' => 1]);
        Choice::factory()->for($question)->create(['text' => 'Casablanca', 'position' => 1]);
        Choice::factory()->for($question)->correct()->create(['text' => 'Rabat', 'position' => 2]);

        $student = $this->enrol($exam);
        $this->actingAs($student)->post(route('student.exams.start', $exam))->assertRedirect();

        return [$student, $exam, $question->load(['choices' => fn ($q) => $q->orderBy('position')])];
    }

    private function enrol(Exam $exam): User
    {
        $group = Group::factory()->create();
        $student = User::factory()->student($group)->create();
        Enrollment::factory()->snapshotFor($exam, $student, $group)->create();

        return $student;
    }

    // The input with this choice id is rendered with "checked".
    // A regex, so any line ending (\n on Linux, \r\n on Windows) matches.
    private function assertChecked(string $html, int $choiceId): void
    {
        $this->assertMatchesRegularExpression('/value="'.$choiceId.'"\s+checked/', $html);
    }

    // Forget the logged-in user, as a new browser session would.
    private function logOut(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
    }

    private function attemptOf(User $student): Attempt
    {
        return $student->enrollments()->firstOrFail()->attempt;
    }
}
