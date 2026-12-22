<x-exam-layout :title="$title">
    <div class="page-header">
        <h1>Edit exam</h1>
        <button type="submit" form="exam-form" class="btn btn-primary btn-button">Save changes</button>
    </div>

    @if(session('status'))
        <p class="flash">{{ session('status') }}</p>
    @endif

    <form id="exam-form" method="POST" action="{{ route('teacher.update', $exam->id) }}">
        @csrf
        @method('PUT')

        {{-- ===================== EXAM SETTINGS (unchanged) ===================== --}}
        <section class="card form-card">
            <h2 class="card-title">Exam settings</h2>

            <div class="form-grid">
                <div class="field">
                    <label for="title">Title</label>
                    <input id="title" type="text" name="title"
                           value="{{ old('title', $exam->title) }}" required>
                    @error('title') <p class="field-error">{{ $message }}</p> @enderror
                </div>

                <div class="field">
                    <label for="duration_minutes">Duration (minutes)</label>
                    <input id="duration_minutes" type="number" min="1" name="duration_minutes"
                           value="{{ old('duration_minutes', $exam->duration_minutes) }}">
                    @error('duration_minutes') <p class="field-error">{{ $message }}</p> @enderror
                </div>

                <div class="field">
                    <label>Groups</label>
                    <div class="chips">
                        @forelse($groups as $group)
                            <label class="chip">
                                <input type="checkbox" name="groups[]" value="{{ $group->id }}"
                                       @checked(in_array($group->id, (array) old('groups', $exam->groups->modelKeys())))>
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
                        <input type="datetime-local" name="starts_at" aria-label="Starts at"
                               value="{{ old('starts_at', $exam->starts_at?->format('Y-m-d\TH:i')) }}">
                        <span>→</span>
                        <input type="datetime-local" name="ends_at" aria-label="Ends at"
                               value="{{ old('ends_at', $exam->ends_at?->format('Y-m-d\TH:i')) }}">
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
                                       @checked(old('answer_layout', $exam->answer_layout) === $value)>
                                <span>{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('answer_layout') <p class="field-error">{{ $message }}</p> @enderror
                </div>

                <div class="field field-full">
                    <label for="instructions">Instructions</label>
                    <textarea id="instructions" name="instructions" rows="3">{{ old('instructions', $exam->instructions) }}</textarea>
                </div>
            </div>
        </section>

        {{-- ===================== QUESTIONS ===================== --}}
        @php
            // Convert the DB questions into the array format the partial expects
            $initialQuestions = $exam->questions->map(fn ($q) => [
                'prompt'  => $q->prompt,
                'type'    => $q->type,
                'points'  => $q->points,
                'choices' => $q->choices->map(fn ($c) => ['text' => $c->text])->all(),
                // indexes of the correct choices, e.g. [0, 2]
                'correct' => $q->choices->values()->filter(fn ($c) => $c->is_correct)->keys()->all(),
            ])->all();
        @endphp

        @include('teacher.partials.questions-editor', ['initialQuestions' => $initialQuestions])
    </form>

    <div class="actions">
        <a href="{{ route('teacher.questions.import', $exam) }}" class="link-action">Import CSV</a>
        <a href="{{ route('teacher.preview', $exam) }}" class="link-action push-right">Preview as student</a>
    </div>
</x-exam-layout>
