<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExamAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_roles_sign_in_and_reach_only_their_dashboard(): void
    {
        $this->seed(DatabaseSeeder::class);

        // Demo accounts from DemoSeeder (EXAM-22).
        $accounts = [
            'admin' => ['admin@exam7.test', 'LocalExam123!'],
            'teacher' => ['teacher@exam7.test', 'LocalExam123!'],
            'student' => ['sara.amrani@example.edu', '24012345@2004'],
        ];

        foreach ($accounts as $role => [$email, $password]) {
            $this->post('/login', [
                'email' => $email,
                'password' => $password,
            ])->assertRedirect('/dashboard');

            $this->get('/dashboard')->assertRedirect('/'.$role.'/dashboard');
            $this->get('/'.$role.'/dashboard')
                ->assertOk()
                ->assertSee(ucfirst($role === 'admin' ? 'administrator' : $role).' dashboard')
                ->assertSee('Sign out');

            foreach (array_diff(['admin', 'teacher', 'student'], [$role]) as $otherRole) {
                $this->get('/'.$otherRole.'/dashboard')->assertForbidden();
            }

            $this->post('/logout')->assertRedirect('/login');
            $this->get('/'.$role.'/dashboard')->assertRedirect('/login');
        }
    }

    public function test_login_requires_valid_credentials(): void
    {
        $this->get('/login')->assertOk()->assertSee('Academic email');

        $this->post('/login', [
            'email' => 'student@exam7.test',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }
}
