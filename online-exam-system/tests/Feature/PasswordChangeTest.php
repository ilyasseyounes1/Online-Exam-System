<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Pages use @vite; tests should not depend on `npm run build`.
        $this->withoutVite();
    }

    private function student(string $password = '24012345@2004'): User
    {
        $user = new User();
        $user->name = 'Sara Amrani';
        $user->email = 'sara.amrani@example.edu';
        $user->role = 'student';
        $user->password = Hash::make($password);
        $user->save();

        return $user;
    }

    public function test_guest_cannot_open_the_account_page(): void
    {
        $this->get('/account/password')->assertRedirect('/login');
        $this->put('/account/password', [])->assertRedirect('/login');
    }

    public function test_student_can_keep_the_initial_password_and_use_the_app(): void
    {
        $this->student();

        $this->post('/login', [
            'email' => 'sara.amrani@example.edu',
            'password' => '24012345@2004',
        ])->assertRedirect('/dashboard');

        // No forced change: the dashboard opens directly.
         $this->get('/dashboard')->assertRedirect('/student/dashboard');
        $this->get('/student/dashboard')->assertOk();    
        $this->get('/account/password')->assertOk()->assertSee('Change password');
    }

    public function test_valid_change_works_on_next_login_and_old_password_fails(): void
    {
        $user = $this->student();

        $this->actingAs($user)
            ->put('/account/password', [
                'current_password' => '24012345@2004',
                'password' => 'NewSecret#2026',
                'password_confirmation' => 'NewSecret#2026',
            ])
            ->assertRedirect('/account/password')
            ->assertSessionHas('status');

        $this->post('/logout');

        // Previous password is rejected.
        $this->post('/login', [
            'email' => 'sara.amrani@example.edu',
            'password' => '24012345@2004',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        // New password works.
        $this->post('/login', [
            'email' => 'sara.amrani@example.edu',
            'password' => 'NewSecret#2026',
        ])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_current_password_is_rejected(): void
    {
        $user = $this->student();

        $this->actingAs($user)
            ->from('/account/password')
            ->put('/account/password', [
                'current_password' => 'not-my-password',
                'password' => 'NewSecret#2026',
                'password_confirmation' => 'NewSecret#2026',
            ])
            ->assertRedirect('/account/password')
            ->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('24012345@2004', $user->fresh()->password));
    }

    public function test_confirmation_mismatch_and_short_password_are_rejected(): void
    {
        $user = $this->student();

        $this->actingAs($user)->put('/account/password', [
            'current_password' => '24012345@2004',
            'password' => 'NewSecret#2026',
            'password_confirmation' => 'Different#2026',
        ])->assertSessionHasErrors('password');

        $this->actingAs($user)->put('/account/password', [
            'current_password' => '24012345@2004',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('24012345@2004', $user->fresh()->password));
    }

    public function test_password_is_stored_as_a_hash(): void
    {
        $user = $this->student();

        $this->actingAs($user)->put('/account/password', [
            'current_password' => '24012345@2004',
            'password' => 'NewSecret#2026',
            'password_confirmation' => 'NewSecret#2026',
        ]);

        $stored = $user->fresh()->password;
        $this->assertNotSame('NewSecret#2026', $stored);
        $this->assertTrue(Hash::check('NewSecret#2026', $stored));
    }
}
