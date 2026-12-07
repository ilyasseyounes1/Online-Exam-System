<?php

namespace Tests\Feature;

use App\Models\Choice;
use App\Models\Exam;
use App\Models\Group;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExamQuestionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_exam_and_questions_are_created_once_with_groups_and_choices(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $group = Group::create(['code' => 'CS101', 'name' => 'Computer Science']);

        $this->actingAs($teacher)
            ->post(route('teacher.store'), [
                'title' => 'Question exam',
                'groups' => [$group->id],
                'questions' => [
                    [
                        'prompt' => 'Which is correct?',
                        'type' => 'single',
                        'points' => 2,
                        'choices' => [
                            ['text' => 'Wrong'],
                            ['text' => 'Right'],
                        ],
                        'correct' => [1],
                    ],
                ],
            ])
            ->assertRedirect(route('teacher.index'));

        $exam = Exam::where('title', 'Question exam')->firstOrFail();
        $question = $exam->questions()->firstOrFail();
        $choices = $question->choices()->orderBy('position')->get();

        $this->assertSame(1, Exam::where('creator_id', $teacher->id)->count());
        $this->assertCount(2, $choices);
        $this->assertSame(['Wrong', 'Right'], $choices->pluck('text')->all());
        $this->assertSame([false, true], $choices->pluck('is_correct')->all());
        $this->assertSame([$group->id], $exam->groups()->pluck('groups.id')->all());
    }

    public function test_updating_questions_is_atomic_and_omitting_them_preserves_existing_questions(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $exam = Exam::create([
            'creator_id' => $teacher->id,
            'title' => 'Existing exam',
        ]);
        $question = $exam->questions()->create([
            'prompt' => 'Keep me',
            'type' => 'single',
            'points' => 1,
            'position' => 1,
        ]);
        $question->choices()->create([
            'text' => 'Existing choice',
            'is_correct' => true,
            'position' => 1,
        ]);

        $this->actingAs($teacher)
            ->put(route('teacher.update', $exam), [
                'title' => 'Updated exam',
            ])
            ->assertRedirect(route('teacher.index'));

        $this->assertDatabaseHas('questions', [
            'id' => $question->id,
            'prompt' => 'Keep me',
        ]);
        $this->assertDatabaseHas('choices', [
            'question_id' => $question->id,
            'text' => 'Existing choice',
        ]);
    }
}
