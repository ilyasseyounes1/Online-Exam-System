<?php

namespace Tests\Feature;

use App\Models\Answer;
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
 * EXAM-12: Save answers during the attempt and show them again after a refresh.
 */
class ExamAnswersTest extends TestCase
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

    public function test_student_saves_a_single_choice_answer(): void
    {
        [$student, $exam, $single] = $this->startedAttempt();
        $rabat = $single->choices[1];

        $this->actingAs($student)
            ->putJson($this->saveUrl($exam, $single), ['choice_ids' => [$rabat->id]])
            ->assertOk()
            ->assertJson(['question_id' => $single->id, 'choice_ids' => [$rabat->id]]);

        $this->assertSame([$rabat->id], Answer::sole()->choice_ids);
    }

    public function test_saving_again_replaces_the_previous_answer(): void
    {
        [$student, $exam, $single] = $this->startedAttempt();
        [$casa, $rabat] = $single->choices;

        $this->actingAs($student)->putJson($this->saveUrl($exam, $single), ['choice_ids' => [$casa->id]])->assertOk();
        $this->actingAs($student)->putJson($this->saveUrl($exam, $single), ['choice_ids' => [$rabat->id]])->assertOk();

        $this->assertSame(1, Answer::count());
        $this->assertSame([$rabat->id], Answer::sole()->choice_ids);
    }

    public function test_multiple_choice_question_saves_several_choices(): void
    {
        [$student, $exam, , $multiple] = $this->startedAttempt();
        [$two, , $four] = $multiple->choices;

        $this->actingAs($student)
            ->putJson($this->saveUrl($exam, $multiple), ['choice_ids' => [$four->id, $two->id]])
            ->assertOk();

        $this->assertEqualsCanonicalizing([$two->id, $four->id], Answer::sole()->choice_ids);
    }

    public function test_unchecking_everything_clears_the_answer(): void
    {
        [$student, $exam, , $multiple] = $this->startedAttempt();

        $this->actingAs($student)->putJson($this->saveUrl($exam, $multiple), ['choice_ids' => [$multiple->choices[0]->id]]);
        $this->actingAs($student)->putJson($this->saveUrl($exam, $multiple), ['choice_ids' => []])
            ->assertOk()
            ->assertJson(['choice_ids' => []]);

        $this->assertSame(0, Answer::count());
    }

    public function test_saved_answers_are_checked_again_after_a_refresh(): void
    {
        [$student, $exam, $single, $multiple] = $this->startedAttempt();
        $rabat = $single->choices[1];
        [$two, $three, $four] = $multiple->choices;

        $this->actingAs($student)->putJson($this->saveUrl($exam, $single), ['choice_ids' => [$rabat->id]]);
        $this->actingAs($student)->putJson($this->saveUrl($exam, $multiple), ['choice_ids' => [$two->id, $four->id]]);

        $html = $this->actingAs($student)->get(route('student.exams.attempt', $exam))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/value="'.$rabat->id.'"\s+checked/', $html);
        $this->assertMatchesRegularExpression('/value="'.$two->id.'"\s+checked/', $html);
        $this->assertMatchesRegularExpression('/value="'.$four->id.'"\s+checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/value="'.$three->id.'"\s+checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/value="'.$single->choices[0]->id.'"\s+checked/', $html);
    }

    public function test_page_has_save_urls_and_csrf_token(): void
    {
        [$student, $exam, $single] = $this->startedAttempt();

        $this->actingAs($student)->get(route('student.exams.attempt', $exam))
            ->assertSee('data-save-url="'.$this->saveUrl($exam, $single).'"', false)
            ->assertSee('name="_token"', false)
            ->assertSee('data-save-status', false);
    }

    public function test_single_choice_question_refuses_two_choices(): void
    {
        [$student, $exam, $single] = $this->startedAttempt();

        $this->actingAs($student)
            ->putJson($this->saveUrl($exam, $single), ['choice_ids' => $single->choices->pluck('id')->all()])
            ->assertStatus(422)
            ->assertJsonValidationErrors('choice_ids');

        $this->assertSame(0, Answer::count());
    }

    public function test_choice_from_another_question_is_refused(): void
    {
        [$student, $exam, $single, $multiple] = $this->startedAttempt();

        $this->actingAs($student)
            ->putJson($this->saveUrl($exam, $single), ['choice_ids' => [$multiple->choices[0]->id]])
            ->assertStatus(422);

        $this->assertSame(0, Answer::count());
    }

    public function test_invalid_body_is_refused(): void
    {
        [$student, $exam, $single] = $this->startedAttempt();

        $this->actingAs($student)->putJson($this->saveUrl($exam, $single), [])->assertStatus(422);
        $this->actingAs($student)->putJson($this->saveUrl($exam, $single), ['choice_ids' => ['abc']])->assertStatus(422);
    }

    public function test_question_of_another_exam_returns_404(): void
    {
        [$student, $exam] = $this->startedAttempt();
        $otherQuestion = Question::factory()->complete()->create();

        $this->actingAs($student)
            ->putJson($this->saveUrl($exam, $otherQuestion), ['choice_ids' => [$otherQuestion->choices[0]->id]])
            ->assertNotFound();
    }

    public function test_nothing_is_saved_after_the_deadline(): void
    {
        [$student, $exam, $single] = $this->startedAttempt();

        $this->travel(31)->minutes();

        $this->actingAs($student)
            ->putJson($this->saveUrl($exam, $single), ['choice_ids' => [$single->choices[0]->id]])
            ->assertStatus(409)
            ->assertJson(['message' => 'Time is up. This answer was not saved.']);

        $this->assertSame(0, Answer::count());
    }

    public function test_nothing_is_saved_after_submission(): void
    {
        [$student, $exam, $single] = $this->startedAttempt();
        $student->enrollments()->first()->attempt->update(['submitted_at' => $this->now]);

        $this->actingAs($student)
            ->putJson($this->saveUrl($exam, $single), ['choice_ids' => [$single->choices[0]->id]])
            ->assertStatus(409);
    }

    public function test_student_without_an_attempt_cannot_save(): void
    {
        [, $exam, $single] = $this->startedAttempt();
        $group = Group::factory()->create();
        $other = User::factory()->student($group)->create();
        Enrollment::factory()->snapshotFor($exam, $other, $group)->create(); // enrolled, never started

        $this->actingAs($other)
            ->putJson($this->saveUrl($exam, $single), ['choice_ids' => [$single->choices[0]->id]])
            ->assertForbidden();

        $stranger = User::factory()->student(Group::factory()->create())->create(); // not enrolled
        $this->actingAs($stranger)
            ->putJson($this->saveUrl($exam, $single), ['choice_ids' => [$single->choices[0]->id]])
            ->assertForbidden();

        $this->assertSame(0, Answer::count());
    }

    public function test_one_student_cannot_change_another_students_answers(): void
    {
        [$alice, $exam, $single] = $this->startedAttempt();
        $group = Group::factory()->create();
        $bob = User::factory()->student($group)->create();
        Enrollment::factory()->snapshotFor($exam, $bob, $group)->create();
        $this->actingAs($bob)->post(route('student.exams.start', $exam));

        $this->actingAs($alice)->putJson($this->saveUrl($exam, $single), ['choice_ids' => [$single->choices[0]->id]]);
        $this->actingAs($bob)->putJson($this->saveUrl($exam, $single), ['choice_ids' => [$single->choices[1]->id]]);

        $aliceAttempt = $alice->enrollments()->first()->attempt;
        $this->assertSame([$single->choices[0]->id], $aliceAttempt->answers()->sole()->choice_ids);
        $this->assertSame(2, Answer::count());
    }

    public function test_teacher_cannot_use_the_save_route(): void
    {
        [, $exam, $single] = $this->startedAttempt();

        $this->actingAs(User::factory()->teacher()->create())
            ->putJson($this->saveUrl($exam, $single), ['choice_ids' => [$single->choices[0]->id]])
            ->assertForbidden();
    }

    /** @return array{0: User, 1: Exam, 2: Question, 3: Question} */
    private function startedAttempt(): array
    {
        $group = Group::factory()->create();
        $student = User::factory()->student($group)->create();
        $exam = Exam::factory()->for(User::factory()->teacher()->create(), 'creator')->published()->create([
            'duration_minutes' => 30,
            'starts_at' => $this->now->subHour(),
            'ends_at' => $this->now->addHours(2),
        ]);

        $single = Question::factory()->for($exam)->create(['prompt' => 'Capital of Morocco?', 'position' => 1]);
        Choice::factory()->for($single)->create(['text' => 'Casablanca', 'position' => 1]);
        Choice::factory()->for($single)->correct()->create(['text' => 'Rabat', 'position' => 2]);

        $multiple = Question::factory()->multiple()->for($exam)->create(['prompt' => 'Pick the even numbers', 'position' => 2]);
        foreach (['2', '3', '4'] as $i => $text) {
            Choice::factory()->for($multiple)->state(['is_correct' => $text !== '3'])->create(['text' => $text, 'position' => $i + 1]);
        }

        Enrollment::factory()->snapshotFor($exam, $student, $group)->create();
        $this->actingAs($student)->post(route('student.exams.start', $exam));

        return [
            $student,
            $exam,
            $single->load(['choices' => fn ($q) => $q->orderBy('position')]),
            $multiple->load(['choices' => fn ($q) => $q->orderBy('position')]),
        ];
    }

    private function saveUrl(Exam $exam, Question $question): string
    {
        return route('student.exams.answers.save', [$exam, $question]);
    }
}
