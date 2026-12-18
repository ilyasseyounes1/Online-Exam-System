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

    {{-- EXAM-30: the questions as a form. Saving the answers comes in EXAM-12.
         Only ids, prompts and choice texts reach the page: never is_correct. --}}
    <form class="exam-form" data-exam-form onsubmit="return false" novalidate>
        @forelse ($exam->questions as $question)
            @php($inputType = $question->type === 'multiple' ? 'checkbox' : 'radio')
            <fieldset class="card exam-question" id="question-{{ $question->id }}">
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
                                   value="{{ $choice->id }}">
                            <span>{{ $choice->text }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
        @empty
            <div class="card exam-empty">
                <p>This exam has no questions.</p>
            </div>
        @endforelse
    </form>

    <div class="card exam-time-up" data-timer-expired hidden>
        <h2>Time is up</h2>
        <p>Your attempt is closed. Returning to My Exams…</p>
        <a class="btn btn-primary" href="{{ route('student.exams.index') }}">Back to My Exams</a>
    </div>
</x-exam-layout>
