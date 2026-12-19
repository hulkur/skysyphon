<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Setting;
use App\Services\Jetstream\CatchUpResult;
use App\Services\Jetstream\HashtagFilter;
use App\Services\Jetstream\JetstreamConnection;
use App\Services\Jetstream\JetstreamException;
use App\Services\Jetstream\PostIngestor;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Replays Jetstream from the saved cursor up to the moment the run started, storing matching posts.
 */
final readonly class CatchUpJetstream
{
    public const string LockName = 'jetstream-catch-up';

    /** A jump larger than this between the cursor and the first replayed event means events were lost. */
    private const int GapThresholdSeconds = 60;

    private const int CursorSaveEvery = 5000;

    public function __construct(private JetstreamConnection $connection) {}

    public static function lock(): Lock
    {
        return Cache::lock(self::LockName, config()->integer('services.jetstream.max_run_seconds') + 120);
    }

    public static function isRunning(): bool
    {
        $lock = self::lock();

        if ($lock->get()) {
            $lock->release();

            return false;
        }

        return true;
    }

    /**
     * Run a catch-up, or return null when another run holds the lock.
     */
    public function handle(): ?CatchUpResult
    {
        $lock = self::lock();

        if (! $lock->get()) {
            return null;
        }

        try {
            $result = $this->run();
        } finally {
            $lock->release();
        }

        Setting::put(Setting::JetstreamLastRun, $result->toArray());

        return $result;
    }

    private function nowMicroseconds(): int
    {
        return (int) now()->format('Uu');
    }

    private function run(): CatchUpResult
    {
        $startedAtUs = $this->nowMicroseconds();
        $cursor = Setting::get(Setting::JetstreamCursor);
        $filter = HashtagFilter::fromDatabase();

        if (! is_int($cursor) || $filter->isEmpty()) {
            Setting::put(Setting::JetstreamCursor, $startedAtUs);

            return new CatchUpResult(finishedAt: now()->toIso8601String(), caughtUp: true, initialised: ! is_int($cursor));
        }

        $ingestor = new PostIngestor($filter);
        $deadline = now()->addSeconds(config()->integer('services.jetstream.max_run_seconds'));
        $maxEvents = config()->integer('services.jetstream.max_events');
        $processed = 0;
        $stored = 0;
        $caughtUp = false;
        $gapSeconds = null;
        $error = null;
        $lastTimeUs = $cursor;

        try {
            foreach ($this->connection->events($cursor) as $event) {
                $timeUs = is_int($event['time_us'] ?? null) ? $event['time_us'] : $lastTimeUs;

                if ($processed === 0 && $timeUs - $cursor > self::GapThresholdSeconds * 1_000_000) {
                    $gapSeconds = intdiv($timeUs - $cursor, 1_000_000);
                    Log::warning('Jetstream replay gap: events were lost', ['gap_seconds' => $gapSeconds]);
                }

                if ($ingestor->ingest($event)) {
                    $stored++;
                }

                $processed++;
                $lastTimeUs = max($lastTimeUs, $timeUs);

                if ($processed % self::CursorSaveEvery === 0) {
                    Setting::put(Setting::JetstreamCursor, $lastTimeUs);
                }

                if ($lastTimeUs >= $startedAtUs) {
                    $caughtUp = true;
                    break;
                }

                if ($processed >= $maxEvents || now()->greaterThanOrEqualTo($deadline)) {
                    break;
                }
            }
        } catch (JetstreamException $jetstreamException) {
            $error = $jetstreamException->getMessage();
            Log::error('Jetstream catch-up failed', ['error' => $error, 'processed' => $processed]);
        } finally {
            $this->connection->close();
            Setting::put(Setting::JetstreamCursor, $lastTimeUs);
        }

        return new CatchUpResult(
            finishedAt: now()->toIso8601String(),
            processed: $processed,
            stored: $stored,
            caughtUp: $caughtUp,
            lagSeconds: max(0, intdiv($this->nowMicroseconds() - $lastTimeUs, 1_000_000)),
            gapSeconds: $gapSeconds,
            error: $error,
        );
    }
}
