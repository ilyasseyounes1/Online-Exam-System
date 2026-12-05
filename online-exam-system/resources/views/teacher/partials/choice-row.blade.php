{{-- One choice: [correct radio/checkbox] [text] [remove] --}}
<div class="choice-row" style="display:flex; gap:8px; align-items:center; margin-bottom:8px;">
    <input class="choice-correct"
           type="{{ $type === 'single' ? 'radio' : 'checkbox' }}"
           name="questions[{{ $qi }}][correct][]"
           value="{{ $ci }}"
           @checked($checked)>

    <input class="choice-text" type="text"
           name="questions[{{ $qi }}][choices][{{ $ci }}][text]"
           value="{{ $text }}" placeholder="Choice text" style="flex:1">

    <button type="button" class="btn choice-remove">✕</button>
</div>
