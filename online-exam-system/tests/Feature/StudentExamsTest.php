<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\Group;
use App\Models\Question;
use App\Models\User;
use DateTime;
use DateTimeZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentExamsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_my_exams_uses_enrollments_and_displays_only_exam_metadata(): void
    {
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->student()->create();
        $enrolledGroup = Group::factory()->create();
        $currentGroup = Group::factory()->create();
        $student->update(['group_id' => $currentGroup->id]);
        $now = $this->currentDateTime();

        $assignedExam = $this->publishedExam($teacher, [
            'title' => 'Assigned exam',
            'instructions' => 'Bring your student card.',
            'starts_at' => (clone $now)->modify('-1 hour'),
            'ends_at' => (clone $now)->modify('+1 hour'),
        ]);
        $unassignedExam = $this->publishedExam($teacher, [
            'title' => 'Current-group-only exam',
            'starts_at' => (clone $now)->modify('-1 hour'),
            'ends_at' => (clone $now)->modify('+1 hour'),
        ]);

        Enrollment::factory()->snapshotFor($assignedExam, $student, $enrolledGroup)->create();
        $unassignedExam->groups()->attach($currentGroup);

        Question::factory()->for($assignedExam)->complete()->create([
            'prompt' => 'Secret question prompt',
        ]);
        $assignedExam->questions()->firstOrFail()->choices()->update([
            'text' => 'Secret answer choice',
        ]);

        $response = $this->actingAs($student)
            ->get(route('student.exams.index'))
            ->assertOk()
            ->assertSee('Assigned exam')
            ->assertSee('Bring your student card.')
            ->assertSee($assignedExam->starts_at->format('M j, Y g:i A'))
            ->assertSee($assignedExam->ends_at->format('M j, Y g:i A'))
            ->assertSee('60 minutes')
            ->assertSee('Available')
            ->assertDontSee('Current-group-only exam')
            ->assertDontSee('Secret question prompt')
            ->assertDontSee('Secret answer choice');

        $this->assertSame(1, Enrollment::query()->where('exam_id', $assignedExam->id)->count());
        $this->assertDatabaseMissing('enrollments', [
            'exam_id' => $unassignedExam->id,
            'student_id' => $student->id,
        ]);
        $this->assertStringContainsString(
            route('student.exams.start', $assignedExam),
            $response->getContent()
        );
    }

    public function test_student_keeps_published_exam_after_group_change_but_new_group_members_get_no_retroactive_access(): void
    {
        $teacher = User::factory()->teacher()->create();
        $groupA = Group::factory()->create();
        $groupB = Group::factory()->create();
        $student = User::factory()->student($groupA)->create();
        $exam = $this->publishExamForGroup($teacher, $groupA, [
            'title' => 'Frozen group exam',
        ]);

        $this->assertDatabaseHas('enrollments', [
            'exam_id' => $exam->id,
            'student_id' => $student->id,
            'group_id' => $groupA->id,
        ]);

        $student->update(['group_id' => $groupB->id]);
        $newStudent = User::factory()->student($groupA)->create();

        $this->actingAs($student)
            ->get(route('student.exams.index'))
            ->assertOk()
            ->assertSee('Frozen group exam');

        $this->actingAs($newStudent)
            ->get(route('student.exams.index'))
            ->assertOk()
            ->assertSee('You have no assigned exams.')
            ->assertDontSee('Frozen group exam');

        $this->assertDatabaseMissing('enrollments', [
            'exam_id' => $exam->id,
            'student_id' => $newStudent->id,
        ]);
        $this->assertDatabaseHas('enrollments', [
            'exam_id' => $exam->id,
            'student_id' => $student->id,
            'group_id' => $groupA->id,
        ]);
    }

    public function test_student_without_enrollments_sees_a_friendly_empty_state(): void
    {
        $student = User::factory()->student()->create();

        $this->actingAs($student)
            ->get(route('student.exams.index'))
            ->assertOk()
            ->assertSee('You have no assigned exams.');
    }

    public function test_my_exams_shows_upcoming_available_and_closed_states_and_only_available_start_links(): void
    {
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->student()->create();
        $group = Group::factory()->create();
        $now = $this->currentDateTime();
        $upcoming = $this->enrolledExam($teacher, $student, $group, [
            'title' => 'Upcoming exam',
            'starts_at' => (clone $now)->modify('+1 day'),
            'ends_at' => (clone $now)->modify('+1 day +1 hour'),
        ]);
        $available = $this->enrolledExam($teacher, $student, $group, [
            'title' => 'Available exam',
            'starts_at' => (clone $now)->modify('-1 hour'),
            'ends_at' => (clone $now)->modify('+1 hour'),
        ]);
        $closed = $this->enrolledExam($teacher, $student, $group, [
            'title' => 'Closed exam',
            'starts_at' => (clone $now)->modify('-2 days'),
            'ends_at' => (clone $now)->modify('-1 day'),
        ]);

        $response = $this->actingAs($student)
            ->get(route('student.exams.index'))
            ->assertOk()
            ->assertSee('Upcoming')
            ->assertSee('Available')
            ->assertSee('Closed');

        $this->assertStringContainsString(
            route('student.exams.start', $available),
            $response->getContent()
        );
        $this->assertStringNotContainsString(
            route('student.exams.start', $upcoming),
            $response->getContent()
        );
        $this->assertStringNotContainsString(
            route('student.exams.start', $closed),
            $response->getContent()
        );
    }

    public function test_availability_boundaries_are_inclusive_and_missing_schedule_is_closed(): void
    {
        $teacher = User::factory()->teacher()->create();
        $timezone = new DateTimeZone(config('app.timezone'));
        $start = new DateTime('2030-01-15 10:00:00', $timezone);
        $end = (clone $start)->modify('+1 hour');
        $exam = Exam::factory()->for($teacher, 'creator')->published()->create([
            'starts_at' => $start,
            'ends_at' => $end,
        ]);

        $this->assertSame('Upcoming', $exam->availabilityStatus((clone $start)->modify('-1 second')));
        $this->assertSame('Available', $exam->availabilityStatus($start));
        $this->assertSame('Available', $exam->availabilityStatus($end));
        $this->assertSame('Closed', $exam->availabilityStatus((clone $end)->modify('+1 second')));

        $unscheduled = Exam::factory()->for($teacher, 'creator')->published()->create([
            'starts_at' => null,
            'ends_at' => null,
        ]);
        $this->assertSame('Closed', $unscheduled->availabilityStatus($start));
    }

    public function test_enrolled_student_can_start_available_exam_without_exposing_correctness_flags(): void
    {
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->student()->create();
        $group = Group::factory()->create();
        $now = $this->currentDateTime();
        $exam = $this->enrolledExam($teacher, $student, $group, [
            'title' => 'Attemptable exam',
            'instructions' => 'Read every question.',
            'starts_at' => (clone $now)->modify('-1 hour'),
            'ends_at' => (clone $now)->modify('+1 hour'),
        ]);
        $question = Question::factory()->for($exam)->complete()->create([
            'prompt' => 'Which option should you select?',
        ]);
        $question->choices()->update([
            'text' => 'Visible option',
        ]);

        // EXAM-9: the attempt is started with a POST, then shown with a GET.
        $this->actingAs($student)
            ->post(route('student.exams.start', $exam))
            ->assertRedirect(route('student.exams.attempt', $exam));

        $this->actingAs($student)
            ->get(route('student.exams.attempt', $exam))
            ->assertOk()
            ->assertSee('Which option should you select?')
            ->assertSee('Visible option')
            ->assertDontSee('is_correct');
    }

    public function test_student_without_enrollment_cannot_retrieve_attempt_questions(): void
    {
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->student()->create();
        $now = $this->currentDateTime();
        $exam = $this->publishedExam($teacher, [
            'title' => 'Not enrolled exam',
            'starts_at' => (clone $now)->modify('-1 hour'),
            'ends_at' => (clone $now)->modify('+1 hour'),
        ]);
        Question::factory()->for($exam)->complete()->create([
            'prompt' => 'Must remain private.',
        ]);

        $this->actingAs($student)
            ->get(route('student.exams.attempt', $exam))
            ->assertForbidden()
            ->assertDontSee('Must remain private.');
    }

    public function test_student_cannot_start_upcoming_or_closed_exam(): void
    {
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->student()->create();
        $group = Group::factory()->create();
        $now = $this->currentDateTime();
        $upcoming = $this->enrolledExam($teacher, $student, $group, [
            'starts_at' => (clone $now)->modify('+1 day'),
            'ends_at' => (clone $now)->modify('+1 day +1 hour'),
        ]);
        $closed = $this->enrolledExam($teacher, $student, $group, [
            'starts_at' => (clone $now)->modify('-2 days'),
            'ends_at' => (clone $now)->modify('-1 day'),
        ]);

        $this->actingAs($student)
            ->get(route('student.exams.attempt', $upcoming))
            ->assertForbidden();

        $this->actingAs($student)
            ->get(route('student.exams.attempt', $closed))
            ->assertForbidden();
    }

    public function test_closed_or_draft_exam_cannot_be_started_even_inside_its_schedule(): void
    {
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->student()->create();
        $group = Group::factory()->create();
        $now = $this->currentDateTime();

        foreach (['closed', 'draft'] as $status) {
            $exam = Exam::factory()->for($teacher, 'creator')->create([
                'status' => $status,
                'starts_at' => (clone $now)->modify('-1 hour'),
                'ends_at' => (clone $now)->modify('+1 hour'),
            ]);
            Enrollment::factory()->snapshotFor($exam, $student, $group)->create();

            $this->actingAs($student)
                ->get(route('student.exams.attempt', $exam))
                ->assertForbidden();
        }
    }

    public function test_guest_and_non_student_cannot_access_student_exam_routes(): void
    {
        $teacher = User::factory()->teacher()->create();
        $exam = $this->publishedExam($teacher, [
            'starts_at' => (clone $this->currentDateTime())->modify('-1 hour'),
            'ends_at' => (clone $this->currentDateTime())->modify('+1 hour'),
        ]);

        $this->get(route('student.exams.index'))->assertRedirect(route('login'));
        $this->get(route('student.exams.attempt', $exam))->assertRedirect(route('login'));

        $this->actingAs($teacher)
            ->get(route('student.exams.index'))
            ->assertForbidden();

        $this->actingAs($teacher)
            ->get(route('student.exams.attempt', $exam))
            ->assertForbidden();
    }

    private function publishExamForGroup(User $teacher, Group $group, array $attributes = []): Exam
    {
        $now = $this->currentDateTime();
        $exam = Exam::factory()->for($teacher, 'creator')->create(array_merge([
            'title' => 'Published exam',
            'duration_minutes' => 60,
            'starts_at' => (clone $now)->modify('-1 hour'),
            'ends_at' => (clone $now)->modify('+1 hour'),
        ], $attributes));
        $exam->groups()->attach($group);
        Question::factory()->for($exam)->complete()->create([
            'prompt' => 'Publication fixture question?',
        ]);

        $this->actingAs($teacher)
            ->patch(route('teacher.publish', $exam))
            ->assertRedirect(route('teacher.index'));

        return $exam->fresh();
    }

    private function publishedExam(User $teacher, array $attributes = []): Exam
    {
        $now = $this->currentDateTime();

        return Exam::factory()->for($teacher, 'creator')->published()->create(array_merge([
            'duration_minutes' => 60,
            'starts_at' => (clone $now)->modify('-1 hour'),
            'ends_at' => (clone $now)->modify('+1 hour'),
        ], $attributes));
    }

    private function enrolledExam(User $teacher, User $student, Group $group, array $attributes = []): Exam
    {
        $exam = $this->publishedExam($teacher, $attributes);
        Enrollment::factory()->snapshotFor($exam, $student, $group)->create();

        return $exam;
    }

    private function currentDateTime(): DateTime
    {
        return new DateTime('now', new DateTimeZone(config('app.timezone')));
    }
}
