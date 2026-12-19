<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Author;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Fills in handle, display name and avatar for authors that are new or have not been refreshed recently.
 */
final class ResolveAuthors
{
    private const int BatchSize = 25;

    private const int MaxAuthorsPerRun = 500;

    /**
     * Returns the number of authors updated.
     */
    public function handle(): int
    {
        $staleBefore = now()->subHours(config()->integer('services.bluesky.profile_refresh_hours'));

        $dids = Author::query()
            ->where(fn (Builder $query) => $query->whereNull('resolved_at')->orWhere('resolved_at', '<', $staleBefore))
            ->orderByRaw('resolved_at is not null')
            ->oldest('resolved_at')
            ->limit(self::MaxAuthorsPerRun)
            ->get(['did'])
            ->map(fn (Author $author): string => $author->did);

        $updated = 0;

        foreach ($dids->chunk(self::BatchSize) as $batch) {
            $profiles = $this->fetchProfiles(array_values($batch->all()));

            if ($profiles === null) {
                break;
            }

            foreach ($batch as $did) {
                $profile = $profiles[$did] ?? null;

                Author::query()->whereKey($did)->update($profile === null ? ['resolved_at' => now()] : [
                    'handle' => $profile['handle'] ?? null,
                    'display_name' => $profile['displayName'] ?? null,
                    'avatar_url' => $profile['avatar'] ?? null,
                    'resolved_at' => now(),
                ]);

                $updated++;
            }
        }

        return $updated;
    }

    /**
     * Look up profiles by DID, keyed by DID. Returns null when the AppView can't be used right now.
     *
     * @param  list<string>  $dids
     * @return array<string, array{handle?: string, displayName?: string, avatar?: string}>|null
     */
    private function fetchProfiles(array $dids): ?array
    {
        $query = implode('&', array_map(static fn (string $did): string => 'actors='.rawurlencode($did), $dids));

        try {
            $response = Http::baseUrl(config()->string('services.bluesky.appview_url'))
                ->acceptJson()
                ->timeout(15)
                ->get('/xrpc/app.bsky.actor.getProfiles?'.$query);
        } catch (ConnectionException $connectionException) {
            Log::warning('Bluesky profile lookup failed', ['error' => $connectionException->getMessage()]);

            return null;
        }

        if ($response->failed()) {
            Log::warning('Bluesky profile lookup failed', ['status' => $response->status()]);

            return null;
        }

        /** @var list<array{did: string, handle?: string, displayName?: string, avatar?: string}> $profiles */
        $profiles = $response->json('profiles', []);

        return collect($profiles)->keyBy('did')->all();
    }
}
