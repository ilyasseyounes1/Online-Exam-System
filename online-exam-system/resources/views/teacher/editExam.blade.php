<x-exam-layout :title="$title">
    <div class="page-header">
        <h1>Edit exam</h1>
        <button type="submit" form="exam-form" class="btn btn-primary btn-button">Save draft</button>
    </div>

    @if(session('status'))
        <p class="flash">{{ session('status') }}</p>
    @endif

    <form id="exam-form" method="POST" action="{{ route('teacher.update',$exam->id) }}">
        @csrf
        @method('PUT')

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

                <div class="field field-full">
                    <label for="instructions">Instructions</label>
                    <textarea id="instructions" name="instructions" rows="3">{{ old('instructions', $exam->instructions) }}</textarea>
                </div>
            </div>
        </section>
    </form>

    <h2 class="section-title section-gap">Questions</h2>

    <div class="card">
        <table class="table">
            <thead>
                <tr>
                    <th>Question</th>
                    <th>Points</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td colspan="3" class="empty">Save the draft first, then you can add questions.</td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="actions">
        <button type="button" class="btn btn-primary btn-button" disabled>Add question</button>
        <a href="#" class="link-action ">Import CSV</a>
        <a href="#" class="link-action  push-right">Preview as student</a>
    </div>
</x-exam-layout>
