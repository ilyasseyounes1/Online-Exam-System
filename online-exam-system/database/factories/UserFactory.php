<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    // EXAM-22: role states for tests and fixtures.
    public function admin(): static
    {
        return $this->state(fn () => ['role' => 'admin', 'group_id' => null, 'apogee' => null]);
    }

    public function teacher(): static
    {
        return $this->state(fn () => ['role' => 'teacher', 'group_id' => null, 'apogee' => null]);
    }

    // A student with an Apogée number, a birth year and (optionally) a group.
    public function student(?\App\Models\Group $group = null): static
    {
        return $this->state(fn () => [
            'role' => 'student',
            'group_id' => $group?->id,
            'apogee' => (string) fake()->unique()->numerify('24######'),
            'birth_year' => fake()->numberBetween(2000, 2006),
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
