{{-- EXAM-19: one question as students see it. Used by the attempt page and the teacher preview.
     Both layouts render the SAME inputs (name answers[question id], value = choice id), so saving,
     the unanswered counter and grading do not depend on the layout.
     Only ids, prompts and choice texts are given here: never is_correct.

     $question  Question with choices (id, text)
     $number    1-based position, $total number of questions
     $layout    'classic' | 'cards'
     $chosen    choice ids already saved (empty in the preview)
     $saveUrl   EXAM-12 autosave URL, or null in the preview (nothing is saved) --}}
@php($inputType = $question->type === 'multiple' ? 'checkbox' : 'radio')
<fieldset class="card exam-question" id="question-{{ $question->id }}"
          @if ($saveUrl) data-question data-save-url="{{ $saveUrl }}" @endif>
    <legend>
        <span class="exam-question-number">Question {{ $number }} of {{ $total }}</span>
        <span class="exam-question-prompt">{{ $question->prompt }}</span>
    </legend>
    <p class="exam-question-meta">
        {{ $question->points }} {{ (int) $question->points === 1 ? 'point' : 'points' }}
        @if ($inputType === 'checkbox')
            · Select all that apply
        @endif
    </p>

    @include($layout === 'cards' ? 'exams.partials.choices-cards' : 'exams.partials.choices-classic')

    @if ($saveUrl)
        {{-- EXAM-12: "Saving…", "Saved" or an error, read politely by screen readers. --}}
        <p class="exam-save-status" data-save-status aria-live="polite">
            {{ $chosen ? 'Saved' : '' }}
        </p>
    @endif
</fieldset>
