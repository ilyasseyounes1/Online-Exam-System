<?php

namespace Database\Seeders;

use App\Models\Exam;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class Exam14Seeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            if (! User::exists()) {
                $this->call(DemoSeeder::class);
            }

            $teacher = User::where('email', 'teacher@exam7.test')->where('role', 'teacher')->first();
            $students = User::where('role', 'student')
                ->whereIn('apogee', ['24012345', '24012346', '24012347'])
                ->whereNotNull('group_id')
                ->orderBy('apogee')
                ->get();

            if (! $teacher || $students->count() !== 3) {
                throw new \RuntimeException('EXAM-14 needs the demo teacher and three demo students. Run DemoSeeder first.');
            }

            $scenarios = [
                'ready' => 'Ready to publish',
                'open' => 'Exam still open',
                'unfinished' => 'Expired attempt awaiting submission',
                'ungraded' => 'Submitted attempt missing a score',
                'published' => 'Results already published',
            ];

            foreach ($scenarios as $scenario => $title) {
                $exam = Exam::firstOrCreate([
                    'creator_id' => $teacher->id,
                    'title' => '[EXAM-14] '.$title,
                ], [
                    'duration_minutes' => 30,
                    'starts_at' => now()->subHours(2),
                    'ends_at' => $scenario === 'open' ? now()->addDay() : now()->subHour(),
                    'status' => $scenario === 'open' ? 'open' : 'closed',
                ]);

                // Keep any results published during a previous manual test.
                if (! $exam->wasRecentlyCreated) {
                    continue;
                }

                $exam->published_at = now()->subHours(3);
                if ($scenario === 'published') {
                    $exam->results_published_at = now()->subMinutes(30);
                }
                $exam->save();
                $exam->groups()->attach($students->pluck('group_id')->unique()->all());

                $question = $exam->questions()->create([
                    'prompt' => 'What is 2 + 2?',
                    'type' => 'single',
                    'points' => 10,
                    'position' => 1,
                ]);
                $correct = $question->choices()->create(['text' => '4', 'is_correct' => true, 'position' => 1]);
                $wrong = $question->choices()->create(['text' => '5', 'is_correct' => false, 'position' => 2]);

                foreach ($students as $student) {
                    $enrollment = $exam->enrollments()->create([
                        'student_id' => $student->id,
                        'group_id' => $student->group_id,
                    ]);

                    // Salma never starts. Youssef submits a genuine zero.
                    if ($student->apogee === '24012347') {
                        continue;
                    }

                    $sara = $student->apogee === '24012345';
                    $unfinished = $sara && $scenario === 'unfinished';
                    $graded = ! $unfinished && ! ($sara && $scenario === 'ungraded');
                    $attempt = $enrollment->attempt()->create([
                        'started_at' => now()->subMinutes(110),
                        'deadline_at' => now()->subMinutes(80),
                        'submitted_at' => $unfinished ? null : now()->subMinutes(90),
                        'score' => $graded ? ($sara ? 10 : 0) : null,
                        'max_score' => $graded ? 10 : null,
                    ]);
                    $attempt->answers()->create([
                        'question_id' => $question->id,
                        'choice_ids' => [$sara ? $correct->id : $wrong->id],
                    ]);
                }
            }
        });
    }
}
