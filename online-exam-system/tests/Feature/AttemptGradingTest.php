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
use App\Services\AttemptFinalizer;
use App\Services\ExamGrader;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class AttemptGradingTest extends TestCase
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

    public function test_manual_submission_persists_five_out_of_ten_when_last_answer_is_blank(): void
    {
        [$teacher, $exam, $group] = $this->publishedExam();
        $student = User::factory()->student($group)->create();
        $attempt = $this->attemptFor($exam, $student, $group, $this->now->addHour());

        [$first, $firstChoices] = $this->question($exam, 2, 'single', ['wrong' => false, 'right' => true]);
        [$second, $secondChoices] = $this->question($exam, 3, 'single', ['right' => true, 'wrong' => false]);
        $this->question($exam, 5, 'multiple', ['right A' => true, 'wrong' => false, 'right B' => true]);

        $this->saveAnswer($attempt, $first, [$firstChoices['right']->id]);
        $this->saveAnswer($attempt, $second, [$secondChoices['right']->id]);

        $this->actingAs($student)
            ->post(route('student.exams.submit', $exam))
            ->assertRedirect(route('student.exams.index'))
            ->assertSessionHas('status', 'Exam submitted. Results pending.');

        $this->assertDatabaseHas('attempts', [
            'id' => $attempt->id,
            'score' => 5,
            'max_score' => 10,
        ]);
        $this->assertNotNull($attempt->fresh()->submitted_at);
        $this->assertSame('5.00', $attempt->fresh()->score);
        $this->assertSame('10.00', $attempt->fresh()->max_score);
    }

    public function test_multiple_answer_formula_awards_partial_credit_and_penalizes_wrong_selections(): void
    {
        [$teacher, $exam] = $this->publishedExam();
        $group = Group::factory()->create();
        $student = User::factory()->student($group)->create();
        $attempt = $this->attemptFor($exam, $student, $group, $this->now->addHour());
        [$question, $choices] = $this->question($exam, 4, 'multiple', [
            'correct A' => true,
            'incorrect' => false,
            'correct C' => true,
        ]);
        $grader = app(ExamGrader::class);

        $answer = $this->saveAnswer($attempt, $question, [$choices['correct A']->id]);
        $this->assertSame('2.00', $grader->grade($attempt)['score']);

        $answer->update(['choice_ids' => [$choices['correct A']->id, $choices['incorrect']->id]]);
        $this->assertSame('0.00', $grader->grade($attempt)['score']);

        $answer->update([
            'choice_ids' => [
                $choices['correct A']->id,
                $choices['correct C']->id,
                $choices['incorrect']->id,
            ],
        ]);
        $this->assertSame('2.00', $grader->grade($attempt)['score']);

        $answer->update(['choice_ids' => [$choices['incorrect']->id]]);
        $this->assertSame('0.00', $grader->grade($attempt)['score']);
    }

    public function test_total_score_rounds_to_two_decimals_after_summing_question_scores(): void
    {
        [, $exam] = $this->publishedExam();
        $group = Group::factory()->create();
        $student = User::factory()->student($group)->create();
        $attempt = $this->attemptFor($exam, $student, $group, $this->now->addHour());
        [$question, $choices] = $this->question($exam, 1, 'multiple', [
            'correct A' => true,
            'correct B' => true,
            'correct C' => true,
        ]);
        $this->saveAnswer($attempt, $question, [$choices['correct A']->id]);

        $this->assertSame('0.33', app(ExamGrader::class)->grade($attempt)['score']);
    }

    public function test_zero_grade_is_persisted_as_zero_and_not_null(): void
    {
        [, $exam, $group] = $this->publishedExam();
        $student = User::factory()->student($group)->create();
        $attempt = $this->attemptFor($exam, $student, $group, $this->now->addHour());
        [$question, $choices] = $this->question($exam, 5, 'single', [
            'incorrect' => false,
            'correct' => true,
        ]);
        $this->saveAnswer($attempt, $question, [$choices['incorrect']->id]);

        $this->actingAs($student)->post(route('student.exams.submit', $exam));

        $this->assertDatabaseHas('attempts', [
            'id' => $attempt->id,
            'score' => 0,
            'max_score' => 5,
        ]);
        $this->assertSame('0.00', $attempt->fresh()->score);
    }

    public function test_manual_submission_and_automatic_expiration_use_the_same_grading_result(): void
    {
        [$teacher, $exam, $group] = $this->publishedExam();
        [$question, $choices] = $this->question($exam, 4, 'multiple', [
            'correct A' => true,
            'incorrect' => false,
            'correct C' => true,
        ]);
        $manualStudent = User::factory()->student($group)->create();
        $expiredStudent = User::factory()->student($group)->create();
        $manualAttempt = $this->attemptFor($exam, $manualStudent, $group, $this->now->addHour());
        $expiredAttempt = $this->attemptFor($exam, $expiredStudent, $group, $this->now->subSecond());

        foreach ([$manualAttempt, $expiredAttempt] as $attempt) {
            $this->saveAnswer($attempt, $question, [$choices['correct A']->id]);
        }

        $this->actingAs($manualStudent)
            ->post(route('student.exams.submit', $exam))
            ->assertRedirect(route('student.exams.index'));

        $this->actingAs($expiredStudent)
            ->postJson(route('student.exams.expire', $exam))
            ->assertOk()
            ->assertJsonStructure(['submitted_at'])
            ->assertJsonMissingPath('score')
            ->assertJsonMissingPath('max_score');

        $manualAttempt->refresh();
        $expiredAttempt->refresh();
        $this->assertSame($manualAttempt->score, $expiredAttempt->score);
        $this->assertSame($manualAttempt->max_score, $expiredAttempt->max_score);
        $this->assertSame('2.00', $manualAttempt->score);
    }

    public function test_scheduler_finalizes_expired_attempts_and_is_safe_to_run_again(): void
    {
        [, $exam, $group] = $this->publishedExam();
        $student = User::factory()->student($group)->create();
        $attempt = $this->attemptFor($exam, $student, $group, $this->now->subSecond());
        [$question, $choices] = $this->question($exam, 2, 'single', ['wrong' => false, 'correct' => true]);
        $this->saveAnswer($attempt, $question, [$choices['correct']->id]);

        $this->artisan('attempts:finalize-expired')
            ->expectsOutput('Processed 1 expired attempts.')
            ->assertExitCode(0);

        $finalizedAt = $attempt->fresh()->submitted_at;
        $this->assertSame('2.00', $attempt->fresh()->score);

        $this->artisan('attempts:finalize-expired')
            ->expectsOutput('Processed 0 expired attempts.')
            ->assertExitCode(0);

        $this->assertSame('2.00', $attempt->fresh()->score);
        $this->assertTrue($finalizedAt->equalTo($attempt->fresh()->submitted_at));
    }

    public function test_finalized_attempt_is_not_regraded_or_changed_on_repeated_submission(): void
    {
        [, $exam, $group] = $this->publishedExam();
        $student = User::factory()->student($group)->create();
        $attempt = $this->attemptFor($exam, $student, $group, $this->now->addHour());
        [$question, $choices] = $this->question($exam, 3, 'single', ['wrong' => false, 'correct' => true]);
        $answer = $this->saveAnswer($attempt, $question, [$choices['correct']->id]);

        $this->actingAs($student)->post(route('student.exams.submit', $exam));
        $submittedAt = $attempt->fresh()->submitted_at;

        $answer->update(['choice_ids' => [$choices['wrong']->id]]);

        $this->actingAs($student)
            ->post(route('student.exams.submit', $exam))
            ->assertSessionHas('status', 'Exam submitted. Results pending.');

        $this->assertSame('3.00', $attempt->fresh()->score);
        $this->assertTrue($submittedAt->equalTo($attempt->fresh()->submitted_at));
    }

    public function test_expiration_endpoint_refuses_to_finalize_before_the_deadline(): void
    {
        [, $exam, $group] = $this->publishedExam();
        $student = User::factory()->student($group)->create();
        $attempt = $this->attemptFor($exam, $student, $group, $this->now->addHour());

        $this->actingAs($student)
            ->postJson(route('student.exams.expire', $exam))
            ->assertStatus(409);

        $this->assertNull($attempt->fresh()->submitted_at);
        $this->assertNull($attempt->fresh()->score);
        $this->assertNull($attempt->fresh()->max_score);
    }

    public function test_grading_failure_rolls_back_the_finalization_transaction(): void
    {
        [, $exam, $group] = $this->publishedExam();
        $student = User::factory()->student($group)->create();
        $attempt = $this->attemptFor($exam, $student, $group, $this->now->addHour());

        $this->mock(ExamGrader::class)
            ->shouldReceive('grade')
            ->once()
            ->andThrow(new RuntimeException('Simulated grading failure.'));

        $this->actingAs($student)
            ->post(route('student.exams.submit', $exam))
            ->assertServerError();

        $this->assertNull($attempt->fresh()->submitted_at);
        $this->assertNull($attempt->fresh()->score);
        $this->assertNull($attempt->fresh()->max_score);
    }

    public function test_manual_submit_locks_saved_answers_and_preserves_the_weighted_total(): void
    {
        [, $exam, $group] = $this->publishedExam();
        $student = User::factory()->student($group)->create();
        $attempt = $this->attemptFor($exam, $student, $group, $this->now->addHour());
        [$first, $choices] = $this->question($exam, 4, 'single', ['yes' => true, 'no' => false]);
        [$second, $other] = $this->question($exam, 3, 'single', ['yes' => true, 'no' => false]);
        $this->question($exam, 5, 'single', ['yes' => true, 'no' => false]);
        $this->saveAnswer($attempt, $first, [$choices['yes']->id]);
        $this->saveAnswer($attempt, $second, [$other['no']->id]);

        $this->actingAs($student)->get(route('student.exams.attempt', $exam))
            ->assertOk()->assertSee('data-unanswered>1</strong>', false);
        $submit = route('student.exams.submit', $exam);
        $this->post($submit)->assertRedirect(route('student.exams.index'));
        $this->travel(5)->seconds();
        $this->putJson(route('student.exams.answers.save', [$exam, $second]), [
            'choice_ids' => [$other['yes']->id],
        ])->assertStatus(409);
        $this->post($submit)->assertRedirect(route('student.exams.index'));
        $this->get(route('student.exams.attempt', $exam))->assertSessionHas('status', 'Exam already submitted.');

        $attempt->refresh();
        $this->assertSame([$other['no']->id], $attempt->selectedChoices()[$second->id]);
        $this->assertSame('4.00', $attempt->score);
        $this->assertSame('12.00', $attempt->max_score);
        $this->assertTrue($attempt->submitted_at->equalTo($this->now));
    }

    public function test_scheduler_keeps_a_real_zero_after_a_late_save_and_submit(): void
    {
        [, $exam, $group] = $this->publishedExam();
        $student = User::factory()->student($group)->create();
        $attempt = $this->attemptFor($exam, $student, $group, $this->now);
        [$question, $choices] = $this->question($exam, 7, 'single', ['yes' => true, 'no' => false]);
        $this->question($exam, 3, 'single', ['yes' => true, 'no' => false]);
        $this->saveAnswer($attempt, $question, [$choices['no']->id]);

        $this->travel(1)->minute();
        $this->artisan('attempts:finalize-expired')->expectsOutput('Processed 1 expired attempts.')->assertSuccessful();
        $this->actingAs($student)->putJson(route('student.exams.answers.save', [$exam, $question]), [
            'choice_ids' => [$choices['yes']->id],
        ])->assertStatus(409);
        $this->post(route('student.exams.submit', $exam))->assertRedirect(route('student.exams.index'));
        $this->artisan('attempts:finalize-expired')->expectsOutput('Processed 0 expired attempts.')->assertSuccessful();

        $attempt->refresh();
        $this->assertTrue($attempt->submitted_at->equalTo($attempt->deadline_at));
        $this->assertSame('0.00', $attempt->score);
        $this->assertSame('10.00', $attempt->max_score);
        $this->assertSame([$choices['no']->id], $attempt->selectedChoices()[$question->id]);
    }

    public function test_expiry_rechecks_a_stale_attempt_after_submission_at_the_deadline(): void
    {
        [, $exam, $group] = $this->publishedExam();
        $student = User::factory()->student($group)->create();
        $attempt = $this->attemptFor($exam, $student, $group, $this->now);
        $this->question($exam, 6, 'single', ['yes' => true, 'no' => false]);

        // The worker loaded this row before the student's request took the lock.
        $this->actingAs($student)->post(route('student.exams.submit', $exam))->assertRedirect();
        $this->mock(ExamGrader::class)->shouldNotReceive('grade');
        $result = app(AttemptFinalizer::class)->expire($attempt);
        $this->assertFalse($result->wasChanged('submitted_at'));
        $this->assertTrue($result->submitted_at->equalTo($attempt->deadline_at));
        $this->assertSame('0.00', $result->score);
        $this->assertSame('6.00', $result->max_score);
    }

    private function publishedExam(): array
    {
        $teacher = User::factory()->teacher()->create();
        $group = Group::factory()->create();
        $exam = Exam::factory()->for($teacher, 'creator')->published()->create([
            'duration_minutes' => 60,
            'starts_at' => $this->now->subHour(),
            'ends_at' => $this->now->addHours(2),
        ]);

        return [$teacher, $exam, $group];
    }

    private function attemptFor(
        Exam $exam,
        User $student,
        Group $group,
        CarbonImmutable $deadline
    ): Attempt {
        $enrollment = Enrollment::factory()->snapshotFor($exam, $student, $group)->create();

        return Attempt::create([
            'enrollment_id' => $enrollment->id,
            'started_at' => $this->now->subMinute(),
            'deadline_at' => $deadline,
        ]);
    }

    private function question(Exam $exam, int $points, string $type, array $choices): array
    {
        $question = Question::factory()->for($exam)->create([
            'points' => $points,
            'type' => $type,
        ]);

        $createdChoices = [];

        foreach ($choices as $text => $correct) {
            $createdChoices[$text] = Choice::factory()
                ->for($question)
                ->state(['is_correct' => $correct])
                ->create(['text' => $text]);
        }

        return [$question, $createdChoices];
    }

    private function saveAnswer(Attempt $attempt, Question $question, array $choiceIds): Answer
    {
        return Answer::query()->create([
            'attempt_id' => $attempt->id,
            'question_id' => $question->id,
            'choice_ids' => $choiceIds,
        ]);
    }
}
