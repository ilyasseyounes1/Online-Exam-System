<?php

namespace Tests\Feature;

use App\Models\Choice;
use App\Models\Exam;
use App\Models\Group;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * EXAM-36: downloadable CSV templates, and the edge cases of both import routes.
 */
class CsvTemplatesTest extends TestCase
{
    use RefreshDatabase;

    private const BOM = "\xEF\xBB\xBF";

    private User $admin;

    private User $teacher;

    private Exam $exam;

    private Group $group;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->admin = User::factory()->admin()->create();
        $this->teacher = User::factory()->teacher()->create();
        $this->exam = Exam::create(['creator_id' => $this->teacher->id, 'title' => 'Draft']);
        $this->group = Group::factory()->create(['code' => 'ISI-M1-A', 'name' => 'Master ISI 1 - Group A']);
    }

    // ── Downloads ──────────────────────────────────────────

    public function test_admin_downloads_the_student_template_as_utf8_csv(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.students.import.template'));

        $this->assertCsvDownload($response, 'students-template.csv',
            'first_name,last_name,apogee,academic_email,birth_year,group_code');
    }

    public function test_teacher_downloads_the_question_template_as_utf8_csv(): void
    {
        $response = $this->actingAs($this->teacher)->get(route('teacher.questions.import.template'));

        $this->assertCsvDownload($response, 'questions-template.csv',
            'question,option_a,option_b,option_c,option_d');
    }

    public function test_each_template_is_only_for_the_role_that_imports_it(): void
    {
        $student = User::factory()->student()->create();

        foreach ([$this->teacher, $student] as $user) {
            $this->actingAs($user)->get(route('admin.students.import.template'))->assertForbidden();
        }
        foreach ([$this->admin, $student] as $user) {
            $this->actingAs($user)->get(route('teacher.questions.import.template'))->assertForbidden();
        }

        auth()->logout();
        $this->get(route('admin.students.import.template'))->assertRedirect(route('login'));
        $this->get(route('teacher.questions.import.template'))->assertRedirect(route('login'));
    }

    public function test_both_import_pages_link_to_their_template(): void
    {
        $this->actingAs($this->admin)->get(route('admin.students.import'))
            ->assertSee(route('admin.students.import.template'), false);

        $this->actingAs($this->teacher)->get(route('teacher.questions.import', $this->exam))
            ->assertSee(route('teacher.questions.import.template'), false);
    }

    public function test_templates_are_the_samples_documented_in_the_readme(): void
    {
        preg_match_all('/```csv\n(.*?)```/s', file_get_contents(base_path('../README.md')), $blocks);

        $this->assertSame([
            file_get_contents(resource_path('csv-templates/students.csv')),
            file_get_contents(resource_path('csv-templates/questions.csv')),
        ], $blocks[1]);
    }

    // ── The templates import as they are ───────────────────

    public function test_the_downloaded_student_template_imports_successfully(): void
    {
        $template = $this->actingAs($this->admin)->get(route('admin.students.import.template'))->streamedContent();

        $this->importStudents($template)->assertSessionHas('import_result',
            ['created' => 1, 'updated' => 0, 'unchanged' => 0, 'errors' => []]);

        $this->assertDatabaseHas('users', [
            'apogee' => '24012345', 'email' => 'sara.amrani@example.edu', 'role' => 'student', 'group_id' => $this->group->id,
        ]);
    }

    public function test_the_downloaded_question_template_imports_successfully(): void
    {
        $template = $this->actingAs($this->teacher)->get(route('teacher.questions.import.template'))->streamedContent();

        $this->importQuestions($template)->assertRedirect(route('teacher.edit', $this->exam));

        $question = $this->exam->questions()->with('choices')->sole();
        $this->assertSame('What is the capital of Morocco?', $question->prompt);
        $this->assertSame(['Casablanca', 'Rabat', 'Marrakech', 'Fez'], $question->choices->sortBy('position')->pluck('text')->all());
    }

    // ── Edge cases, on both routes ─────────────────────────

    public function test_quoted_commas_and_blank_rows_work_on_both_routes(): void
    {
        $this->importStudents(implode("\n", [
            'first_name,last_name,apogee,academic_email,birth_year,group_code',
            '',
            '"Sara, Lina",Amrani,24012345,sara.amrani@example.edu,2004,ISI-M1-A',
            ',,,,,',
        ]))->assertSessionHas('import_result.created', 1);
        $this->assertDatabaseHas('users', ['apogee' => '24012345', 'name' => 'Sara, Lina Amrani']);

        $this->importQuestions(implode("\n", [
            'question,option_a,option_b,option_c,option_d',
            '',
            '"Which is true, in SQL?","SELECT reads, it never writes",DELETE reads,,',
            ',,,,',
        ]))->assertRedirect(route('teacher.edit', $this->exam));
        $question = $this->exam->questions()->with('choices')->sole();
        $this->assertSame('Which is true, in SQL?', $question->prompt);
        $this->assertSame('SELECT reads, it never writes', $question->choices->sortBy('position')->first()->text);
    }

    public function test_a_malformed_header_is_reported_on_row_1_for_both_routes(): void
    {
        $this->importStudents("first_name,last_name,apogee,email,birth_year,group_code\nSara,Amrani,24012345,s@example.edu,2004,ISI-M1-A");
        $this->assertSame(1, session('import_errors')[0]['row']);
        $this->assertStringContainsString('missing academic_email; unexpected email', session('import_errors')[0]['message']);

        $this->importQuestions("question,option_a,option_b,answer\nQ,a,b,a");
        $this->assertSame(1, session('import_errors')[0]['row']);
        $this->assertStringContainsString('missing option_c, option_d; unexpected answer', session('import_errors')[0]['message']);

        $this->assertSame(0, User::where('role', 'student')->count());
        $this->assertSame(0, Question::count());
    }

    public function test_an_invalid_student_file_leaves_existing_students_untouched(): void
    {
        $existing = User::factory()->student($this->group)->create([
            'name' => 'Old Name', 'apogee' => '24012345', 'email' => 'old@example.edu', 'birth_year' => 2004,
        ]);
        $before = Arr::only($existing->fresh()->getAttributes(), ['name', 'email', 'group_id', 'password', 'updated_at']);

        $this->importStudents(implode("\n", [
            'first_name,last_name,apogee,academic_email,birth_year,group_code',
            'New,Name,24012345,new@example.edu,2004,ISI-M1-A',   // row 2: a valid update…
            'Bad,Row,24099999,not-an-email,2004,ISI-M1-A',       // row 3: …but this row is wrong
        ]))->assertSessionMissing('import_result');

        $this->assertSame([['row' => 3, 'message' => 'The academic email field must be a valid email address.']], session('import_errors'));
        $this->assertSame($before, Arr::only($existing->fresh()->getAttributes(), ['name', 'email', 'group_id', 'password', 'updated_at']));
        $this->assertSame(1, User::where('role', 'student')->count());
    }

    public function test_an_invalid_question_file_leaves_existing_questions_untouched(): void
    {
        $existing = $this->exam->questions()->create(['prompt' => 'Kept', 'type' => 'single', 'points' => 2, 'position' => 1]);
        $existing->choices()->createMany([
            ['text' => 'Yes', 'is_correct' => true, 'position' => 1],
            ['text' => 'No', 'is_correct' => false, 'position' => 2],
        ]);

        $this->importQuestions(implode("\n", [
            'question,option_a,option_b,option_c,option_d',
            'Fine,a,b,,',            // row 2
            'Broken,only one,,,',    // row 3
        ]));

        $this->assertSame([['row' => 3, 'message' => 'A question needs at least two options (found 1).']], session('import_errors'));
        $this->assertSame(['Kept'], $this->exam->questions()->pluck('prompt')->all());
        $this->assertSame(2, Choice::count());
        $this->assertTrue($existing->choices()->where('text', 'Yes')->value('is_correct'));
    }

    // ── Helpers ────────────────────────────────────────────

    private function assertCsvDownload(TestResponse $response, string $filename, string $header): void
    {
        $response->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertDownload($filename);

        $content = $response->streamedContent();
        $this->assertStringStartsWith(self::BOM, $content);
        $this->assertTrue(mb_check_encoding($content, 'UTF-8'));
        $this->assertSame($header, strtok(substr($content, 3), "\n"));
    }

    private function importStudents(string $content): TestResponse
    {
        return $this->actingAs($this->admin)->post(route('admin.students.import.store'), [
            'file' => UploadedFile::fake()->createWithContent('students.csv', $content),
        ]);
    }

    private function importQuestions(string $content): TestResponse
    {
        return $this->actingAs($this->teacher)->post(route('teacher.questions.import.store', $this->exam), [
            'file' => UploadedFile::fake()->createWithContent('questions.csv', $content),
        ]);
    }
}
