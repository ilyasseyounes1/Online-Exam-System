<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\Group;
use App\Models\Question;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class ExamPublicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_publication_creates_unique_enrollment_snapshots_for_selected_groups(): void
    {
        $teacher = User::factory()->teacher()->create();
        $groupA = Group::factory()->create(['code' => 'PUB-A', 'name' => 'Publication A']);
        $groupB = Group::factory()->create(['code' => 'PUB-B', 'name' => 'Publication B']);
        $studentA = User::factory()->student($groupA)->create();
        $studentA2 = User::factory()->student($groupA)->create();
        $studentB = User::factory()->student($groupB)->create();
        $studentB2 = User::factory()->student($groupB)->create();
        User::factory()->teacher()->create(['group_id' => $groupA->id]);
        $exam = $this->readyExam($teacher, [$groupA, $groupB]);

        $this->actingAs($teacher)
            ->patch(route('teacher.publish', $exam))
            ->assertRedirect(route('teacher.index'));

        $this->assertDatabaseHas('exams', [
            'id' => $exam->id,
            'status' => 'open',
        ]);
        $this->assertNotNull($exam->fresh()->published_at);
        $this->assertDatabaseCount('enrollments', 4);

        foreach ([
            [$studentA, $groupA],
            [$studentA2, $groupA],
            [$studentB, $groupB],
            [$studentB2, $groupB],
        ] as [$student, $group]) {
            $this->assertDatabaseHas('enrollments', [
                'exam_id' => $exam->id,
                'student_id' => $student->id,
                'group_id' => $group->id,
            ]);
        }

        $this->assertSame(
            4,
            Enrollment::query()->where('exam_id', $exam->id)->distinct('student_id')->count('student_id')
        );
    }

    public function test_database_rejects_duplicate_enrollment_for_the_same_exam_and_student(): void
    {
        $teacher = User::factory()->teacher()->create();
        $group = Group::factory()->create(['code' => 'UNIQUE', 'name' => 'Unique Enrollment']);
        $student = User::factory()->student($group)->create();
        $exam = $this->readyExam($teacher, [$group]);

        Enrollment::factory()->snapshotFor($exam, $student, $group)->create();

        try {
            Enrollment::factory()->snapshotFor($exam, $student, $group)->create();
            $this->fail('The database accepted a duplicate exam/student enrollment.');
        } catch (QueryException) {
            $this->assertDatabaseCount('enrollments', 1);
        }
    }

    public function test_exam_without_groups_cannot_be_published(): void
    {
        $teacher = User::factory()->teacher()->create();
        $exam = $this->readyExam($teacher);

        $this->publishExpectingError($teacher, $exam, 'groups');

        $this->assertDraftWithoutEnrollments($exam);
    }

    public function test_exam_without_questions_cannot_be_published(): void
    {
        $teacher = User::factory()->teacher()->create();
        $group = Group::factory()->create(['code' => 'NO-Q', 'name' => 'No Questions']);
        $exam = $this->readyExam($teacher, [$group], false);

        $this->publishExpectingError($teacher, $exam, 'questions');

        $this->assertDraftWithoutEnrollments($exam);
    }

    public function test_question_statement_must_not_be_empty(): void
    {
        $teacher = User::factory()->teacher()->create();
        $group = Group::factory()->create(['code' => 'BLANK-Q', 'name' => 'Blank Question']);
        $exam = $this->readyExam($teacher, [$group]);
        $exam->questions()->firstOrFail()->update(['prompt' => '   ']);

        $this->publishExpectingError($teacher, $exam, 'questions');

        $this->assertDraftWithoutEnrollments($exam);
    }

    public function test_question_requires_at_least_two_choices(): void
    {
        $teacher = User::factory()->teacher()->create();
        $group = Group::factory()->create(['code' => 'ONE-C', 'name' => 'One Choice']);
        $exam = $this->readyExam($teacher, [$group]);
        $question = $exam->questions()->firstOrFail();
        $question->choices()->where('is_correct', false)->delete();

        $this->publishExpectingError($teacher, $exam, 'questions');

        $this->assertDraftWithoutEnrollments($exam);
    }

    public function test_choice_text_must_not_be_empty(): void
    {
        $teacher = User::factory()->teacher()->create();
        $group = Group::factory()->create(['code' => 'EMPTY-C', 'name' => 'Empty Choice']);
        $exam = $this->readyExam($teacher, [$group]);
        $exam->questions()->firstOrFail()->choices()->firstOrFail()->update(['text' => '  ']);

        $this->publishExpectingError($teacher, $exam, 'questions');

        $this->assertDraftWithoutEnrollments($exam);
    }

    public function test_multiple_answer_question_requires_a_correct_choice(): void
    {
        $teacher = User::factory()->teacher()->create();
        $group = Group::factory()->create(['code' => 'NO-ANS', 'name' => 'No Answer']);
        $exam = $this->readyExam($teacher, [$group]);
        $question = $exam->questions()->firstOrFail();
        $question->update(['type' => 'multiple']);
        $question->choices()->update(['is_correct' => false]);

        $this->publishExpectingError($teacher, $exam, 'questions');

        $this->assertDraftWithoutEnrollments($exam);
    }

    public function test_single_answer_question_rejects_multiple_correct_choices(): void
    {
        $teacher = User::factory()->teacher()->create();
        $group = Group::factory()->create(['code' => 'MULTI-S', 'name' => 'Multiple Single Answers']);
        $exam = $this->readyExam($teacher, [$group]);
        $question = $exam->questions()->firstOrFail();
        $question->choices()->update(['is_correct' => true]);

        $this->publishExpectingError($teacher, $exam, 'questions');

        $this->assertDraftWithoutEnrollments($exam);
    }

    public function test_multiple_answer_question_with_at_least_one_correct_choice_can_be_published(): void
    {
        $teacher = User::factory()->teacher()->create();
        $group = Group::factory()->create(['code' => 'MULTI-M', 'name' => 'Multiple Answers']);
        $exam = $this->readyExam($teacher, [$group]);
        $question = $exam->questions()->firstOrFail();
        $question->update(['type' => 'multiple']);
        $question->choices()->update(['is_correct' => true]);

        $this->actingAs($teacher)
            ->patch(route('teacher.publish', $exam))
            ->assertRedirect(route('teacher.index'));

        $this->assertSame('open', $exam->fresh()->status);
    }

    public function test_schedule_requires_positive_duration_and_both_dates_in_order(): void
    {
        $teacher = User::factory()->teacher()->create();
        $group = Group::factory()->create(['code' => 'SCHED', 'name' => 'Schedule']);
        $exam = $this->readyExam($teacher, [$group]);

        $exam->update(['duration_minutes' => null]);
        $this->publishExpectingError($teacher, $exam, 'duration_minutes');

        $exam->update(['duration_minutes' => 0]);
        $this->publishExpectingError($teacher, $exam, 'duration_minutes');

        $exam->update([
            'duration_minutes' => 30,
            'starts_at' => null,
        ]);
        $this->publishExpectingError($teacher, $exam, 'starts_at');

        $exam->update([
            'starts_at' => '2026-12-10 10:00:00',
            'ends_at' => null,
        ]);
        $this->publishExpectingError($teacher, $exam, 'ends_at');

        $exam->update([
            'ends_at' => '2026-12-10 10:00:00',
        ]);
        $this->publishExpectingError($teacher, $exam, 'ends_at');

        $exam->update([
            'ends_at' => '2026-12-10 09:59:00',
        ]);
        $this->publishExpectingError($teacher, $exam, 'ends_at');

        $this->assertDraftWithoutEnrollments($exam);
    }

    public function test_already_published_and_invalid_status_exams_cannot_be_published(): void
    {
        $teacher = User::factory()->teacher()->create();
        $published = Exam::factory()->for($teacher, 'creator')->published()->create();
        $publishedAt = $published->fresh()->published_at;

        $this->actingAs($teacher)
            ->patch(route('teacher.publish', $published))
            ->assertForbidden();

        $this->assertDatabaseHas('exams', [
            'id' => $published->id,
            'status' => 'open',
            'published_at' => $publishedAt,
        ]);
        $this->assertDatabaseMissing('enrollments', ['exam_id' => $published->id]);

        $invalid = Exam::factory()->for($teacher, 'creator')->create(['status' => 'archived']);

        $this->actingAs($teacher)
            ->patch(route('teacher.publish', $invalid))
            ->assertForbidden();

        $this->assertDatabaseHas('exams', [
            'id' => $invalid->id,
            'status' => 'archived',
            'published_at' => null,
        ]);
        $this->assertDatabaseMissing('enrollments', ['exam_id' => $invalid->id]);
    }

    public function test_published_exam_rejects_edit_question_group_and_republication_requests(): void
    {
        $teacher = User::factory()->teacher()->create();
        $groupA = Group::factory()->create(['code' => 'LOCK-A', 'name' => 'Locked A']);
        $groupB = Group::factory()->create(['code' => 'LOCK-B', 'name' => 'Locked B']);
        $exam = $this->readyExam($teacher, [$groupA]);
        $originalChoices = $exam->questions()->firstOrFail()->choices()
            ->orderBy('position')
            ->get(['text', 'is_correct'])
            ->toArray();

        $this->actingAs($teacher)
            ->patch(route('teacher.publish', $exam))
            ->assertRedirect(route('teacher.index'));

        $this->actingAs($teacher)
            ->put(route('teacher.update', $exam), [
                'title' => 'Changed title',
                'groups' => [$groupB->id],
                'questions' => [[
                    'prompt' => 'Changed question',
                    'type' => 'single',
                    'points' => 1,
                    'choices' => [['text' => 'A'], ['text' => 'B']],
                    'correct' => [1],
                ]],
            ])
            ->assertForbidden();

        $this->actingAs($teacher)
            ->put(route('teacher.update', $exam), [
                'title' => 'Ready exam',
                'instructions' => 'Changed instructions',
                'duration_minutes' => 60,
                'starts_at' => '2026-12-11T10:00',
                'ends_at' => '2026-12-11T11:00',
                'questions' => [],
            ])
            ->assertForbidden();

        $this->actingAs($teacher)
            ->patch(route('teacher.publish', $exam))
            ->assertForbidden();

        $this->assertDatabaseHas('exams', [
            'id' => $exam->id,
            'title' => 'Ready exam',
            'status' => 'open',
        ]);
        $this->assertSame([$groupA->id], $exam->fresh()->groups()->pluck('groups.id')->all());
        $freshExam = $exam->fresh();
        $this->assertSame('Which answer is correct?', $freshExam->questions()->firstOrFail()->prompt);
        $this->assertSame($originalChoices, $freshExam->questions()->firstOrFail()->choices()
            ->orderBy('position')
            ->get(['text', 'is_correct'])
            ->toArray());
        $this->assertSame(30, $freshExam->duration_minutes);
        $this->assertNull($freshExam->instructions);
        $this->assertSame('2026-12-10 10:00:00', $freshExam->starts_at->toDateTimeString());
        $this->assertSame('2026-12-10 11:00:00', $freshExam->ends_at->toDateTimeString());
        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_group_used_by_an_open_exam_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = User::factory()->teacher()->create();
        $group = Group::factory()->create(['code' => 'KEEP-GROUP', 'name' => 'Keep Group']);
        $exam = $this->readyExam($teacher, [$group]);

        $this->actingAs($teacher)
            ->patch(route('teacher.publish', $exam))
            ->assertRedirect(route('teacher.index'));

        $this->actingAs($admin)
            ->from(route('groupe.index'))
            ->delete(route('groupe.destroy', $group))
            ->assertRedirect(route('groupe.index'))
            ->assertSessionHasErrors('group');

        $this->assertDatabaseHas('groups', ['id' => $group->id]);
        $this->assertSame([$group->id], $exam->fresh()->groups()->pluck('groups.id')->all());
    }

    public function test_published_enrollment_keeps_the_original_group_after_student_reassignment(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = User::factory()->teacher()->create();
        $oldGroup = Group::factory()->create(['code' => 'SNAP-A', 'name' => 'Snapshot A']);
        $newGroup = Group::factory()->create(['code' => 'SNAP-B', 'name' => 'Snapshot B']);
        $student = User::factory()->student($oldGroup)->create();
        $exam = $this->readyExam($teacher, [$oldGroup]);

        $this->actingAs($teacher)->patch(route('teacher.publish', $exam));

        $this->actingAs($admin)
            ->put(route('admin.students.update', $student), [
                'name' => $student->name,
                'email' => $student->email,
                'password' => '',
                'password_confirmation' => '',
                'group_id' => $newGroup->id,
            ])
            ->assertRedirect(route('admin.students.show', $student));

        $this->assertSame($newGroup->id, $student->fresh()->group_id);
        $this->assertDatabaseHas('enrollments', [
            'exam_id' => $exam->id,
            'student_id' => $student->id,
            'group_id' => $oldGroup->id,
        ]);
    }

    public function test_failed_enrollment_insert_rolls_back_publication_and_prior_enrollments(): void
    {
        $teacher = User::factory()->teacher()->create();
        $group = Group::factory()->create(['code' => 'ROLLBACK', 'name' => 'Rollback']);
        $firstStudent = User::factory()->student($group)->create();
        $secondStudent = User::factory()->student($group)->create();
        $exam = $this->readyExam($teacher, [$group]);

        Enrollment::creating(function (Enrollment $enrollment) use ($secondStudent): void {
            if ($enrollment->student_id === $secondStudent->id) {
                throw new RuntimeException('Simulated enrollment insert failure.');
            }
        });

        try {
            $this->actingAs($teacher)
                ->from(route('teacher.index'))
                ->patch(route('teacher.publish', $exam))
                ->assertServerError();
        } finally {
            Enrollment::flushEventListeners();
        }

        $this->assertDraftWithoutEnrollments($exam);
        $this->assertDatabaseMissing('enrollments', [
            'exam_id' => $exam->id,
            'student_id' => $firstStudent->id,
        ]);
    }

    private function readyExam(User $teacher, array $groups = [], bool $withQuestion = true): Exam
    {
        $exam = Exam::factory()->for($teacher, 'creator')->create([
            'title' => 'Ready exam',
            'duration_minutes' => 30,
            'starts_at' => '2026-12-10 10:00:00',
            'ends_at' => '2026-12-10 11:00:00',
        ]);

        if ($groups !== []) {
            $exam->groups()->attach($groups);
        }

        if ($withQuestion) {
            Question::factory()->for($exam)->complete()->create([
                'prompt' => 'Which answer is correct?',
                'type' => 'single',
                'points' => 1,
                'position' => 1,
            ]);
        }

        return $exam;
    }

    private function publishExpectingError(User $teacher, Exam $exam, string $field): void
    {
        $response = $this->actingAs($teacher)
            ->from(route('teacher.index'))
            ->patch(route('teacher.publish', $exam))
            ->assertRedirect(route('teacher.index'));

        if ($field === 'questions') {
            $response->assertSessionHasErrors();
        } else {
            $response->assertSessionHasErrors($field);
        }

        $this->assertDraftWithoutEnrollments($exam);
    }

    private function assertDraftWithoutEnrollments(Exam $exam): void
    {
        $this->assertDatabaseHas('exams', [
            'id' => $exam->id,
            'status' => 'draft',
            'published_at' => null,
        ]);
        $this->assertDatabaseMissing('enrollments', ['exam_id' => $exam->id]);
    }
}
