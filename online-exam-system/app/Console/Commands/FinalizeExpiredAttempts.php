<?php

namespace App\Console\Commands;

use App\Models\Attempt;
use App\Services\AttemptFinalizer;
use Illuminate\Console\Command;

class FinalizeExpiredAttempts extends Command
{
    protected $signature = 'attempts:finalize-expired';

    protected $description = 'Grade and finalize attempts whose deadline has passed';

    public function handle(AttemptFinalizer $finalizer): int
    {
        $processed = 0;
        $now = now();

        Attempt::query()
            ->whereNull('submitted_at')
            ->where('deadline_at', '<=', $now)
            ->orderBy('id')
            ->chunkById(100, function ($attempts) use ($finalizer, &$processed): void {
                foreach ($attempts as $attempt) {
                    // A student may have submitted after this batch was loaded.
                    $result = $finalizer->expire($attempt);
                    if ($result?->wasChanged('submitted_at')) {
                        $processed++;
                    }
                }
            });

        $this->info("Processed {$processed} expired attempts.");

        return self::SUCCESS;
    }
}
