<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublishResultsTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_release_zero_scores_and_absences_only_once(): void
    {
        $this->withoutVite();
        $this->freezeSecond();
        $exam = Exam::factory()->published()->create(['ends_at' => now()->subMinute()]);
        Enrollment::factory()->for($exam)->create();
        $enrollment = Enrollment::factory()->for($exam)->create();
        $enrollment->attempt()->create([
            'started_at' => now()->subHour(),
            'deadline_at' => now()->subMinute(),
            'submitted_at' => now()->subMinute(),
            'score' => 0,
            'max_score' => 10,
        ]);

        $results = route('teacher.results', $exam);
        $publish = route('teacher.results.publish', $exam);
        $this->actingAs($exam->creator)->get($results)
            ->assertSee('Absent')->assertSee('Publish results');
        $this->patch($publish)->assertRedirect($results);
        $released = $exam->refresh()->results_published_at;
        $this->assertEquals(now(), $released);

        $this->travel(5)->minutes();
        $this->patch($publish)->assertRedirect($results);
        $this->assertEquals($released, $exam->refresh()->results_published_at);
        $this->get($results)->assertSee('Results published on')->assertDontSee('Publish results');

        $this->actingAs($enrollment->student)
            ->post(route('student.exams.submit', $exam))
            ->assertSessionHas('status', 'Exam submitted. Score: 0.00 / 10.00.');
        $this->postJson(route('student.exams.expire', $exam))
            ->assertJson(['score' => '0.00', 'max_score' => '10.00']);
    }

    public function test_admin_can_release_but_other_teachers_students_and_guests_cannot(): void
    {
        $exam = Exam::factory()->closed()->create();
        $url = route('teacher.results.publish', $exam);
        $this->patch($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->teacher()->create())->patch($url)->assertForbidden();
        $this->actingAs(User::factory()->student()->create())->patch($url)->assertForbidden();
        $this->assertNull($exam->refresh()->results_published_at);

        $this->actingAs(User::factory()->admin()->create())->patch($url)
            ->assertRedirect(route('teacher.results', $exam));
        $this->assertNotNull($exam->refresh()->results_published_at);
    }

    public function test_drafts_and_exams_still_in_their_window_cannot_be_released(): void
    {
        $this->freezeSecond();
        $this->actingAs(User::factory()->admin()->create());
        $draft = Exam::factory()->create(['ends_at' => now()->subDay()]);
        $open = Exam::factory()->published()->create(['starts_at' => now()->subHour(), 'ends_at' => now()]);
        foreach ([$draft, $open] as $exam) {
            $this->patch(route('teacher.results.publish', $exam))->assertSessionHasErrors('results');
            $this->assertNull($exam->refresh()->results_published_at);
        }
    }

    public function test_expired_attempt_must_be_finalized_and_scored_before_release(): void
    {
        $exam = Exam::factory()->closed()->create();
        $enrollment = Enrollment::factory()->for($exam)->create();
        $attempt = $enrollment->attempt()->create([
            'started_at' => now()->subHour(),
            'deadline_at' => now()->subMinute(),
        ]);

        $this->actingAs($exam->creator);
        $url = route('teacher.results.publish', $exam);
        $this->patch($url)->assertSessionHasErrors('results');
        $this->assertNull($exam->refresh()->results_published_at);

        $attempt->update(['submitted_at' => $attempt->deadline_at]);
        $this->patch($url)->assertSessionHasErrors('results');
        $this->assertNull($exam->refresh()->results_published_at);

        $attempt->update(['score' => 5, 'max_score' => 10]);
        $this->patch($url)->assertRedirect(route('teacher.results', $exam));
        $this->assertNotNull($exam->refresh()->results_published_at);
    }
}
