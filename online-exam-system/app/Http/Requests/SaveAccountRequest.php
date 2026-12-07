<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    public function rules(): array
    {
        $account = $this->route('student') ?? $this->route('teacher');
        $emailRule = Rule::unique('users', 'email');

        if ($account instanceof User) {
            $emailRule->ignore($account);
        }

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', $emailRule],
            'password' => [
                $this->isMethod('post') ? 'required' : 'nullable',
                'string',
                'min:8',
                'confirmed',
            ],
        ];

        if ($this->routeIs('admin.students.*')) {
            $rules['group_id'] = ['nullable', 'integer', 'exists:groups,id'];
        }

        return $rules;
    }
}
