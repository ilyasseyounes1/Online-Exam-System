<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_fresh_seed_creates_two_groups_and_accounts_for_every_role(): void
    {
        $this->seed(DemoSeeder::class);

        $this->assertSame(['ISI-M1-A', 'ISI-M1-B'], Group::orderBy('code')->pluck('code')->all());
        $this->assertSame(1, User::where('role', 'admin')->count());
        $this->assertSame(2, User::where('role', 'teacher')->count());
        $this->assertSame(6, User::where('role', 'student')->count());

        // Every student has a group, an Apogée number and a birth year.
        $this->assertSame(0, User::where('role', 'student')
            ->where(fn ($q) => $q->whereNull('group_id')->orWhereNull('apogee')->orWhereNull('birth_year'))
            ->count());

        $this->assertSame(3, Group::where('code', 'ISI-M1-A')->first()->students()->count());
        $this->assertSame(3, Group::where('code', 'ISI-M1-B')->first()->students()->count());
    }

    public function test_running_the_seeder_twice_does_not_duplicate_anything(): void
    {
        $this->seed(DemoSeeder::class);
        $groups = Group::count();
        $users = User::count();

        $this->seed(DemoSeeder::class);

        $this->assertSame($groups, Group::count());
        $this->assertSame($users, User::count());
    }

    public function test_passwords_are_hashed_and_kept_on_reseed(): void
    {
        $this->seed(DemoSeeder::class);

        $sara = User::where('apogee', '24012345')->first();
        $this->assertNotSame('24012345@2004', $sara->password);
        $this->assertTrue(Hash::check('24012345@2004', $sara->password));

        // A student changes their password, then the demo is reseeded.
        $sara->update(['password' => Hash::make('Changed#2026')]);
        $this->seed(DemoSeeder::class);

        $this->assertTrue(Hash::check('Changed#2026', $sara->fresh()->password));
    }

    public function test_apogee_keeps_its_leading_zero(): void
    {
        $this->seed(DemoSeeder::class);

        $this->assertNotNull(User::where('apogee', '02400789')->first());
    }

    public function test_student_signs_in_with_academic_email_and_generated_password(): void
    {
        $this->seed(DemoSeeder::class);

        $this->post('/login', [
            'email' => 'sara.amrani@example.edu',
            'password' => '24012345@2004',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs(User::where('apogee', '24012345')->first());
    }

    public function test_staff_sign_in_with_the_documented_password(): void
    {
        $this->seed(DemoSeeder::class);

        foreach (['admin@exam7.test', 'teacher@exam7.test', 'teacher2@exam7.test'] as $email) {
            $this->post('/login', ['email' => $email, 'password' => 'LocalExam123!'])
                ->assertRedirect('/dashboard');
            $this->post('/logout');
        }
    }
}
