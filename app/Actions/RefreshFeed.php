<?php

declare(strict_types=1);

namespace App\Actions;

use App\Services\Jetstream\CatchUpResult;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;

/**
 * One feed refresh: catch up on Jetstream, then resolve author profiles.
 */
final readonly class RefreshFeed
{
    /** A request still not picked up after this many seconds probably has no queue worker to run it. */
    public const int WorkerExpectedWithinSeconds = 15;

    private const string RequestedKey = 'feed.refresh_requested_at';

    /** A request older than this is treated as lost (for example, no queue worker is running). */
    private const int RequestExpiresMinutes = 10;

    public function __construct(
        private CatchUpJetstream $catchUp,
        private ResolveAuthors $resolveAuthors,
    ) {}

    /**
     * Remember that a refresh was requested from the UI, until a run finishes.
     */
    public static function markRequested(): void
    {
        Cache::put(self::RequestedKey, now()->toIso8601String(), now()->addMinutes(self::RequestExpiresMinutes));
    }

    public static function isPending(): bool
    {
        return Cache::has(self::RequestedKey) || CatchUpJetstream::isRunning();
    }

    public static function requestedAt(): ?CarbonImmutable
    {
        $requestedAt = Cache::get(self::RequestedKey);

        return is_string($requestedAt) ? Date::parse($requestedAt) : null;
    }

    /**
     * Returns null when another refresh is already running.
     */
    public function handle(): ?CatchUpResult
    {
        $result = $this->catchUp->handle();

        if ($result instanceof CatchUpResult) {
            Cache::forget(self::RequestedKey);
            $this->resolveAuthors->handle();
        }

        return $result;
    }
}
