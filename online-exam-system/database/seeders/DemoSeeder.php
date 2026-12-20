<?php

namespace Database\Seeders;

use App\Models\Group;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * EXAM-22: Fictional demo accounts and two groups.
 *
 * Repeatable: every record is matched on a stable identifier
 * (group code, staff email, student Apogée), so running the seeder
 * again updates instead of duplicating. Passwords are only set when
 * an account is first created, so a changed password is kept.
 */
class DemoSeeder extends Seeder
{
    public const STAFF_PASSWORD = 'LocalExam123!';

    public const GROUPS = [
        'ISI-M1-A' => 'Master ISI 1 - Group A',
        'ISI-M1-B' => 'Master ISI 1 - Group B',
    ];

    public const STAFF = [
        ['email' => 'admin@exam7.test',    'name' => 'Admin Demo',     'role' => 'admin'],
        ['email' => 'teacher@exam7.test',  'name' => 'Teacher Demo',   'role' => 'teacher'],
        ['email' => 'teacher2@exam7.test', 'name' => 'Teacher Demo 2', 'role' => 'teacher'],
    ];

    // Same columns as the student CSV template (EXAM-16). All fictional.
    public const STUDENTS = [
        ['first_name' => 'Sara',    'last_name' => 'Amrani',  'apogee' => '24012345', 'academic_email' => 'sara.amrani@example.edu',    'birth_year' => 2004, 'group_code' => 'ISI-M1-A'],
        ['first_name' => 'Youssef', 'last_name' => 'Benali',  'apogee' => '24012346', 'academic_email' => 'youssef.benali@example.edu', 'birth_year' => 2003, 'group_code' => 'ISI-M1-A'],
        ['first_name' => 'Salma',   'last_name' => 'Idrissi', 'apogee' => '24012347', 'academic_email' => 'salma.idrissi@example.edu',  'birth_year' => 2004, 'group_code' => 'ISI-M1-A'],
        ['first_name' => 'Omar',    'last_name' => 'Tazi',    'apogee' => '24020001', 'academic_email' => 'omar.tazi@example.edu',      'birth_year' => 2004, 'group_code' => 'ISI-M1-B'],
        ['first_name' => 'Hiba',    'last_name' => 'Alaoui',  'apogee' => '24020002', 'academic_email' => 'hiba.alaoui@example.edu',    'birth_year' => 2005, 'group_code' => 'ISI-M1-B'],
        // Leading zero on purpose: shows Apogée is stored as text.
        ['first_name' => 'Amine',   'last_name' => 'Fassi',   'apogee' => '02400789', 'academic_email' => 'amine.fassi@example.edu',    'birth_year' => 2003, 'group_code' => 'ISI-M1-B'],
    ];

    // Demo password format agreed in the dossier: apogee@birthYear.
    public static function initialStudentPassword(string $apogee, int $birthYear): string
    {
        return User::initialStudentPassword($apogee, $birthYear);
    }

    public function run(): void
    {
        DB::transaction(function () {
            $groups = $this->seedGroups();
            $this->seedStaff();
            $this->seedStudents($groups);
        });
    }

    /** @return array<string, Group> groups keyed by code */
    private function seedGroups(): array
    {
        $groups = [];

        foreach (self::GROUPS as $code => $name) {
            $groups[$code] = Group::updateOrCreate(['code' => $code], ['name' => $name]);
        }

        return $groups;
    }

    private function seedStaff(): void
    {
        foreach (self::STAFF as $row) {
            $user = User::firstOrNew(['email' => $row['email']]);
            $user->name = $row['name'];
            $user->role = $row['role'];

            if (! $user->exists) {
                $user->password = Hash::make(self::STAFF_PASSWORD);
            }

            $user->save();
        }
    }

    /** @param array<string, Group> $groups */
    private function seedStudents(array $groups): void
    {
        foreach (self::STUDENTS as $row) {
            // Students are identified by Apogée, like the CSV reimport.
            $user = User::firstOrNew(['apogee' => $row['apogee']]);
            $user->name = $row['first_name'].' '.$row['last_name'];
            $user->email = $row['academic_email'];
            $user->role = 'student';
            $user->birth_year = $row['birth_year'];
            $user->group_id = $groups[$row['group_code']]->id;

            if (! $user->exists) {
                $user->password = Hash::make(
                    self::initialStudentPassword($row['apogee'], $row['birth_year'])
                );
            }

            $user->save();
        }
    }
}
