<?php

namespace App\Services\Import;

use App\Models\Group;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use SplFileInfo;

/**
 * EXAM-16: import students from the README template.
 *
 *   first_name,last_name,apogee,academic_email,birth_year,group_code
 *
 * Rules:
 *   - Every row is checked BEFORE anything is saved. One bad row → nothing saved,
 *     and each problem is reported with its spreadsheet row number.
 *   - Students are matched by Apogée. New → created with the initial password
 *     apogee@birthYear. Existing → name, email, birth year and group updated,
 *     password KEPT (a student who changed it keeps the new one).
 *   - All writes happen in one transaction.
 */
class StudentImportService
{
    public const HEADER = ['first_name', 'last_name', 'apogee', 'academic_email', 'birth_year', 'group_code'];

    public function __construct(private CsvReader $reader)
    {
    }

    /**
     * @return array{created: int, updated: int, unchanged: int, errors: list<array{row: int, message: string}>}
     */
    public function import(SplFileInfo|string $file): array
    {
        ['rows' => $rows, 'errors' => $errors] = $this->reader->read($file, self::HEADER);

        if ($rows !== []) {
            $errors = array_merge($errors, $this->validate($rows));
        }

        if ($errors !== []) {
            usort($errors, fn ($a, $b) => $a['row'] <=> $b['row']);

            return ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'errors' => $errors];
        }

        return DB::transaction(fn () => $this->save($rows), 3) + ['errors' => []];
    }

    /**
     * @param  array<int, array<string, string>>  $rows
     * @return list<array{row: int, message: string}>
     */
    private function validate(array $rows): array
    {
        $errors = [];
        $add = function (int $row, string $message) use (&$errors) {
            $errors[] = ['row' => $row, 'message' => $message];
        };

        $groupCodes = Group::query()->pluck('code')->map(fn ($c) => strtoupper($c))->all();
        $maxYear = (int) now()->year;

        // 1. Each row on its own.
        foreach ($rows as $rowNumber => $row) {
            $validator = Validator::make($row, [
                'first_name' => ['required', 'string', 'max:100'],
                'last_name' => ['required', 'string', 'max:100'],
                'apogee' => ['required', 'regex:/^[0-9]{4,20}$/'],
                'academic_email' => ['required', 'email', 'max:255'],
                'birth_year' => ['required', 'integer', 'between:1900,'.$maxYear],
                'group_code' => ['required', 'string'],
            ], [
                'apogee.regex' => 'The Apogée must contain only digits (4 to 20).',
            ], [
                'first_name' => 'first name', 'last_name' => 'last name', 'apogee' => 'Apogée',
                'academic_email' => 'academic email', 'birth_year' => 'birth year', 'group_code' => 'group code',
            ]);

            foreach ($validator->errors()->all() as $message) {
                $add($rowNumber, $message);
            }

            if ($row['group_code'] !== '' && ! in_array(strtoupper($row['group_code']), $groupCodes, true)) {
                $add($rowNumber, "Unknown group \"{$row['group_code']}\". Create it before importing.");
            }
        }

        // 2. Duplicates inside the file.
        foreach (['apogee' => 'Apogée', 'academic_email' => 'email'] as $column => $label) {
            $seen = [];
            foreach ($rows as $rowNumber => $row) {
                $key = strtolower($row[$column]);
                if ($key === '') {
                    continue;
                }
                if (isset($seen[$key])) {
                    $add($rowNumber, "Duplicate {$label} {$row[$column]} (already on row {$seen[$key]}).");
                } else {
                    $seen[$key] = $rowNumber;
                }
            }
        }

        // 3. Conflicts with accounts already in the database.
        $byApogee = User::query()->whereIn('apogee', array_column($rows, 'apogee'))->get()->keyBy('apogee');
        $byEmail = User::query()
            ->whereIn('email', array_map('strtolower', array_column($rows, 'academic_email')))
            ->get()
            ->keyBy(fn (User $u) => strtolower($u->email));

        foreach ($rows as $rowNumber => $row) {
            $existing = $byApogee->get($row['apogee']);

            if ($existing && $existing->role !== 'student') {
                $add($rowNumber, "Apogée {$row['apogee']} belongs to a non-student account.");
            }

            $owner = $byEmail->get(strtolower($row['academic_email']));
            if ($owner && $owner->apogee !== $row['apogee']) {
                $add($rowNumber, "Email {$row['academic_email']} is already used by another account.");
            }
        }

        return $errors;
    }

    /**
     * @param  array<int, array<string, string>>  $rows
     * @return array{created: int, updated: int, unchanged: int}
     */
    private function save(array $rows): array
    {
        $groups = Group::query()->lockForUpdate()->get()->keyBy(fn (Group $g) => strtoupper($g->code));
        $created = 0;
        $updated = 0;

        foreach ($rows as $row) {
            $student = User::query()->where('apogee', $row['apogee'])->lockForUpdate()->first()
                ?? new User(['apogee' => $row['apogee']]);

            $student->name = $row['first_name'].' '.$row['last_name'];
            $student->email = strtolower($row['academic_email']);
            $student->role = 'student';
            $student->birth_year = (int) $row['birth_year'];
            $student->group_id = $groups[strtoupper($row['group_code'])]->id;

            if (! $student->exists) {
                // Hashed by the User "hashed" cast.
                $student->password = User::initialStudentPassword($row['apogee'], (int) $row['birth_year']);
                $created++;
            } elseif ($student->isDirty()) {
                $updated++;
            }

            $student->save();
        }

        return ['created' => $created, 'updated' => $updated, 'unchanged' => count($rows) - $created - $updated];
    }
}
