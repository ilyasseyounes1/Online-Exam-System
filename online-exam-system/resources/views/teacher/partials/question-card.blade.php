@php
    // $q is the question data. If missing, use an empty question with 4 empty choices.
    $q       = $q ?? [];
    $type    = $q['type'] ?? 'single';
    $choices = $q['choices'] ?? [['text' => ''], ['text' => ''], ['text' => ''], ['text' => '']];
    $correct = array_map('intval', $q['correct'] ?? []);
@endphp

<div class="card form-card question-card" data-question>

    {{-- ===== HEADER: always visible (click on it to open/close) ===== --}}
    <div class="q-header">
        <span class="q-arrow">▼</span>
        <strong class="q-number">Question</strong>

        {{-- Short preview of the question text (filled by JavaScript) --}}
        <span class="q-preview"></span>

        {{-- Type and points (filled by JavaScript) --}}
        <span class="q-meta"></span>

        <button type="button" class="btn remove-question">Remove</button>
    </div>

    {{-- ===== BODY: hidden when the question is collapsed ===== --}}
    <div class="q-body">
        <div class="form-grid">
            {{-- Question text --}}
            <div class="field field-full">
                <label>Question</label>
                <textarea class="q-prompt" name="questions[{{ $qi }}][prompt]" rows="2">{{ $q['prompt'] ?? '' }}</textarea>
            </div>

            {{-- Type --}}
            <div class="field">
                <label>Type</label>
                <select class="q-type" name="questions[{{ $qi }}][type]">
                    <option value="single"   @selected($type === 'single')>Single answer</option>
                    <option value="multiple" @selected($type === 'multiple')>Multiple answers</option>
                </select>
            </div>

            {{-- Points --}}
            <div class="field">
                <label>Points</label>
                <input class="q-points" type="number" min="1"
                       name="questions[{{ $qi }}][points]" value="{{ $q['points'] ?? 1 }}">
            </div>

            {{-- Choices --}}
            <div class="field field-full">
                <label>Choices <small>(tick the correct answer(s))</small></label>

                <div class="choices">
                    @foreach($choices as $ci => $choice)
                        @include('teacher.partials.choice-row', [
                            'qi'      => $qi,
                            'ci'      => $ci,
                            'type'    => $type,
                            'text'    => $choice['text'] ?? '',
                            'checked' => in_array($ci, $correct, true),
                        ])
                    @endforeach
                </div>

                <button type="button" class="btn add-choice">+ Add choice</button>
            </div>
        </div>
    </div>
</div>
