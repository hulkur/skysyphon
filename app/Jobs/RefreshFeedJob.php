<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\RefreshFeed;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Tries;

#[Tries(1)]
final class RefreshFeedJob implements ShouldQueue
{
    use Queueable;

    public int $timeout;

    public function __construct()
    {
        $this->timeout = config()->integer('services.jetstream.max_run_seconds') + 60;
    }

    /**
     * Execute the job.
     */
    public function handle(RefreshFeed $refreshFeed): void
    {
        $refreshFeed->handle();
    }
}
