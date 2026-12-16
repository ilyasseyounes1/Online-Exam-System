<x-exam-layout :title="$title">
    <div class="page-header">
        <h1>{{ $exam->title }}</h1>
    </div>

    {{-- EXAM-9: the deadline comes from the server and never changes on refresh.
         EXAM-30 will turn this into a live countdown using data-deadline. --}}
    <div class="card exam-timer"
         data-deadline="{{ $attempt->deadline_at->toIso8601String() }}"
         data-seconds-remaining="{{ $attempt->secondsRemaining() }}">
        <strong>Deadline:</strong>
        <time datetime="{{ $attempt->deadline_at->toIso8601String() }}">{{ $attempt->deadline_at->format('g:i A') }}</time>
    </div>

    @if ($exam->instructions)
        <div class="card exam-instructions">
            <h2>Instructions</h2>
            <p>{{ $exam->instructions }}</p>
        </div>
    @endif

    @foreach ($exam->questions as $question)
        <article class="card exam-question">
            <h2>{{ $question->prompt }}</h2>
            <p>{{ $question->points }} {{ $question->points === 1 ? 'point' : 'points' }}</p>
            <ol>
                @foreach ($question->choices as $choice)
                    <li>{{ $choice->text }}</li>
                @endforeach
            </ol>
        </article>
    @endforeach
</x-exam-layout>
