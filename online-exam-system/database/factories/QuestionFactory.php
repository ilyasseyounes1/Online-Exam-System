<?php

namespace Database\Factories;

use App\Models\Choice;
use App\Models\Exam;
use App\Models\Question;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Question>
 */
class QuestionFactory extends Factory
{
    protected $model = Question::class;

    public function definition(): array
    {
        return [
            'exam_id' => Exam::factory(),
            'prompt' => fake()->sentence().'?',
            'type' => 'single',
            'points' => 1,
            'position' => 1,
        ];
    }

    public function multiple(): static
    {
        return $this->state(fn () => ['type' => 'multiple']);
    }

    public function incomplete(): static
    {
        return $this->state(fn () => ['prompt' => null]);
    }

    public function complete(): static
    {
        return $this->afterCreating(function (Question $question): void {
            Choice::factory()->for($question)->correct()->create(['position' => 1]);
            Choice::factory()->for($question)->create(['position' => 2]);
        });
    }
}
