<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use Illuminate\Http\Request;
use Illuminate\View\View;

// EXAM-19: the author sees the questions exactly as a student would.
// Read only: no attempt, no answer, and is_correct is never loaded.
class ExamPreviewController extends Controller
{
    public function show(Request $request, Exam $exam): View
    {
        $layout = $request->query('layout');
        if (! is_string($layout) || ! array_key_exists($layout, Exam::ANSWER_LAYOUTS)) {
            $layout = $exam->answer_layout;
        }

        // Same columns as the student attempt page (Student\ExamController::show).
        $exam->load([
            'questions' => fn ($query) => $query->select(['id', 'exam_id', 'prompt', 'type', 'points', 'position']),
            'questions.choices' => fn ($query) => $query->select(['id', 'question_id', 'text', 'position'])->orderBy('position'),
        ]);

        return view('teacher.previewExam', [
            'exam' => $exam,
            'layout' => $layout,
            'canEdit' => $request->user()->can('update', $exam),
        ]);
    }
}
