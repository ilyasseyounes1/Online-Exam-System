<?php

namespace Tests\Feature;

use App\Models\Choice;
use App\Models\Exam;
use App\Models\Group;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * EXAM-17: Import QCM questions from CSV into a draft exam.
 */
class ImportQuestionsTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = 'question,option_a,option_b,option_c,option_d';

    private User $teacher;

    private Exam $exam;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->teacher = User::factory()->teacher()->create();
        $this->exam = Exam::create(['creator_id' => $this->teacher->id, 'title' => 'Databases midterm']);
    }

    // ── Access ─────────────────────────────────────────────

    public function test_owner_sees_the_import_page_and_the_link_on_the_editor(): void
    {
        $this->actingAs($this->teacher)->get(route('teacher.questions.import', $this->exam))
            ->assertOk()
            ->assertSee(self::HEADER)
            ->assertSee('enctype="multipart/form-data"', false);

        $this->actingAs($this->teacher)->get(route('teacher.edit', $this->exam))
            ->assertSee(route('teacher.questions.import', $this->exam), false);
    }

    public function test_other_users_cannot_open_or_post_the_import(): void
    {
        $others = [
            User::factory()->teacher()->create(),
            User::factory()->student()->create(),
            User::factory()->admin()->create(), // same rule as editing a draft: only its owner
        ];

        foreach ($others as $user) {
            $this->actingAs($user)->get(route('teacher.questions.import', $this->exam))->assertForbidden();
            $this->actingAs($user)
                ->post(route('teacher.questions.import.store', $this->exam), ['file' => $this->csv(self::HEADER."\nQ,a,b,,")])
                ->assertForbidden();
        }

        $this->assertSame(0, Question::count());
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('teacher.questions.import', $this->exam))->assertRedirect(route('login'));
    }

    public function test_a_published_exam_cannot_receive_questions(): void
    {
        $this->exam->update(['status' => 'open']);

        $this->actingAs($this->teacher)->get(route('teacher.questions.import', $this->exam))->assertForbidden();
        $this->actingAs($this->teacher)
            ->post(route('teacher.questions.import.store', $this->exam), ['file' => $this->csv(self::HEADER."\nQ,a,b,,")])
            ->assertForbidden();

        $this->assertSame(0, Question::count());
    }

    // ── Import ─────────────────────────────────────────────

    public function test_valid_file_adds_single_answer_questions_worth_one_point_with_no_correct_answer(): void
    {
        $this->actingAs($this->teacher)
            ->post(route('teacher.questions.import.store', $this->exam), ['file' => $this->csv(implode("\n", [
                self::HEADER,
                'What does SQL stand for?,Structured Query Language,Simple Query Language,Sequential Query Logic,',
                'Which key identifies a row?,Primary key,Foreign key,,',
            ]))])
            ->assertRedirect(route('teacher.edit', $this->exam))
            ->assertSessionHas('status', '2 questions imported. Mark the correct answer of each one before publishing.');

        $questions = $this->exam->questions()->with('choices')->orderBy('position')->get();
        $this->assertCount(2, $questions);

        $first = $questions[0];
        $this->assertSame('What does SQL stand for?', $first->prompt);
        $this->assertSame('single', $first->type);
        $this->assertSame(1, (int) $first->points);
        $this->assertSame(1, (int) $first->position);
        $this->assertSame(
            ['Structured Query Language', 'Simple Query Language', 'Sequential Query Logic'],
            $first->choices->sortBy('position')->pluck('text')->all()
        );

        $this->assertSame(['Primary key', 'Foreign key'], $questions[1]->choices->sortBy('position')->pluck('text')->all());
        $this->assertSame(0, Choice::where('is_correct', true)->count());
    }

    public function test_questions_are_appended_after_the_existing_ones(): void
    {
        $existing = $this->exam->questions()->create(['prompt' => 'Written by hand', 'type' => 'single', 'points' => 3, 'position' => 1]);
        $existing->choices()->createMany([
            ['text' => 'Yes', 'is_correct' => true, 'position' => 1],
            ['text' => 'No', 'is_correct' => false, 'position' => 2],
        ]);

        $this->import(self::HEADER."\nImported one,a,b,,\nImported two,a,b,c,d");

        $this->assertSame(
            ['Written by hand', 'Imported one', 'Imported two'],
            $this->exam->questions()->orderBy('position')->pluck('prompt')->all()
        );
        $this->assertSame([1, 2, 3], $this->exam->questions()->orderBy('position')->pluck('position')->map(fn ($p) => (int) $p)->all());
        $this->assertTrue($existing->choices()->where('text', 'Yes')->value('is_correct'));
        $this->assertSame(3, (int) $existing->fresh()->points);
    }

    public function test_blank_options_are_skipped_wherever_they_are(): void
    {
        $this->import(self::HEADER."\nGaps,,first,,second");

        $this->assertSame(['first', 'second'], Choice::orderBy('position')->pluck('text')->all());
        $this->assertSame([1, 2], Choice::orderBy('position')->pluck('position')->map(fn ($p) => (int) $p)->all());
    }

    public function test_excel_utf8_file_with_bom_semicolons_quotes_and_blank_rows_is_read(): void
    {
        $this->import("\xEF\xBB\xBF".implode("\r\n", [
            'question;option_a;option_b;option_c;option_d',
            '"Quelle requête trie les lignes ; laquelle ?";ORDER BY;GROUP BY;;',
            ';;;;',
            'Clé étrangère ?;Oui;Non;;',
        ]));

        $this->assertSame(
            ['Quelle requête trie les lignes ; laquelle ?', 'Clé étrangère ?'],
            $this->exam->questions()->orderBy('position')->pluck('prompt')->all()
        );
    }

    public function test_windows_1252_file_from_older_excel_keeps_its_accents(): void
    {
        $this->import(mb_convert_encoding(self::HEADER."\r\nClé étrangère ?,Oui,Non,,", 'Windows-1252', 'UTF-8'));

        $this->assertSame('Clé étrangère ?', $this->exam->questions()->value('prompt'));
    }

    public function test_publishing_waits_until_a_correct_answer_is_marked(): void
    {
        $group = Group::factory()->create();
        User::factory()->student()->create(['group_id' => $group->id]);
        $this->exam->update(['duration_minutes' => 30, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2)]);
        $this->exam->groups()->sync([$group->id]);

        $this->import(self::HEADER."\nPick one,right,wrong,,");
        $question = $this->exam->questions()->first();

        $this->actingAs($this->teacher)->patch(route('teacher.publish', $this->exam))
            ->assertSessionHasErrors("questions.{$question->id}.correct");
        $this->assertSame('draft', $this->exam->fresh()->status);

        $question->choices()->where('text', 'right')->update(['is_correct' => true]);

        $this->actingAs($this->teacher)->patch(route('teacher.publish', $this->exam))->assertSessionHasNoErrors();
        $this->assertSame('open', $this->exam->fresh()->status);
    }

    // ── Errors: nothing is saved ───────────────────────────

    public function test_bad_rows_are_reported_with_row_numbers_and_nothing_is_saved(): void
    {
        $response = $this->actingAs($this->teacher)
            ->post(route('teacher.questions.import.store', $this->exam), ['file' => $this->csv(implode("\n", [
                self::HEADER,
                'Good question,a,b,,',          // row 2
                ',a,b,,',                       // row 3: no question
                'Only one option,a,,,',         // row 4
                'Twice,Same,b,same,',           // row 5
                'Short row,a,b',                // row 6
            ]), 'questions.csv')]);

        $response->assertRedirect(route('teacher.questions.import', $this->exam))
            ->assertSessionHas('import_file', 'questions.csv');

        $this->assertSame([
            ['row' => 3, 'message' => 'The question field is required.'],
            ['row' => 4, 'message' => 'A question needs at least two options (found 1).'],
            ['row' => 5, 'message' => 'Option "same" appears twice.'],
            ['row' => 6, 'message' => 'Expected 5 columns, found 3.'],
        ], session('import_errors'));

        $this->assertSame(0, Question::count());
        $this->assertSame(0, Choice::count());
    }

    public function test_the_error_page_lists_the_problems(): void
    {
        $this->actingAs($this->teacher)
            ->from(route('teacher.questions.import', $this->exam))
            ->followingRedirects()
            ->post(route('teacher.questions.import.store', $this->exam), ['file' => $this->csv(self::HEADER."\nLonely,a,,,")])
            ->assertSee('Nothing was imported')
            ->assertSee('A question needs at least two options (found 1).');
    }

    public function test_too_long_text_is_refused(): void
    {
        $this->import(self::HEADER."\n".str_repeat('q', 2001).",a,".str_repeat('b', 501).",,");

        $messages = array_column(session('import_errors'), 'message');
        $this->assertContains('The question field must not be greater than 2000 characters.', $messages);
        $this->assertContains('The option B field must not be greater than 500 characters.', $messages);
        $this->assertSame(0, Question::count());
    }

    public function test_wrong_header_and_empty_files_are_reported(): void
    {
        $this->import("question,a,b\nQ,x,y");
        $this->assertSame(1, session('import_errors')[0]['row']);
        $this->assertStringStartsWith('Wrong header', session('import_errors')[0]['message']);

        $this->import('');
        $this->assertStringStartsWith('The file is empty', session('import_errors')[0]['message']);

        $this->import(self::HEADER."\n");
        $this->assertSame('The file has a header but no data rows.', session('import_errors')[0]['message']);

        $this->assertSame(0, Question::count());
    }

    public function test_more_than_the_row_limit_is_refused(): void
    {
        $this->import(self::HEADER."\n".str_repeat("Q,a,b,,\n", 201));

        $this->assertSame('Too many rows: the limit is 200 per file.', session('import_errors')[0]['message']);
        $this->assertSame(0, Question::count());
    }

    public function test_the_upload_must_be_a_csv_file(): void
    {
        $this->actingAs($this->teacher)
            ->post(route('teacher.questions.import.store', $this->exam), ['file' => UploadedFile::fake()->create('questions.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors(['file' => 'The file must be a .csv file.']);

        $this->actingAs($this->teacher)
            ->post(route('teacher.questions.import.store', $this->exam), [])
            ->assertSessionHasErrors(['file' => 'Choose a CSV file to import.']);
    }

    // ── Helpers ────────────────────────────────────────────

    private function import(string $content): void
    {
        $this->actingAs($this->teacher)
            ->post(route('teacher.questions.import.store', $this->exam), ['file' => $this->csv($content)]);
    }

    private function csv(string $content, string $name = 'questions.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }
}
