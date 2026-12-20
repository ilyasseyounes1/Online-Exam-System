<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ImportStudentsRequest;
use App\Services\Import\StudentImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

// EXAM-16: admin imports students from the README CSV template.
class StudentImportController extends Controller
{
    public function create(): View
    {
        return view('admin.accounts.students.import', [
            'header' => implode(',', StudentImportService::HEADER),
        ]);
    }

    public function store(ImportStudentsRequest $request, StudentImportService $importer): RedirectResponse
    {
        $result = $importer->import($request->file('file'));

        if ($result['errors'] !== []) {
            return to_route('admin.students.import')
                ->with('import_errors', $result['errors'])
                ->with('import_file', $request->file('file')->getClientOriginalName());
        }

        return to_route('admin.students.import')->with('import_result', $result);
    }
}
