<?php

namespace App\Http\Requests;

use App\Models\Exam;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExamRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        if ($this->isMethod('post')) {
            return $user->role === 'teacher';
        }

        $exam = $this->route('exam');

        return $exam instanceof Exam && $user->can('update', $exam);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $endsAtRules = ['nullable', 'date_format:Y-m-d\TH:i'];

        if ($this->filled('starts_at') && $this->filled('ends_at')) {
            $endsAtRules[] = 'after:starts_at';
        }

        return [
            'title' => ['required', 'string', 'max:255'],
            'instructions' => ['nullable', 'string'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
            'starts_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'ends_at' => $endsAtRules,
            'answer_layout' => ['sometimes', 'string', Rule::in(array_keys(Exam::ANSWER_LAYOUTS))],
            'groups' => ['nullable', 'array'],
            'groups.*' => ['required', 'integer', 'distinct', 'exists:groups,id'],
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
