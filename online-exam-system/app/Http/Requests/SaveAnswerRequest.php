<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// EXAM-12: body of PUT /student/exams/{exam}/answers/{question}.
class SaveAnswerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // ownership and deadline are checked in the controller
    }

    public function rules(): array
    {
        return [
            'choice_ids' => ['present', 'array', 'max:50'],
            'choice_ids.*' => ['integer', 'distinct'],
        ];
    }

    /** @return array<int, int> */
    public function choiceIds(): array
    {
        return array_map('intval', $this->input('choice_ids', []));
    }
}
