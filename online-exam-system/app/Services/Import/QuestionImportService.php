<?php

namespace App\Services\Import;

use App\Models\Exam;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use SplFileInfo;

/**
 * EXAM-17: append QCM questions from the README template to a draft exam.
 *
 *   question,option_a,option_b,option_c,option_d
 *
 * Rules:
 *   - Every row is checked BEFORE anything is saved. One bad row → nothing saved,
 *     and each problem is reported with its spreadsheet row number.
 *   - A row needs a question and at least two non-blank options (blank ones are skipped).
 *   - Each question is single-answer, worth 1 point, with NO correct option marked:
 *     the teacher marks it in the editor, and publishing refuses until they do.
 *   - Questions are appended after the existing ones, all in one transaction.
 */
class QuestionImportService
{
    public const HEADER = ['question', 'option_a', 'option_b', 'option_c', 'option_d'];

    public const OPTION_COLUMNS = ['option_a', 'option_b', 'option_c', 'option_d'];

    public const MAX_ROWS = 200;

    public function __construct(private CsvReader $reader)
    {
    }

    /**
     * @return array{imported: int, errors: list<array{row: int, message: string}>}
     */
    public function import(Exam $exam, SplFileInfo|string $file): array
    {
        ['rows' => $rows, 'errors' => $errors] = $this->reader->read($file, self::HEADER, self::MAX_ROWS);

        if ($rows !== []) {
            $errors = array_merge($errors, $this->validate($rows));
        }

        if ($errors !== []) {
            usort($errors, fn ($a, $b) => $a['row'] <=> $b['row']);

            return ['imported' => 0, 'errors' => $errors];
        }

        $imported = DB::transaction(fn () => $this->save($exam, $rows), 3);

        return ['imported' => $imported, 'errors' => []];
    }

    /**
     * @param  array<int, array<string, string>>  $rows
     * @return list<array{row: int, message: string}>
     */
    private function validate(array $rows): array
    {
        $errors = [];

        foreach ($rows as $rowNumber => $row) {
            $validator = Validator::make($row, [
                'question' => ['required', 'string', 'max:2000'],
                'option_a' => ['nullable', 'string', 'max:500'],
                'option_b' => ['nullable', 'string', 'max:500'],
                'option_c' => ['nullable', 'string', 'max:500'],
                'option_d' => ['nullable', 'string', 'max:500'],
            ], [], [
                'option_a' => 'option A', 'option_b' => 'option B',
                'option_c' => 'option C', 'option_d' => 'option D',
            ]);

            foreach ($validator->errors()->all() as $message) {
                $errors[] = ['row' => $rowNumber, 'message' => $message];
            }

            $options = $this->options($row);

            if (count($options) < 2) {
                $errors[] = ['row' => $rowNumber, 'message' => 'A question needs at least two options (found '.count($options).').'];
            }

            $seen = [];
            foreach ($options as $option) {
                $key = mb_strtolower($option);
                if (isset($seen[$key])) {
                    $errors[] = ['row' => $rowNumber, 'message' => "Option \"{$option}\" appears twice."];
                }
                $seen[$key] = true;
            }
        }

        return $errors;
    }

    /** @param array<int, array<string, string>> $rows */
    private function save(Exam $exam, array $rows): int
    {
        // Same lock as ExamController::update(): the exam cannot be published or edited meanwhile.
        $lockedExam = Exam::query()->whereKey($exam->getKey())->lockForUpdate()->firstOrFail();

        if ($lockedExam->status !== 'draft') {
            throw ValidationException::withMessages(['file' => 'Questions can only be imported into a draft exam.']);
        }
        Gate::authorize('update', $lockedExam);

        $position = (int) $lockedExam->questions()->max('position');

        foreach ($rows as $row) {
            $question = $lockedExam->questions()->create([
                'prompt' => $row['question'],
                'type' => 'single',
                'points' => 1,
                'position' => ++$position,
            ]);

            foreach ($this->options($row) as $index => $text) {
                $question->choices()->create([
                    'text' => $text,
                    'is_correct' => false,
                    'position' => $index + 1,
                ]);
            }
        }

        return count($rows);
    }

    /**
     * Non-blank options, in column order.
     *
     * @return list<string>
     */
    private function options(array $row): array
    {
        return array_values(array_filter(
            array_map(fn ($column) => $row[$column] ?? '', self::OPTION_COLUMNS),
            fn ($text) => $text !== ''
        ));
    }
}
