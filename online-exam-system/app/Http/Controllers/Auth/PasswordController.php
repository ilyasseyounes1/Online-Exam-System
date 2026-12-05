<?php

namespace App\Http\Controllers\Auth;

use App\Http\Requests\UpdatePasswordRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class PasswordController
{
    public function edit(): View
    {
        return view('account.password', ['title' => 'Account']);
    }

    public function update(UpdatePasswordRequest $request): RedirectResponse
    {
        $user = $request->user();

        // EXAM-23: Store only the hash, never the plain password.
        $user->password = Hash::make($request->validated('password'));
        $user->save();

        // give the current session a new idd after a credential change.
        $request->session()->regenerate();

        return to_route('account.password.edit')
            ->with('status', 'Your password has been changed. Use it the next time you sign in.');
    }
}
