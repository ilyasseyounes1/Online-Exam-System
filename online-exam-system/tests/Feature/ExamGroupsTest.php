<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\Group;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExamGroupsTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_exam_form_displays_groups_as_named_choices(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        Group::create(['code' => 'CS101', 'name' => 'Computer Science']);

        $this->actingAs($teacher)
            ->get(route('teacher.create'))
            ->assertOk()
            ->assertSee('CS101 - Computer Science')
            ->assertDontSee('&quot;id&quot;');
    }

    public function test_teacher_can_create_exam_assigned_to_selected_groups(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $groupA = Group::create(['code' => 'CS101', 'name' => 'Computer Science']);
        $groupB = Group::create(['code' => 'MATH1', 'name' => 'Mathematics']);

        $this->actingAs($teacher)
            ->post(route('teacher.store'), [
                'title' => 'Midterm',
                'groups' => [$groupA->id, $groupB->id],
            ])
            ->assertRedirect(route('teacher.index'));

        $exam = Exam::where('title', 'Midterm')->firstOrFail();

        $this->assertSame(
            [$groupA->id, $groupB->id],
            $exam->groups()->orderBy('groups.id')->pluck('groups.id')->all()
        );
    }

    public function test_exam_register_displays_only_groups_assigned_to_each_exam(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $assignedGroup = Group::create(['code' => 'CS101', 'name' => 'Computer Science']);
        Group::create(['code' => 'MATH1', 'name' => 'Mathematics']);
        $exam = Exam::create([
            'creator_id' => $teacher->id,
            'title' => 'Assigned groups exam',
        ]);
        $exam->groups()->attach($assignedGroup);

        $this->actingAs($teacher)
            ->get(route('teacher.index'))
            ->assertOk()
            ->assertSee('CS101')
            ->assertDontSee('MATH1');
    }

    public function test_updating_exam_syncs_its_group_assignments(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $oldGroup = Group::create(['code' => 'OLD', 'name' => 'Old group']);
        $newGroup = Group::create(['code' => 'NEW', 'name' => 'New group']);
        $exam = Exam::create([
            'creator_id' => $teacher->id,
            'title' => 'Exam',
        ]);
        $exam->groups()->attach($oldGroup);

        $editResponse = $this->actingAs($teacher)
            ->get(route('teacher.edit', $exam))
            ->assertOk()
            ->assertSee('OLD - Old group');

        $this->assertMatchesRegularExpression(
            '/value="'.$oldGroup->id.'"\s+checked/',
            $editResponse->getContent()
        );

        $this->actingAs($teacher)
            ->put(route('teacher.update', $exam), [
                'title' => 'Updated exam',
                'groups' => [$newGroup->id],
            ])
            ->assertRedirect(route('teacher.index'));

        $this->assertSame([$newGroup->id], $exam->fresh()->groups()->pluck('groups.id')->all());
    }

    public function test_edit_form_formats_saved_exam_window_values(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $exam = Exam::create([
            'creator_id' => $teacher->id,
            'title' => 'Scheduled exam',
            'starts_at' => '2026-12-10 09:30:00',
            'ends_at' => '2026-12-10 11:00:00',
        ]);

        $this->actingAs($teacher)
            ->get(route('teacher.edit', $exam))
            ->assertOk()
            ->assertSee('value="2026-12-10T09:30"', false)
            ->assertSee('value="2026-12-10T11:00"', false);
    }

    public function test_exam_requires_existing_group_ids(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);

        $this->actingAs($teacher)
            ->from(route('teacher.create'))
            ->post(route('teacher.store'), [
                'title' => 'Unassigned exam',
                'groups' => [9999],
            ])
            ->assertRedirect(route('teacher.create'))
            ->assertSessionHasErrors('groups.0');

        $this->assertDatabaseMissing('exams', ['title' => 'Unassigned exam']);
    }
}
