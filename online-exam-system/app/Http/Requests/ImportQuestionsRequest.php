<?php

namespace App\Http\Requests;

use App\Models\Exam;
use Illuminate\Foundation\Http\FormRequest;

// EXAM-17: the uploaded question CSV (the teacher who owns the draft).
class ImportQuestionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $exam = $this->route('exam');

        return $exam instanceof Exam && $this->user()?->can('update', $exam) === true;
    }

    public function rules(): array
    {
        return [
            // txt: some browsers send .csv as text/plain.
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'Choose a CSV file to import.',
            'file.mimes' => 'The file must be a .csv file.',
            'file.max' => 'The file must not be larger than 2 MB.',
        ];
    }
}
