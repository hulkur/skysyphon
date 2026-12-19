<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Services\Jetstream\JetstreamConnection;
use App\Services\Jetstream\JetstreamException;
use Generator;

/**
 * Replays canned Jetstream events, optionally failing after they run out.
 */
final class FakeJetstreamConnection implements JetstreamConnection
{
    /** @var list<int> */
    public array $requestedCursors = [];

    public bool $closed = false;

    /**
     * @param  list<array<string, mixed>>  $events
     */
    public function __construct(
        private readonly array $events = [],
        private readonly bool $failAfterEvents = false,
    ) {}

    /**
     * @return Generator<int, array<string, mixed>>
     */
    public function events(int $cursorMicroseconds): Generator
    {
        $this->requestedCursors[] = $cursorMicroseconds;

        foreach ($this->events as $event) {
            yield $event;
        }

        throw_if($this->failAfterEvents, JetstreamException::class, 'Connection dropped.');
    }

    public function close(): void
    {
        $this->closed = true;
    }
}
