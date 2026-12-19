<?php

declare(strict_types=1);

namespace App\Services\Jetstream;

/**
 * The outcome of one Jetstream catch-up run, as stored in the `jetstream.last_run` setting.
 */
final readonly class CatchUpResult
{
    public function __construct(
        public string $finishedAt,
        public int $processed = 0,
        public int $stored = 0,
        public bool $caughtUp = false,
        public bool $initialised = false,
        public int $lagSeconds = 0,
        public ?int $gapSeconds = null,
        public ?string $error = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            finishedAt: is_string($data['finished_at'] ?? null) ? $data['finished_at'] : '',
            processed: (int) ($data['processed'] ?? 0),
            stored: (int) ($data['stored'] ?? 0),
            caughtUp: (bool) ($data['caught_up'] ?? false),
            initialised: (bool) ($data['initialised'] ?? false),
            lagSeconds: (int) ($data['lag_seconds'] ?? 0),
            gapSeconds: isset($data['gap_seconds']) ? (int) $data['gap_seconds'] : null,
            error: is_string($data['error'] ?? null) ? $data['error'] : null,
        );
    }

    /**
     * @return array{finished_at: string, processed: int, stored: int, caught_up: bool, initialised: bool, lag_seconds: int, gap_seconds: int|null, error: string|null}
     */
    public function toArray(): array
    {
        return [
            'finished_at' => $this->finishedAt,
            'processed' => $this->processed,
            'stored' => $this->stored,
            'caught_up' => $this->caughtUp,
            'initialised' => $this->initialised,
            'lag_seconds' => $this->lagSeconds,
            'gap_seconds' => $this->gapSeconds,
            'error' => $this->error,
        ];
    }
}
