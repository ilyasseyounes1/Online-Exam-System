<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Http\Requests\ImportQuestionsRequest;
use App\Models\Exam;
use App\Services\Import\QuestionImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

// EXAM-17: append questions from the README CSV template to a draft exam.
class QuestionImportController extends Controller
{
    public function create(Exam $exam): View
    {
        return view('teacher.importQuestions', [
            'exam' => $exam,
            'header' => implode(',', QuestionImportService::HEADER),
            'maxRows' => QuestionImportService::MAX_ROWS,
        ]);
    }

    public function store(ImportQuestionsRequest $request, Exam $exam, QuestionImportService $importer): RedirectResponse
    {
        $result = $importer->import($exam, $request->file('file'));

        if ($result['errors'] !== []) {
            return to_route('teacher.questions.import', $exam)
                ->with('import_errors', $result['errors'])
                ->with('import_file', $request->file('file')->getClientOriginalName());
        }

        $count = $result['imported'];

        return to_route('teacher.edit', $exam)->with('status',
            $count.' '.($count === 1 ? 'question' : 'questions').' imported. '
            .'Mark the correct answer of each one before publishing.');
    }
}
