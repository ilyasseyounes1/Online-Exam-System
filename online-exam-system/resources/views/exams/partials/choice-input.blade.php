{{-- EXAM-19: the one input both layouts share. --}}
<input type="{{ $inputType }}"
       name="answers[{{ $question->id }}]{{ $inputType === 'checkbox' ? '[]' : '' }}"
       value="{{ $choice->id }}"
       @checked(in_array($choice->id, $chosen, true))>
