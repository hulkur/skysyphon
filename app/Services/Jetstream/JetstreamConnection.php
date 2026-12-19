<?php

declare(strict_types=1);

namespace App\Services\Jetstream;

interface JetstreamConnection
{
    /**
     * Stream decoded Jetstream events for `app.bsky.feed.post`, replaying from the given cursor.
     *
     * The consumer stops the stream by breaking out of the loop and calling close().
     *
     * @return iterable<int, array<string, mixed>>
     *
     * @throws JetstreamException When no host can be reached or the connection drops.
     */
    public function events(int $cursorMicroseconds): iterable;

    public function close(): void;
}
