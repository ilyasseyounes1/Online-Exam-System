<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// EXAM-16: the uploaded student CSV (admin only).
class ImportStudentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    public function rules(): array
    {
        return [
            // txt: some browsers send .csv as text/plain. 2 MB is far above 2000 rows.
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
