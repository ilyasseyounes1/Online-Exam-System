<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * EXAM-16: Import students from CSV.
 */
class ImportStudentsTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = 'first_name,last_name,apogee,academic_email,birth_year,group_code';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->admin = User::factory()->admin()->create();
        Group::factory()->create(['code' => 'ISI-M1-A', 'name' => 'ISI Master 1 A']);
        Group::factory()->create(['code' => 'ISI-M1-B', 'name' => 'ISI Master 1 B']);
    }

    // ── Access ─────────────────────────────────────────────

    public function test_admin_sees_the_import_page_and_the_button_on_students(): void
    {
        $this->actingAs($this->admin)->get(route('admin.students.import'))
            ->assertOk()
            ->assertSee(self::HEADER)
            ->assertSee('enctype="multipart/form-data"', false);

        $this->actingAs($this->admin)->get(route('admin.students.index'))
            ->assertSee(route('admin.students.import'), false);
    }

    public function test_only_admin_can_open_or_post_the_import(): void
    {
        foreach ([User::factory()->teacher()->create(), User::factory()->student()->create()] as $user) {
            $this->actingAs($user)->get(route('admin.students.import'))->assertForbidden();
            $this->actingAs($user)->post(route('admin.students.import.store'), ['file' => $this->csv('')])
                ->assertForbidden();
        }

        $this->app['auth']->forgetGuards();
        $this->get(route('admin.students.import'))->assertRedirect(route('login'));
    }

    // ── Valid import ───────────────────────────────────────

    public function test_valid_file_creates_students_in_their_groups_with_initial_password(): void
    {
        $this->import(
            'Sara,Amrani,24012345,sara.amrani@example.edu,2004,ISI-M1-A',
            'Omar,Tazi,24020001,omar.tazi@example.edu,2004,ISI-M1-B',
        )->assertRedirect(route('admin.students.import'))
            ->assertSessionHas('import_result', ['created' => 2, 'updated' => 0, 'unchanged' => 0, 'errors' => []]);

        $sara = User::where('apogee', '24012345')->firstOrFail();
        $this->assertSame('Sara Amrani', $sara->name);
        $this->assertSame('sara.amrani@example.edu', $sara->email);
        $this->assertSame('student', $sara->role);
        $this->assertSame(2004, $sara->birth_year);
        $this->assertSame('ISI-M1-A', $sara->group->code);
        $this->assertSame('ISI-M1-B', User::where('apogee', '24020001')->first()->group->code);

        $this->assertNotSame('24012345@2004', $sara->password); // stored hashed
        $this->assertTrue(Hash::check('24012345@2004', $sara->password));
    }

    public function test_imported_student_can_sign_in_with_the_initial_password(): void
    {
        $this->import('Sara,Amrani,24012345,sara.amrani@example.edu,2004,ISI-M1-A');
        $this->app['auth']->forgetGuards();

        $this->post('/login', ['email' => 'sara.amrani@example.edu', 'password' => '24012345@2004'])
            ->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs(User::where('apogee', '24012345')->first());
    }

    public function test_reimport_updates_the_student_and_keeps_a_changed_password(): void
    {
        $this->import('Sara,Amrani,24012345,sara.amrani@example.edu,2004,ISI-M1-A');
        $sara = User::where('apogee', '24012345')->first();
        $sara->update(['password' => 'MyOwnPassword!1']);

        $this->import(
            'Sara,El Amrani,24012345,sara.amrani@example.edu,2004,ISI-M1-B', // new name and group
            'Youssef,Benali,24012346,youssef.benali@example.edu,2003,ISI-M1-A', // new student
        )->assertSessionHas('import_result', ['created' => 1, 'updated' => 1, 'unchanged' => 0, 'errors' => []]);

        $sara->refresh();
        $this->assertSame(1, User::where('apogee', '24012345')->count());
        $this->assertSame('Sara El Amrani', $sara->name);
        $this->assertSame('ISI-M1-B', $sara->group->code);
        $this->assertTrue(Hash::check('MyOwnPassword!1', $sara->password));
        $this->assertFalse(Hash::check('24012345@2004', $sara->password));
    }

    public function test_importing_the_same_file_twice_reports_unchanged(): void
    {
        $row = 'Sara,Amrani,24012345,sara.amrani@example.edu,2004,ISI-M1-A';
        $this->import($row);

        $this->import($row)
            ->assertSessionHas('import_result', ['created' => 0, 'updated' => 0, 'unchanged' => 1, 'errors' => []]);
        $this->assertSame(1, User::where('role', 'student')->count());
    }

    public function test_apogee_keeps_its_leading_zero(): void
    {
        $this->import('Amine,Fassi,02400789,amine.fassi@example.edu,2003,ISI-M1-B');

        $this->assertSame('02400789', User::where('email', 'amine.fassi@example.edu')->value('apogee'));
        $this->assertTrue(Hash::check('02400789@2003', User::where('apogee', '02400789')->value('password')));
    }

    public function test_excel_style_files_are_accepted(): void
    {
        // BOM + semicolons + Windows line endings + blank row + quoted value with a comma
        // + group code in lower case.
        $csv = "\xEF\xBB\xBF".str_replace(',', ';', self::HEADER)."\r\n"
            ."\"Salma, Imane\";Idrissi;24012347;salma.idrissi@example.edu;2004;isi-m1-a\r\n"
            ."\r\n"
            ."Hiba;Alaoui;24020002;HIBA.ALAOUI@example.edu;2005;ISI-M1-B\r\n";

        $this->actingAs($this->admin)
            ->post(route('admin.students.import.store'), ['file' => $this->csv($csv)])
            ->assertSessionHas('import_result', ['created' => 2, 'updated' => 0, 'unchanged' => 0, 'errors' => []]);

        $this->assertSame('Salma, Imane Idrissi', User::where('apogee', '24012347')->value('name'));
        $this->assertSame('hiba.alaoui@example.edu', User::where('apogee', '24020002')->value('email'));
    }

    public function test_windows_1252_accents_are_converted_to_utf8(): void
    {
        $csv = self::HEADER."\n".mb_convert_encoding('Hélène,Benjelloun,24099999,helene.b@example.edu,2004,ISI-M1-A', 'Windows-1252', 'UTF-8')."\n";

        $this->actingAs($this->admin)->post(route('admin.students.import.store'), ['file' => $this->csv($csv)]);

        $this->assertSame('Hélène Benjelloun', User::where('apogee', '24099999')->value('name'));
    }

    // ── Invalid files: nothing is saved ────────────────────

    public function test_unknown_group_reports_the_row_and_saves_nothing(): void
    {
        $this->import(
            'Sara,Amrani,24012345,sara.amrani@example.edu,2004,ISI-M1-A',  // row 2: valid
            'Omar,Tazi,24020001,omar.tazi@example.edu,2004,GI-M2',         // row 3: unknown group
        )->assertSessionHas('import_errors', [
            ['row' => 3, 'message' => 'Unknown group "GI-M2". Create it before importing.'],
        ]);

        $this->assertSame(0, User::where('role', 'student')->count()); // the valid row was not saved either
    }

    public function test_errors_page_lists_each_problem_with_its_row(): void
    {
        $this->import('Omar,Tazi,24020001,omar.tazi@example.edu,2004,GI-M2');

        $this->actingAs($this->admin)->get(route('admin.students.import'))
            ->assertSee('Nothing was imported')
            ->assertSee('students.csv')
            ->assertSeeInOrder(['<td>2</td>', 'Unknown group &quot;GI-M2&quot;'], false);
    }

    public function test_invalid_values_are_reported_per_row(): void
    {
        $response = $this->import(
            ',Amrani,24012345,sara.amrani@example.edu,2004,ISI-M1-A',     // row 2: no first name
            'Omar,Tazi,24A20001,omar.tazi@example.edu,2004,ISI-M1-A',     // row 3: Apogée not digits
            'Hiba,Alaoui,24020002,not-an-email,2004,ISI-M1-A',            // row 4: bad email
            'Amine,Fassi,24020003,amine.fassi@example.edu,1850,ISI-M1-A', // row 5: birth year
        );

        $rows = array_column(session('import_errors'), 'row');
        $this->assertSame([2, 3, 4, 5], $rows);
        $this->assertStringContainsString('Apogée must contain only digits', session('import_errors')[1]['message']);
        $response->assertSessionMissing('import_result');
        $this->assertSame(0, User::where('role', 'student')->count());
    }

    public function test_duplicates_inside_the_file_are_reported(): void
    {
        $this->import(
            'Sara,Amrani,24012345,sara.amrani@example.edu,2004,ISI-M1-A',
            'Sara,Copy,24012345,other@example.edu,2004,ISI-M1-A',         // row 3: same Apogée
            'Omar,Tazi,24020001,SARA.AMRANI@example.edu,2004,ISI-M1-A',   // row 4: same email
        );

        $this->assertSame([
            ['row' => 3, 'message' => 'Duplicate Apogée 24012345 (already on row 2).'],
            ['row' => 4, 'message' => 'Duplicate email SARA.AMRANI@example.edu (already on row 2).'],
        ], session('import_errors'));
        $this->assertSame(0, User::where('role', 'student')->count());
    }

    public function test_email_used_by_another_account_is_a_conflict(): void
    {
        User::factory()->teacher()->create(['email' => 'teacher@example.edu']);
        User::factory()->student()->create(['email' => 'sara.amrani@example.edu', 'apogee' => '11111111']);

        $this->import(
            'Sara,Amrani,24012345,sara.amrani@example.edu,2004,ISI-M1-A',
            'Teach,Er,24012399,teacher@example.edu,2004,ISI-M1-A',
        );

        $this->assertSame([
            ['row' => 2, 'message' => 'Email sara.amrani@example.edu is already used by another account.'],
            ['row' => 3, 'message' => 'Email teacher@example.edu is already used by another account.'],
        ], session('import_errors'));
    }

    public function test_apogee_of_a_non_student_account_is_refused(): void
    {
        User::factory()->teacher()->create(['apogee' => '24012345', 'email' => 't@example.edu']);

        $this->import('Sara,Amrani,24012345,sara.amrani@example.edu,2004,ISI-M1-A');

        $this->assertSame('Apogée 24012345 belongs to a non-student account.', session('import_errors')[0]['message']);
        $this->assertSame('teacher', User::where('apogee', '24012345')->value('role'));
    }

    public function test_wrong_header_is_reported_on_row_1(): void
    {
        $csv = "first_name,last_name,apogee,email,birth_year,group\nSara,Amrani,24012345,s@example.edu,2004,ISI-M1-A\n";

        $this->actingAs($this->admin)->post(route('admin.students.import.store'), ['file' => $this->csv($csv)]);

        $error = session('import_errors')[0];
        $this->assertSame(1, $error['row']);
        $this->assertStringContainsString('missing academic_email, group_code', $error['message']);
        $this->assertStringContainsString('unexpected email, group', $error['message']);
    }

    public function test_wrong_number_of_columns_is_reported(): void
    {
        $this->import('Sara,Amrani,24012345,sara.amrani@example.edu,2004');

        $this->assertSame([['row' => 2, 'message' => 'Expected 6 columns, found 5.']], session('import_errors'));
    }

    public function test_empty_file_and_header_only_file_are_reported(): void
    {
        $this->actingAs($this->admin)->post(route('admin.students.import.store'), ['file' => $this->csv("\n")]);
        $this->assertStringContainsString('The file is empty', session('import_errors')[0]['message']);

        $this->actingAs($this->admin)->post(route('admin.students.import.store'), ['file' => $this->csv(self::HEADER."\n")]);
        $this->assertSame([['row' => 2, 'message' => 'The file has a header but no data rows.']], session('import_errors'));
    }

    public function test_upload_must_be_a_csv_file(): void
    {
        $this->actingAs($this->admin)->post(route('admin.students.import.store'), [])
            ->assertSessionHasErrors(['file' => 'Choose a CSV file to import.']);

        $this->actingAs($this->admin)->post(route('admin.students.import.store'), [
            'file' => UploadedFile::fake()->create('photo.png', 10, 'image/png'),
        ])->assertSessionHasErrors(['file' => 'The file must be a .csv file.']);
    }

    // ── Helpers ────────────────────────────────────────────

    private function import(string ...$rows)
    {
        return $this->actingAs($this->admin)->post(route('admin.students.import.store'), [
            'file' => $this->csv(self::HEADER."\n".implode("\n", $rows)."\n"),
        ]);
    }

    private function csv(string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('students.csv', $content);
    }
}
