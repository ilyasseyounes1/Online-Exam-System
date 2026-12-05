<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class UpdatePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        // EXAM-23: Any signed-in user may change their own password.
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            // "current_password" is a built in laravel rule: it checks the value
            // against the signed-in user's stored hash.
            'current_password' => ['required', 'string', 'current_password'],

            // "confirmed" requires a matching "password_confirmation" field.
            'password' => ['required', 'string', 'confirmed', 'different:current_password', Password::min(8)],
        ];
    }

    public function messages(): array
    {
        return [
            'current_password.current_password' => 'The current password is incorrect.',
            'password.different' => 'The new password must be different from the current one.',
        ];
    }
}
