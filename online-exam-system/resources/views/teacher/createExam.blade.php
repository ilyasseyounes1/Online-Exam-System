<x-exam-layout :title="$title">
    <div class="page-header">
        <h1>New exam</h1>
        {{-- Outside the form, linked with the form attribute --}}
        <button type="submit" form="exam-form" class="btn btn-primary btn-button">Save draft</button>
    </div>

    {{-- The form now contains the settings AND the questions --}}
    <form id="exam-form" method="POST" action="{{ route('teacher.store') }}">
        @csrf

        {{-- ===================== EXAM SETTINGS ===================== --}}
        <section class="card form-card">
            <h2 class="card-title">Exam settings</h2>

            <div class="form-grid">
                <div class="field">
                    <label for="title">Title</label>
                    <input id="title" type="text" name="title" value="{{ old('title') }}">
                    @error('title') <p class="field-error">{{ $message }}</p> @enderror
                </div>

                <div class="field">
                    <label for="duration_minutes">Duration (minutes)</label>
                    <input id="duration_minutes" type="number" min="1" name="duration_minutes"
                           value="{{ old('duration_minutes') }}" placeholder="30">
                    @error('duration_minutes') <p class="field-error">{{ $message }}</p> @enderror
                </div>

                <div class="field">
                    <label>Groups</label>
                    <div class="chips">
                        @forelse($groups as $group)
                            <label class="chip">
                                <input type="checkbox" name="groups[]" value="{{ $group->id }}"
                                       @checked(in_array($group->id, (array) old('groups', [])))>
                                <span>{{ $group->code }} - {{ $group->name }}</span>
                            </label>
                        @empty
                            <p class="empty">No groups are available. Create a group first.</p>
                        @endforelse
                    </div>
                    @error('groups') <p class="field-error">{{ $message }}</p> @enderror
                    @error('groups.*') <p class="field-error">{{ $message }}</p> @enderror
                </div>

                <div class="field">
                    <label>Exam window</label>
                    <div class="window">
                        <input type="datetime-local" name="starts_at" value="{{ old('starts_at') }}" aria-label="Starts at">
                        <span>→</span>
                        <input type="datetime-local" name="ends_at" value="{{ old('ends_at') }}" aria-label="Ends at">
                    </div>
                    @error('starts_at') <p class="field-error">{{ $message }}</p> @enderror
                    @error('ends_at') <p class="field-error">{{ $message }}</p> @enderror
                </div>

                {{-- EXAM-19: how students see the choices. --}}
                <div class="field">
                    <label>Answer layout</label>
                    <div class="chips">
                        @foreach (\App\Models\Exam::ANSWER_LAYOUTS as $value => $label)
                            <label class="chip">
                                <input type="radio" name="answer_layout" value="{{ $value }}"
                                       @checked(old('answer_layout', 'classic') === $value)>
                                <span>{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('answer_layout') <p class="field-error">{{ $message }}</p> @enderror
                </div>

                <div class="field field-full">
                    <label for="instructions">Instructions</label>
                    <textarea id="instructions" name="instructions" rows="3"
                              placeholder="Rules and information shown to students before they start">{{ old('instructions') }}</textarea>
                </div>
            </div>
        </section>

        @include('teacher.partials.questions-editor', ['initialQuestions' => []])
    </form>
</x-exam-layout>
