{{-- EXAM-19: the exam as students see it. Nothing here is saved and no answer is marked correct. --}}
<x-exam-layout :title="'Preview: '.$exam->title">
    <div class="page-header">
        <h1>{{ $exam->title }}</h1>
        @if ($canEdit)
            <a href="{{ route('teacher.edit', $exam) }}" class="btn">Back to the exam</a>
        @endif
    </div>

    <div class="card preview-banner" role="note">
        <p><strong>Student preview.</strong> Answers you pick here are not saved, and correct answers are hidden.</p>
        <nav class="preview-layouts" aria-label="Answer layout">
            @foreach (\App\Models\Exam::ANSWER_LAYOUTS as $value => $label)
                <a href="{{ route('teacher.preview', [$exam, 'layout' => $value]) }}" class="btn btn-secondary"
                   @if ($layout === $value) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    </div>

    @if ($exam->duration_minutes)
        <p class="form-hint">Students will have {{ $exam->duration_minutes }} minutes.</p>
    @endif

    @if ($exam->instructions)
        <div class="card exam-instructions">
            <h2>Instructions</h2>
            <p>{{ $exam->instructions }}</p>
        </div>
    @endif

    {{-- No data-exam-form: the autosave and timer scripts do not run here. --}}
    <div class="exam-preview">
        @forelse ($exam->questions as $question)
            @include('exams.partials.question', [
                'number' => $loop->iteration,
                'total' => $loop->count,
                'layout' => $layout,
                'chosen' => [],
                'saveUrl' => null,
            ])
        @empty
            <div class="card exam-empty">
                <p>This exam has no questions yet.</p>
            </div>
        @endforelse
    </div>
</x-exam-layout>
