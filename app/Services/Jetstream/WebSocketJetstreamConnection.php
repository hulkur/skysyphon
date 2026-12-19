<?php

declare(strict_types=1);

namespace App\Services\Jetstream;

use Generator;
use Illuminate\Support\Facades\Log;
use JsonException;
use Throwable;
use WebSocket\Client;
use WebSocket\Message\Text;
use WebSocket\Middleware\CloseHandler;
use WebSocket\Middleware\PingResponder;

/**
 * Reads Jetstream over a WebSocket, trying each configured host in turn until one connects.
 */
final class WebSocketJetstreamConnection implements JetstreamConnection
{
    private ?Client $client = null;

    /**
     * @param  list<string>  $hosts
     */
    public function __construct(
        private readonly array $hosts,
        private readonly int $timeoutSeconds,
    ) {}

    /**
     * @return Generator<int, array<string, mixed>>
     */
    public function events(int $cursorMicroseconds): Generator
    {
        $this->client = $this->connect($cursorMicroseconds);

        try {
            while (true) {
                $message = $this->client->receive();

                if (! $message instanceof Text) {
                    continue;
                }

                try {
                    $event = json_decode($message->getContent(), true, flags: JSON_THROW_ON_ERROR);
                } catch (JsonException) {
                    continue;
                }

                if (is_array($event)) {
                    yield $event;
                }
            }
        } catch (Throwable $throwable) {
            throw new JetstreamException('Jetstream connection failed: '.$throwable->getMessage(), previous: $throwable);
        } finally {
            $this->close();
        }
    }

    public function close(): void
    {
        if ($this->client instanceof Client && $this->client->isConnected()) {
            try {
                $this->client->close();
                $this->client->disconnect();
            } catch (Throwable) {
                // The connection is already gone; nothing left to release.
            }
        }

        $this->client = null;
    }

    private function connect(int $cursorMicroseconds): Client
    {
        foreach ($this->hosts as $host) {
            $client = new Client($this->url($host, $cursorMicroseconds))
                ->setTimeout($this->timeoutSeconds)
                ->addMiddleware(new CloseHandler)
                ->addMiddleware(new PingResponder);

            try {
                $client->connect();

                return $client;
            } catch (Throwable $throwable) {
                Log::warning('Jetstream host unreachable', ['host' => $host, 'error' => $throwable->getMessage()]);
            }
        }

        throw new JetstreamException('No Jetstream host could be reached.');
    }

    private function url(string $host, int $cursorMicroseconds): string
    {
        return 'wss://'.$host.'/subscribe?'.http_build_query([
            'wantedCollections' => 'app.bsky.feed.post',
            'cursor' => $cursorMicroseconds,
        ]);
    }
}
