<x-exam-layout :title="$title">
    <div class="page-header">
        <h1>{{ $exam->title }}</h1>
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
