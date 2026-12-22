{{-- EXAM-19: classic layout, one choice per line. --}}
<div class="exam-choices">
    @foreach ($question->choices as $choice)
        <label class="exam-choice">
            @include('exams.partials.choice-input')
            <span>{{ $choice->text }}</span>
        </label>
    @endforeach
</div>
