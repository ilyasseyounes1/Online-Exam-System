<?php

use Illuminate\Support\Facades\DB;
class ExamQuestionController extends Controller
{
    //  * Vérifier que l'utilisateur peut modifier l'examen.
    private function checkExamAccess(Exam $exam): void
    {
        abort_unless((int) $exam->creator_id === (int) auth()->id(),403,'Vous ne pouvez pas modifier cet examen.');

        abort_unless($exam->status === 'draft',403,'Seuls les examens en brouillon peuvent être modifiés.');
    }


    











    //  * Afficher l'éditeur des questions.
    public function edit(Exam $exam)
    {
        $this->checkExamAccess($exam);

        $exam->load([
            'questions' => fn ($query) => $query->orderBy('position'),
            'questions.choices' => fn ($query) => $query->orderBy('position'),
        ]);

        return view('exams.questions.edit', compact('exam'));
    }

    //   Enregistrer les questions et les propositions.

    public function update(Request $request, Exam $exam)
    {
        $this->checkExamAccess($exam);

        $validated = $request->validate([
            'questions' => ['nullable', 'array'],

            'questions.*.id' => ['nullable', 'integer'],
            'questions.*.prompt' => ['nullable', 'string', 'max:5000'],

            'questions.*.type' => ['required','in:single,multiple',],

            'questions.*.points' => ['required','integer','min:1',],

            'questions.*.choices' => ['nullable', 'array'],

            'questions.*.choices.*.id' => ['nullable','integer',],

            'questions.*.choices.*.text' => ['nullable','string','max:2000',],

            'questions.*.choices.*.is_correct' => ['sometimes','accepted',],]);

        $questions = $validated['questions'] ?? [];


        //  * Vérifier les bonnes réponses.
        //  * En brouillon :
        //  * - single : zéro ou une bonne réponse ;
        //  * - multiple : zéro ou plusieurs bonnes réponses.

        foreach ($questions as $qIndex => $questionData) {
            $choices = $questionData['choices'] ?? [];

            $correctCount = collect($choices)->filter(fn ($choice) => isset($choice['is_correct']))->count();

            if ($questionData['type'] === 'single' && $correctCount > 1) {
                throw ValidationException::withMessages([
                    "questions.$qIndex.choices" =>
                        'Une question à choix unique ne peut avoir qu’une seule bonne réponse.',]);
            }
        }

        DB::transaction(function () use ($exam, $questions) {

            $savedQuestionIds = [];

            foreach ($questions as $qPosition => $questionData) {

                // Modifier une question existante ou en créer une.
                if (!empty($questionData['id'])) {
                    $question = $exam->questions()
                        ->findOrFail($questionData['id']);
                } else {
                    $question = new Question();
                    $question->exam_id = $exam->id;
                }

                $question->prompt = $questionData['prompt'] ?? null;
                $question->type = $questionData['type'];
                $question->points = $questionData['points'];
                $question->position = $qPosition;
                $question->save();

                $savedQuestionIds[] = $question->id;

                $savedChoiceIds = [];

                $choices = $questionData['choices'] ?? [];

                foreach ($choices as $cPosition => $choiceData) {

                    // Modifier une proposition existante ou en créer une.
                    if (!empty($choiceData['id'])) {
                        $choice = $question->choices()
                            ->findOrFail($choiceData['id']);
                    } else {
                        $choice = new Choice();
                        $choice->question_id = $question->id;
                    }

                    $choice->text = $choiceData['text'] ?? null;

                    // Une case non cochée n'est pas envoyée par le navigateur.
                    $choice->is_correct =isset($choiceData['is_correct']);

                    $choice->position = $cPosition;
                    $choice->save();
                    $savedChoiceIds[] = $choice->id;
                }

                // Supprimer les propositions retirées du formulaire.
                if (count($savedChoiceIds) > 0) {
                    $question->choices()->whereNotIn('id', $savedChoiceIds)->delete();
                } else {
                    $question->choices()->delete();
                }
            }

            // Supprimer les questions retirées du formulaire.
            if (count($savedQuestionIds) > 0) {
                $exam->questions()->whereNotIn('id', $savedQuestionIds)->delete();
            } else {
                $exam->questions()->delete();
            }
        });

        return redirect()
            ->route('exams.questions.edit', $exam)->with('success', 'Les questions ont été enregistrées avec succès.');
    }
}
