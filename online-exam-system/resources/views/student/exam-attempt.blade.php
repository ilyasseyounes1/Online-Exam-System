<x-exam-layout :title="$title">
    <div class="page-header">
        <h1>{{ $exam->title }}</h1>
    </div>

    {{-- EXAM-30: live countdown. The server sends the seconds left, so a refresh
         continues the same countdown (EXAM-9 fixed the deadline). The first value
         is rendered here, so the time is visible even without JavaScript. --}}
    <div class="card exam-timer is-{{ $attempt->timerState() }}"
         data-exam-timer
         data-deadline="{{ $attempt->deadline_at->toIso8601String() }}"
         data-seconds-remaining="{{ $attempt->secondsRemaining() }}"
         data-expire-url="{{ route('student.exams.expire', $exam) }}"
         data-expired-url="{{ route('student.exams.index') }}">
        <span class="exam-timer-label">Time left</span>
        <span class="exam-timer-value" data-timer-display>{{ $attempt->timeRemainingLabel() }}</span>
        <span class="exam-timer-deadline">
            Ends at <time datetime="{{ $attempt->deadline_at->toIso8601String() }}">{{ $attempt->deadline_at->format('g:i A') }}</time>
        </span>
        {{-- Read aloud by screen readers only at 5 min, 1 min and time up. --}}
        <span class="sr-only" aria-live="assertive" data-timer-announce></span>
    </div>

    @if ($exam->instructions)
        <div class="card exam-instructions">
            <h2>Instructions</h2>
            <p>{{ $exam->instructions }}</p>
        </div>
    @endif

    {{-- EXAM-30: the questions as a form. Only ids, prompts and choice texts reach
         the page: never is_correct.
         EXAM-12: each change is saved right away (PUT per question), and saved
         answers are checked again when the page is reloaded. --}}
    <form class="exam-form" data-exam-form onsubmit="return false" novalidate>
        @csrf
        @forelse ($exam->questions as $question)
            @php($inputType = $question->type === 'multiple' ? 'checkbox' : 'radio')
            @php($chosen = $selected[$question->id] ?? [])
            <fieldset class="card exam-question" id="question-{{ $question->id }}"
                      data-question
                      data-save-url="{{ route('student.exams.answers.save', [$exam, $question]) }}">
                <legend>
                    <span class="exam-question-number">Question {{ $loop->iteration }} of {{ $loop->count }}</span>
                    <span class="exam-question-prompt">{{ $question->prompt }}</span>
                </legend>
                <p class="exam-question-meta">
                    {{ $question->points }} {{ $question->points === 1 ? 'point' : 'points' }}
                    @if ($inputType === 'checkbox')
                        · Select all that apply
                    @endif
                </p>

                <div class="exam-choices">
                    @foreach ($question->choices as $choice)
                        <label class="exam-choice">
                            <input type="{{ $inputType }}"
                                   name="answers[{{ $question->id }}]{{ $inputType === 'checkbox' ? '[]' : '' }}"
                                   value="{{ $choice->id }}"
                                   @checked(in_array($choice->id, $chosen, true))>
                            <span>{{ $choice->text }}</span>
                        </label>
                    @endforeach
                </div>

                {{-- EXAM-12: "Saving…", "Saved" or an error, read politely by screen readers. --}}
                <p class="exam-save-status" data-save-status aria-live="polite">
                    {{ $chosen ? 'Saved' : '' }}
                </p>
            </fieldset>
        @empty
            <div class="card exam-empty">
                <p>This exam has no questions.</p>
            </div>
        @endforelse
    </form>

    <form method="POST" action="{{ route('student.exams.submit', $exam) }}" class="exam-submit-form">
        @csrf
        <p aria-live="polite">Unanswered questions: <strong data-unanswered>{{ $exam->questions->count() - count($selected) }}</strong></p>
        <button type="submit" class="btn btn-primary" data-submit-exam disabled>Submit exam</button>
    </form>

    <div class="card exam-time-up" data-timer-expired hidden>
        <h2>Time is up</h2>
        <p>Your attempt is closed. Returning to My Exams…</p>
        <a class="btn btn-primary" href="{{ route('student.exams.index') }}">Back to My Exams</a>
    </div>
</x-exam-layout>
