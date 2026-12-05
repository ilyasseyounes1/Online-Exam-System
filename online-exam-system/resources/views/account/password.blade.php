<x-exam-layout :title="$title">
    <div class="page-header">
        <h1>Account</h1>
    </div>

    <section class="card form-card form-narrow">
        <h2 class="card-title">Change password</h2>

        <p class="form-hint">
            Changing your password is optional. You can keep using your current password.
        </p>

        @if (session('status'))
            <p class="alert-success" role="status">{{ session('status') }}</p>
        @endif

        <form method="POST" action="{{ route('account.password.update') }}" novalidate>
            @csrf
            @method('PUT')

            <div class="field">
                <label for="current_password">Current password</label>
                <input id="current_password" type="password" name="current_password"
                       autocomplete="current-password" required
                       @error('current_password') aria-invalid="true" aria-describedby="current_password-error" @enderror>
                @error('current_password')
                    <p id="current_password-error" class="field-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="field">
                <label for="password">New password</label>
                <input id="password" type="password" name="password"
                       autocomplete="new-password" minlength="8" required
                       @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                @error('password')
                    <p id="password-error" class="field-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="field">
                <label for="password_confirmation">Confirm new password</label>
                <input id="password_confirmation" type="password" name="password_confirmation"
                       autocomplete="new-password" required>
            </div>

            <div class="actions">
                <button type="submit" class="btn btn-primary btn-button">Update password</button>
                <a href="{{ route('dashboard') }}" class="link-action">Cancel</a>
            </div>
        </form>
    </section>
</x-exam-layout>
