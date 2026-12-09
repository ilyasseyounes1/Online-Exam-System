<div class="page-header">
    <h1>{{ $title }}</h1>
    <button type="submit" form="account-form" class="btn btn-primary">
        {{ $submitLabel }}
    </button>
</div>

<form id="account-form" method="POST" action="{{ $action }}">
    @csrf
    @if ($httpMethod !== 'POST')
        @method($httpMethod)
    @endif

    <section class="card form-card">
        <h2 class="card-title">Account details</h2>

        <div class="form-grid">
            <div class="field">
                <label for="name">Name</label>
                <input id="name" name="name" type="text"
                       value="{{ old('name', $account?->name) }}" required>
                @error('name') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            <div class="field">
                <label for="email">Email</label>
                <input id="email" name="email" type="email"
                       value="{{ old('email', $account?->email) }}" required>
                @error('email') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            @isset($groups)
                @php($selectedGroupId = old('group_id', $account?->group_id))
                <div class="field">
                    <label for="group_id">Group</label>
                    <select id="group_id" name="group_id">
                        <option value="">No group</option>
                        @foreach ($groups as $group)
                            <option value="{{ $group->id }}"
                                    @selected((string) $selectedGroupId === (string) $group->id)>
                                {{ $group->code }} - {{ $group->name }}
                            </option>
                        @endforeach
                    </select>
                    @error('group_id') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            @endisset

            <div class="field">
                <label for="password">
                    Password
                    @if ($account)
                        <span>(leave blank to keep the current password)</span>
                    @endif
                </label>
                <input id="password" name="password" type="password"
                       @required($account === null)>
                @error('password') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            <div class="field">
                <label for="password_confirmation">Confirm password</label>
                <input id="password_confirmation" name="password_confirmation" type="password">
            </div>
        </div>
    </section>
</form>

<div class="actions">
    <a href="{{ $backUrl }}" class="link-action">Back to accounts</a>
</div>
