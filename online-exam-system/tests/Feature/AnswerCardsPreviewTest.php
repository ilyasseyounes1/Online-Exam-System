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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * EXAM-19: answer cards and the student preview.
 */
class AnswerCardsPreviewTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2030-01-15 10:00:00', config('app.timezone')));

        $this->teacher = User::factory()->teacher()->create();
    }

    // ── The layout setting ─────────────────────────────────

    public function test_a_new_exam_uses_the_classic_layout_unless_cards_are_chosen(): void
    {
        $this->actingAs($this->teacher)->post(route('teacher.store'), ['title' => 'Default'])->assertRedirect();
        $this->actingAs($this->teacher)->post(route('teacher.store'), ['title' => 'Cards', 'answer_layout' => 'cards'])->assertRedirect();

        $this->assertSame('classic', Exam::where('title', 'Default')->value('answer_layout'));
        $this->assertSame('cards', Exam::where('title', 'Cards')->value('answer_layout'));
    }

    public function test_the_draft_editor_shows_and_changes_the_layout(): void
    {
        $exam = $this->draft();

        $this->actingAs($this->teacher)->get(route('teacher.edit', $exam))
            ->assertSee('Answer layout')
            ->assertSee('Answer cards');

        $this->actingAs($this->teacher)->put(route('teacher.update', $exam), ['title' => 'Draft', 'answer_layout' => 'cards'])
            ->assertSessionHasNoErrors();
        $this->assertSame('cards', $exam->fresh()->answer_layout);

        // Saving without the field (an older form) keeps the current layout.
        $this->actingAs($this->teacher)->put(route('teacher.update', $exam), ['title' => 'Renamed']);
        $this->assertSame('cards', $exam->fresh()->answer_layout);
    }

    public function test_an_unknown_layout_is_refused(): void
    {
        $exam = $this->draft();

        $this->actingAs($this->teacher)->put(route('teacher.update', $exam), ['title' => 'Draft', 'answer_layout' => 'slides'])
            ->assertSessionHasErrors('answer_layout');
        $this->assertSame('classic', $exam->fresh()->answer_layout);
    }

    // ── Student attempt: both layouts, same inputs ─────────

    public function test_both_layouts_render_the_same_single_selection_inputs(): void
    {
        [$student, $exam, $question] = $this->runningAttempt();

        $classic = $this->actingAs($student)->get(route('student.exams.attempt', $exam))->assertOk()->getContent();
        $exam->forceFill(['answer_layout' => 'cards'])->save();
        $cards = $this->actingAs($student)->get(route('student.exams.attempt', $exam))->assertOk()->getContent();

        $this->assertStringNotContainsString('exam-choices-cards', $classic);
        $this->assertStringContainsString('exam-choices-cards', $cards);
        $this->assertStringContainsString('exam-card-letter', $cards);

        // Same radio inputs, same names, same choice ids → same saving and grading.
        $expected = $question->choices->map(fn ($c) => 'radio|answers['.$question->id.']|'.$c->id)->all();
        $this->assertSame($expected, $this->inputs($classic));
        $this->assertSame($expected, $this->inputs($cards));
        $this->assertStringNotContainsString('type="checkbox"', $cards);
    }

    public function test_an_answer_saved_from_cards_is_kept_and_shown_after_a_refresh(): void
    {
        [$student, $exam, $question] = $this->runningAttempt('cards');
        $rabat = $question->choices->firstWhere('text', 'Rabat');

        $this->actingAs($student)
            ->putJson(route('student.exams.answers.save', [$exam, $question]), ['choice_ids' => [$rabat->id]])
            ->assertOk();

        $html = $this->actingAs($student)->get(route('student.exams.attempt', $exam))->getContent();
        $this->assertMatchesRegularExpression('/value="'.$rabat->id.'"\s+checked/', $html);
        $this->assertSame(1, Answer::count());
    }

    public function test_the_attempt_page_never_reveals_the_correct_choice_in_either_layout(): void
    {
        [$student, $exam] = $this->runningAttempt();

        foreach (['classic', 'cards'] as $layout) {
            $exam->forceFill(['answer_layout' => $layout])->save();
            $html = $this->actingAs($student)->get(route('student.exams.attempt', $exam))->getContent();

            $this->assertStringNotContainsString('is_correct', $html);
            $this->assertSame(1, count(array_unique($this->choiceMarkup($html))), "Choices differ in the {$layout} layout.");
        }
    }

    // ── Preview: who can see it ────────────────────────────

    public function test_the_author_and_admins_can_preview_in_any_status(): void
    {
        $exam = $this->draftWithQuestion();

        $this->actingAs($this->teacher)->get(route('teacher.preview', $exam))->assertOk()->assertSee('Student preview');
        $this->actingAs(User::factory()->admin()->create())->get(route('teacher.preview', $exam))->assertOk();

        $exam->forceFill(['status' => 'open'])->save();
        $this->actingAs($this->teacher)->get(route('teacher.preview', $exam))->assertOk();
    }

    public function test_other_teachers_students_and_guests_cannot_preview(): void
    {
        $exam = $this->draftWithQuestion();

        $this->actingAs(User::factory()->teacher()->create())->get(route('teacher.preview', $exam))->assertForbidden();
        $this->actingAs(User::factory()->student()->create())->get(route('teacher.preview', $exam))->assertForbidden();

        auth()->logout();
        $this->get(route('teacher.preview', $exam))->assertRedirect(route('login'));
    }

    public function test_the_editor_links_to_the_preview(): void
    {
        $exam = $this->draft();

        $this->actingAs($this->teacher)->get(route('teacher.edit', $exam))
            ->assertSee(route('teacher.preview', $exam), false);
    }

    // ── Preview: what it shows ─────────────────────────────

    public function test_the_preview_shows_every_question_in_order_without_the_answer_key(): void
    {
        $exam = $this->draftWithQuestion();
        $second = $exam->questions()->create(['prompt' => 'Second question?', 'type' => 'single', 'points' => 2, 'position' => 2]);
        $second->choices()->createMany([
            ['text' => 'Right', 'is_correct' => true, 'position' => 1],
            ['text' => 'Wrong', 'is_correct' => false, 'position' => 2],
        ]);

        $html = $this->actingAs($this->teacher)->get(route('teacher.preview', $exam))
            ->assertSeeInOrder(['Question 1 of 2', 'Capital of Morocco?', 'Casablanca', 'Rabat', 'Question 2 of 2', 'Second question?', '2 points'])
            ->getContent();

        $this->assertStringNotContainsString('checked', $html);
        $this->assertStringNotContainsString('is_correct', $html);
        $this->assertSame(1, count(array_unique($this->choiceMarkup($html))));
    }

    public function test_the_preview_uses_the_exam_layout_and_can_switch_to_the_other_one(): void
    {
        $exam = $this->draftWithQuestion('cards');

        $this->actingAs($this->teacher)->get(route('teacher.preview', $exam))->assertSee('exam-choices-cards', false);
        $this->actingAs($this->teacher)->get(route('teacher.preview', [$exam, 'layout' => 'classic']))
            ->assertDontSee('exam-choices-cards', false);
        $this->actingAs($this->teacher)->get(route('teacher.preview', [$exam, 'layout' => 'nonsense']))
            ->assertSee('exam-choices-cards', false);

        $this->assertSame('cards', $exam->fresh()->answer_layout); // switching the preview changes nothing
    }

    public function test_the_preview_saves_nothing_and_has_no_autosave(): void
    {
        $exam = $this->draftWithQuestion();
        $before = $exam->fresh()->getAttributes();

        $html = $this->actingAs($this->teacher)->get(route('teacher.preview', $exam))->getContent();

        $this->assertStringNotContainsString('data-exam-form', $html);
        $this->assertStringNotContainsString('data-save-url', $html);
        $this->assertStringNotContainsString('data-exam-timer', $html);
        $this->assertSame(0, Attempt::count() + Answer::count() + Enrollment::count());
        $this->assertSame($before, $exam->fresh()->getAttributes());
    }

    // ── Helpers ────────────────────────────────────────────

    private function draft(string $layout = 'classic'): Exam
    {
        return Exam::create(['creator_id' => $this->teacher->id, 'title' => 'Draft', 'answer_layout' => $layout])->fresh();
    }

    private function draftWithQuestion(string $layout = 'classic'): Exam
    {
        $exam = $this->draft($layout);
        $question = $exam->questions()->create(['prompt' => 'Capital of Morocco?', 'type' => 'single', 'points' => 1, 'position' => 1]);
        $question->choices()->createMany([
            ['text' => 'Casablanca', 'is_correct' => false, 'position' => 1],
            ['text' => 'Rabat', 'is_correct' => true, 'position' => 2],
        ]);

        return $exam;
    }

    /** @return array{User, Exam, Question} */
    private function runningAttempt(string $layout = 'classic'): array
    {
        $exam = Exam::factory()->for($this->teacher, 'creator')->published()->create([
            'duration_minutes' => 30,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHours(2),
            'answer_layout' => $layout,
        ]);
        $question = Question::factory()->for($exam)->create(['prompt' => 'Capital of Morocco?', 'type' => 'single', 'position' => 1]);
        Choice::factory()->for($question)->create(['text' => 'Casablanca', 'position' => 1]);
        Choice::factory()->for($question)->correct()->create(['text' => 'Rabat', 'position' => 2]);

        $group = Group::factory()->create();
        $student = User::factory()->student($group)->create();
        Enrollment::factory()->snapshotFor($exam, $student, $group)->create();
        $this->actingAs($student)->post(route('student.exams.start', $exam))->assertRedirect();

        return [$student, $exam, $question->load(['choices' => fn ($q) => $q->orderBy('position')])];
    }

    /** "type|name|value" of every answer input, in page order. */
    private function inputs(string $html): array
    {
        preg_match_all('/<input type="(radio|checkbox)"\s+name="([^"]+)"\s+value="(\d+)"/', $html, $m, PREG_SET_ORDER);

        return array_map(fn ($match) => "{$match[1]}|{$match[2]}|{$match[3]}", $m);
    }

    /** Each choice's markup with its ids, text and letter blanked: a correct choice must look like any other. */
    private function choiceMarkup(string $html): array
    {
        preg_match_all('/<label class="exam-choice[^"]*">.*?<\/label>/s', $html, $m);

        return array_map(fn ($label) => preg_replace(
            ['/value="\d+"/', '/answers\[\d+\]/', '/<span class="exam-card-letter"[^>]*>.<\/span>/', '/<span( class="exam-card-text")?>[^<]*<\/span>/', '/\s+/'],
            ['value=""', 'answers[]', '', '', ' '],
            $label
        ), $m[0]);
    }
}
