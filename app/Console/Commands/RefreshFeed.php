<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\RefreshFeed as RefreshFeedAction;
use App\Services\Jetstream\CatchUpResult;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('feed:refresh')]
#[Description('Catch up on Jetstream and store new posts matching the followed hashtags')]
final class RefreshFeed extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(RefreshFeedAction $refreshFeed): int
    {
        $result = $refreshFeed->handle();

        if (! $result instanceof CatchUpResult) {
            $this->components->warn('A feed refresh is already running.');

            return self::SUCCESS;
        }

        if ($result->initialised) {
            $this->components->info('Jetstream cursor initialised. Posts are collected from now on.');

            return self::SUCCESS;
        }

        if ($result->gapSeconds !== null) {
            $this->components->warn("Events were lost: Jetstream replay started {$result->gapSeconds}s after the cursor.");
        }

        if ($result->error !== null) {
            $this->components->error($result->error);

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Processed %d events, stored %d new posts%s.',
            $result->processed,
            $result->stored,
            $result->caughtUp ? '' : ", still {$result->lagSeconds}s behind",
        ));

        return self::SUCCESS;
    }
}
