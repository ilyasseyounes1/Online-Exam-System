<x-exam-layout title="ajouter groupe">
    <div class="page-header">
        <h1>New group</h1>
        <button type="submit" form="group-form" class="btn btn-primary btn-button">Save group</button>
    </div>

    <form id="group-form" method="POST" action="{{ route('groupe.store') }}">
        @csrf

        <section class="card form-card">
            <h2 class="card-title">Group details</h2>

            <div class="form-grid">
                <div class="field">
                    <label for="code">Code</label>
                    <input id="code" type="text" name="code" value="{{ old('code') }}"
                           placeholder="ISI-M1-A" maxlength="20" >
                    @error('code') <p class="field-error">{{ $message }}</p> @enderror
                </div>

                <div class="field">
                    <label for="name">Name</label>
                    <input id="name" type="text" name="name" value="{{ old('name') }}"
                           placeholder="ISI M1 A" >
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>
    </form>

    <div class="actions">
        <a href="{{ route('groupe.index') }}" class="link-action">← Back to groups</a>
    </div>
</x-exam-layout>
