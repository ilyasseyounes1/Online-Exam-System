<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\Choice;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\Group;
use App\Models\Question;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * EXAM-30: Student exam page and timer.
 */
class ExamPageTimerTest extends TestCase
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

    public function test_page_shows_the_timer_with_seconds_left_and_first_value(): void
    {
        [$student, $exam] = $this->startedAttempt(duration: 30);

        $this->actingAs($student)->get(route('student.exams.attempt', $exam))
            ->assertOk()
            ->assertSee('data-exam-timer', false)
            ->assertSee('data-seconds-remaining="1800"', false)
            ->assertSee('data-expired-url="'.route('student.exams.index').'"', false)
            ->assertSee('>30:00<', false)
            ->assertSee('is-normal', false);
    }

    public function test_refresh_continues_the_countdown_instead_of_restarting(): void
    {
        [$student, $exam] = $this->startedAttempt(duration: 30);

        $this->travel(12)->minutes();
        $this->travel(30)->seconds();

        $this->actingAs($student)->get(route('student.exams.attempt', $exam))
            ->assertSee('data-seconds-remaining="1050"', false) // 17 min 30 s
            ->assertSee('>17:30<', false);
    }

    public function test_timer_turns_orange_under_five_minutes_and_red_under_one(): void
    {
        [$student, $exam] = $this->startedAttempt(duration: 30);

        $this->travel(26)->minutes();
        $this->actingAs($student)->get(route('student.exams.attempt', $exam))
            ->assertSee('is-warning', false)
            ->assertSee('>04:00<', false);

        $this->travel(3)->minutes();
        $this->travel(30)->seconds();
        $this->actingAs($student)->get(route('student.exams.attempt', $exam))
            ->assertSee('is-danger', false)
            ->assertSee('>00:30<', false);
    }

    public function test_questions_render_as_a_form_in_order_with_radio_buttons(): void
    {
        [$student, $exam] = $this->startedAttempt(duration: 30);
        $second = Question::factory()->for($exam)->create(['prompt' => 'Second question?', 'position' => 2]);
        $first = Question::factory()->for($exam)->create(['prompt' => 'First question?', 'position' => 1, 'points' => 2]);
        $rabat = Choice::factory()->for($first)->correct()->create(['text' => 'Rabat', 'position' => 2]);
        $casa = Choice::factory()->for($first)->create(['text' => 'Casablanca', 'position' => 1]);

        $this->actingAs($student)->get(route('student.exams.attempt', $exam))
            ->assertOk()
            ->assertSee('data-exam-form', false)
            ->assertSeeInOrder(['Question 1 of 2', 'First question?', '2 points', 'Casablanca', 'Rabat', 'Question 2 of 2', 'Second question?'])
            ->assertSee('type="radio"', false)
            ->assertSee('name="answers['.$first->id.']"', false)
            ->assertSee('value="'.$rabat->id.'"', false)
            ->assertSee('value="'.$casa->id.'"', false)
            ->assertDontSee('Select all that apply');
    }

    public function test_multiple_answer_questions_use_checkboxes(): void
    {
        [$student, $exam] = $this->startedAttempt(duration: 30);
        $question = Question::factory()->for($exam)->multiple()->complete()->create(['prompt' => 'Pick all primes']);

        $this->actingAs($student)->get(route('student.exams.attempt', $exam))
            ->assertSee('type="checkbox"', false)
            ->assertSee('name="answers['.$question->id.'][]"', false)
            ->assertSee('Select all that apply');
    }

    public function test_the_answer_key_never_reaches_the_page(): void
    {
        [$student, $exam] = $this->startedAttempt(duration: 30);
        Question::factory()->for($exam)->complete()->create();

        $html = $this->actingAs($student)->get(route('student.exams.attempt', $exam))->getContent();

        $this->assertStringNotContainsString('is_correct', $html);
        $this->assertStringNotContainsString('correct', strtolower(strip_tags($html)));
    }

    public function test_time_up_panel_is_ready_but_hidden(): void
    {
        [$student, $exam] = $this->startedAttempt(duration: 30);

        $this->actingAs($student)->get(route('student.exams.attempt', $exam))
            ->assertSee('data-timer-expired hidden', false)
            ->assertSee('Time is up');
    }

    public function test_after_the_deadline_the_page_is_not_shown(): void
    {
        [$student, $exam] = $this->startedAttempt(duration: 30);

        $this->travel(30)->minutes();

        $this->actingAs($student)->get(route('student.exams.attempt', $exam))
            ->assertRedirect(route('student.exams.index'));
    }

    public function test_time_label_formats_minutes_and_hours(): void
    {
        $attempt = new Attempt(['deadline_at' => $this->now->addSeconds(3905)]); // 1h 5m 5s

        $this->assertSame('1:05:05', $attempt->timeRemainingLabel($this->now));
        $this->assertSame('05:05', $attempt->timeRemainingLabel($this->now->addHour()));
        $this->assertSame('00:00', $attempt->timeRemainingLabel($this->now->addHours(2)));
        $this->assertSame('normal', $attempt->timerState($this->now));
        $this->assertSame('warning', $attempt->timerState($this->now->addSeconds(3905 - 300)));
        $this->assertSame('danger', $attempt->timerState($this->now->addSeconds(3905 - 60)));
    }

    /** @return array{0: User, 1: Exam} */
    private function startedAttempt(int $duration): array
    {
        $group = Group::factory()->create();
        $student = User::factory()->student($group)->create();
        $exam = Exam::factory()->for(User::factory()->teacher()->create(), 'creator')->published()->create([
            'duration_minutes' => $duration,
            'starts_at' => $this->now->subHour(),
            'ends_at' => $this->now->addHours(2),
        ]);
        Enrollment::factory()->snapshotFor($exam, $student, $group)->create();

        $this->actingAs($student)->post(route('student.exams.start', $exam));

        return [$student, $exam];
    }
}
