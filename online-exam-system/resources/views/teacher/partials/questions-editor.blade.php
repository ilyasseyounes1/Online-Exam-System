@php
    // After a validation error, restore what the teacher typed (old input).
    // Otherwise use the questions passed by the page ([] on create, DB data on edit).
    $items = old('questions') ? array_values(old('questions')) : $initialQuestions;
@endphp

<style>
    /* One question card */
    .question-card { margin-bottom: 12px; }

    /* Header: arrow | number | preview | meta | remove button */
    .q-header {
        display: flex;
        align-items: center;
        gap: 12px;
        cursor: pointer;          /* the whole header is clickable */
        user-select: none;
    }
    .q-arrow   { transition: transform .15s; font-size: 12px; }
    .q-number  { white-space: nowrap; }
    .q-preview {
        flex: 1;                  /* takes the free space */
        min-width: 0;             /* needed so the text can be cut */
        overflow: hidden;
        text-overflow: ellipsis;  /* long text ends with "…" */
        white-space: nowrap;
        color: #64748b;
    }
    .q-meta { white-space: nowrap; font-size: 13px; color: #64748b; }

    /* Body (open by default) */
    .q-body { margin-top: 16px; }

    /* Collapsed state */
    .question-card.is-collapsed .q-body  { display: none; }
    .question-card.is-collapsed .q-arrow { transform: rotate(-90deg); }

    /* One line of a choice: [radio/checkbox] [text] [✕] */
    .choice-row { display: flex; align-items: center; gap: 8px; margin-bottom: 8px; }
    .choice-row .choice-text { flex: 1; }

    .btn:disabled { opacity: .5; cursor: not-allowed; }
</style>

<div class="page-header section-gap">
    <h2 class="section-title">Questions</h2>

    {{-- Open / close every question at once --}}
    <div>
        <button type="button" id="expand-all"   class="btn">Expand all</button>
        <button type="button" id="collapse-all" class="btn">Collapse all</button>
    </div>
</div>

{{-- All errors about questions in one place --}}
@php
    $questionErrors = collect($errors->messages())
        ->filter(fn ($messages, $key) => str_starts_with($key, 'questions'))
        ->flatten()->unique();
@endphp
@foreach($questionErrors as $message)
    <p class="field-error">{{ $message }}</p>
@endforeach

{{-- The list where question cards live --}}
<div id="questions-list">
    @forelse($items as $qi => $q)
        @include('teacher.partials.question-card', ['qi' => $qi, 'q' => $q])
    @empty
        {{-- No questions yet: show one empty card --}}
        @include('teacher.partials.question-card', ['qi' => 0, 'q' => []])
    @endforelse
</div>

{{-- Blank question used by JavaScript when clicking "Add question".
     __Q__ is a placeholder index, replaced by the script. --}}
<template id="question-template">
    @include('teacher.partials.question-card', ['qi' => '__Q__', 'q' => []])
</template>

<div class="actions">
    <button type="button" id="add-question" class="btn btn-primary btn-button">Add question</button>
</div>

<script>
    const MIN_CHOICES = 2;
    const MAX_CHOICES = 10;

    // true if the page has validation errors: in that case we keep every question open
    // so the teacher can see what is wrong
    const HAS_ERRORS = @json($errors->any());

    const list        = document.getElementById('questions-list');
    const template    = document.getElementById('question-template');
    const addQuestion = document.getElementById('add-question');

    // ---------- OPEN / CLOSE ----------

    // Open (true) or close (false) one question card
    function setOpen(card, open) {
        card.classList.toggle('is-collapsed', !open);
    }

    // Open or close all cards
    function setAllOpen(open) {
        list.querySelectorAll('[data-question]').forEach(card => setOpen(card, open));
    }

    // ---------- HEADER TEXT ----------

    // Update the preview text and the "Single · 1 pt" label of a card
    function updateHeader(card) {
        const text   = card.querySelector('.q-prompt').value.trim();
        const type   = card.querySelector('.q-type').value;
        const points = card.querySelector('.q-points').value || 0;

        card.querySelector('.q-preview').textContent = text || '(empty question)';
        card.querySelector('.q-meta').textContent =
            (type === 'single' ? 'Single' : 'Multiple') + ' · ' + points + ' pt';
    }

    // ---------- INDEXES ----------

    // Rewrite all indexes so they are always 0,1,2... with no gaps.
    // Called after every add / remove.
    function renumber() {
        const cards = list.querySelectorAll('[data-question]');

        cards.forEach((card, qi) => {
            card.querySelector('.q-number').textContent = 'Question ' + (qi + 1);

            // questions[X][...]  ->  questions[qi][...]
            card.querySelectorAll('[name]').forEach(el => {
                el.name = el.name.replace(/^questions\[[^\]]*\]/, `questions[${qi}]`);
            });

            // Choices of this question
            const rows = card.querySelectorAll('.choice-row');
            rows.forEach((row, ci) => {
                row.querySelector('.choice-correct').value = ci;
                row.querySelector('.choice-text').name = `questions[${qi}][choices][${ci}][text]`;
                row.querySelector('.choice-remove').disabled = rows.length <= MIN_CHOICES;
            });

            // Hide "Add choice" when the maximum is reached
            card.querySelector('.add-choice').style.display = rows.length >= MAX_CHOICES ? 'none' : '';

            // Keep at least one question
            card.querySelector('.remove-question').disabled = cards.length <= 1;
        });
    }

    // ---------- TYPE (radio / checkbox) ----------

    // Radio for "single", checkbox for "multiple"
    function applyType(card) {
        const isSingle = card.querySelector('.q-type').value === 'single';
        const inputs   = card.querySelectorAll('.choice-correct');

        inputs.forEach(input => input.type = isSingle ? 'radio' : 'checkbox');

        // Single answer: keep only the first ticked choice
        if (isSingle) {
            let alreadyFound = false;
            inputs.forEach(input => {
                if (input.checked && alreadyFound) input.checked = false;
                if (input.checked) alreadyFound = true;
            });
        }
    }

    // ---------- EVENTS ----------

    // Add a question
    addQuestion.addEventListener('click', () => {
        list.appendChild(template.content.cloneNode(true));

        const card = list.lastElementChild;   // the card we just added
        renumber();
        updateHeader(card);
        setOpen(card, true);                  // a new question is open

        // Scroll to it and focus the text area, ready to type
        card.scrollIntoView({ behavior: 'smooth', block: 'center' });
        card.querySelector('.q-prompt').focus();
    });

    // Expand all / Collapse all
    document.getElementById('expand-all').addEventListener('click',   () => setAllOpen(true));
    document.getElementById('collapse-all').addEventListener('click', () => setAllOpen(false));

    // Clicks inside the questions list (event delegation)
    list.addEventListener('click', (event) => {
        const card = event.target.closest('[data-question]');
        if (!card) return;

        // Remove a question (must be checked BEFORE the header click below)
        if (event.target.classList.contains('remove-question')) {
            card.remove();
            renumber();
            return;
        }

        // Click on the header = open / close
        if (event.target.closest('.q-header')) {
            setOpen(card, card.classList.contains('is-collapsed'));
            return;
        }

        // Add a choice: copy the first row and clear it
        if (event.target.classList.contains('add-choice')) {
            const row = card.querySelector('.choice-row').cloneNode(true);
            row.querySelector('.choice-text').value = '';
            row.querySelector('.choice-correct').checked = false;
            card.querySelector('.choices').appendChild(row);
            renumber();
        }

        // Remove a choice
        if (event.target.classList.contains('choice-remove')) {
            event.target.closest('.choice-row').remove();
            renumber();
        }
    });

    // Type changed (single <-> multiple)
    list.addEventListener('change', (event) => {
        const card = event.target.closest('[data-question]');
        if (!card) return;

        if (event.target.classList.contains('q-type')) {
            applyType(card);
            updateHeader(card);
        }
    });

    // Typing in the question text or the points: update the header live
    list.addEventListener('input', (event) => {
        const card = event.target.closest('[data-question]');
        if (!card) return;

        if (event.target.classList.contains('q-prompt') ||
            event.target.classList.contains('q-points')) {
            updateHeader(card);
        }
    });

    // ---------- INITIAL SETUP ----------
    list.querySelectorAll('[data-question]').forEach(card => {
        applyType(card);
        updateHeader(card);
    });
    renumber();

    // On load: collapse everything, except when there are errors or only one question
    const cardCount = list.querySelectorAll('[data-question]').length;
    setAllOpen(HAS_ERRORS || cardCount <= 1);
</script>
