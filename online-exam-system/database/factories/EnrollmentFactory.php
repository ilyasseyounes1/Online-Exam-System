<?php

namespace Database\Factories;

use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\Group;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Enrollment>
 */
class EnrollmentFactory extends Factory
{
    protected $model = Enrollment::class;

    public function definition(): array
    {
        return [
            'exam_id' => Exam::factory(),
            'student_id' => User::factory()->student(),
            'group_id' => Group::factory(),
        ];
    }

    public function snapshotFor(Exam $exam, User $student, Group $group): static
    {
        return $this->state(fn () => [
            'exam_id' => $exam->getKey(),
            'student_id' => $student->getKey(),
            'group_id' => $group->getKey(),
        ]);
    }
}
