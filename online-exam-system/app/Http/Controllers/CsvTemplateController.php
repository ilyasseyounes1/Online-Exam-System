<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\StreamedResponse;

// EXAM-36: the CSV templates documented in the README, as downloads.
// The files live in resources/csv-templates/ and a test keeps them equal to the README.
class CsvTemplateController extends Controller
{
    public function students(): StreamedResponse
    {
        return $this->download('students.csv', 'students-template.csv');
    }

    public function questions(): StreamedResponse
    {
        return $this->download('questions.csv', 'questions-template.csv');
    }

    private function download(string $file, string $downloadName): StreamedResponse
    {
        $content = file_get_contents(resource_path('csv-templates/'.$file));

        // The UTF-8 BOM makes Excel show accents correctly; the importers remove it.
        return response()->streamDownload(
            fn () => print("\xEF\xBB\xBF".$content),
            $downloadName,
            ['Content-Type' => 'text/csv; charset=UTF-8']
        );
    }
}
