{{-- EXAM-19: answer cards, a grid of large lettered tiles. Same inputs as the classic layout. --}}
<div class="exam-choices exam-choices-cards">
    @foreach ($question->choices as $choice)
        <label class="exam-choice exam-card">
            @include('exams.partials.choice-input')
            <span class="exam-card-letter" aria-hidden="true">{{ chr(65 + $loop->index) }}</span>
            <span class="exam-card-text">{{ $choice->text }}</span>
        </label>
    @endforeach
</div>
