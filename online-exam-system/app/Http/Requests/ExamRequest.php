<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ExamRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'instructions' => ['nullable', 'string'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'groups' => ['nullable', 'array'],
            'groups.*' => ['string', 'in:' . implode(',', \App\Models\Exam::GROUPS)],
            'questions' => ['sometimes', 'array'],
            'questions.*.prompt' => ['required', 'string'],
            'questions.*.type' => ['required', 'string', 'in:single,multiple'],
            'questions.*.points' => ['required', 'integer', 'min:1'],
            'questions.*.choices' => ['required', 'array', 'min:2'],
            'questions.*.choices.*.text' => ['required', 'string'],
            'questions.*.correct' => ['nullable', 'array'],
            'questions.*.correct.*' => ['integer'],
        ];
    }
}
