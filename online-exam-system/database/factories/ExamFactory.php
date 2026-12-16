<?php

namespace Database\Factories;

use App\Models\Exam;
use App\Models\Group;
use App\Models\Question;
use App\Models\User;
use DateTime;
use DateTimeZone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Exam>
 */
class ExamFactory extends Factory
{
    protected $model = Exam::class;

    public function definition(): array
    {
        return [
            'creator_id' => User::factory()->teacher(),
            'title' => fake()->sentence(3),
            'instructions' => null,
            'duration_minutes' => null,
            'starts_at' => null,
            'ends_at' => null,
            'status' => 'draft',
        ];
    }

    public function published(): static
    {
        return $this->state(fn () => ['status' => 'open'])
            ->afterCreating(function (Exam $exam): void {
                $exam->forceFill([
                    'published_at' => new DateTime('now', new DateTimeZone(config('app.timezone'))),
                ])->saveQuietly();
            });
    }

    public function ready(): static
    {
        return $this->state(function (): array {
            $startsAt = new DateTime('tomorrow 10:00', new DateTimeZone(config('app.timezone')));

            return [
                'duration_minutes' => 30,
                'starts_at' => $startsAt,
                'ends_at' => (clone $startsAt)->modify('+1 hour'),
            ];
        })->afterCreating(function (Exam $exam): void {
            $exam->groups()->attach(Group::factory()->create());
            Question::factory()->for($exam)->complete()->create();
        });
    }

    public function closed(): static
    {
        return $this->state(fn () => ['status' => 'closed']);
    }
}
