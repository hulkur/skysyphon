<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Author;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Looks up a Bluesky account by handle, DID or profile URL and stores it as an author.
 */
final class FindAccount
{
    private const string HandlePattern = '/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]([a-z0-9-]{0,61}[a-z0-9])?$/';

    private const string DidPattern = '/^did:[a-z]+:[a-zA-Z0-9._:%-]+$/';

    /**
     * Turn user input ("@alice.bsky.social", a DID or a bsky.app profile link) into a handle or DID, or null when it is neither.
     */
    public static function normalizeActor(string $input): ?string
    {
        $actor = mb_trim($input);

        if (preg_match('~^(?:https?://)?bsky\.app/profile/([^/?#]+)~i', $actor, $matches) === 1) {
            $actor = rawurldecode($matches[1]);
        }

        if (Str::startsWith($actor, 'did:')) {
            return preg_match(self::DidPattern, $actor) === 1 ? $actor : null;
        }

        $handle = Str::lower(mb_ltrim($actor, '@＠'));

        return mb_strlen($handle, '8bit') <= 253 && preg_match(self::HandlePattern, $handle) === 1 ? $handle : null;
    }

    /**
     * The stored author for the account, or null when Bluesky has no such account.
     *
     * @throws ConnectionException|RequestException When Bluesky can't be reached or answers with an unexpected error.
     */
    public function handle(string $actor): ?Author
    {
        $response = Http::baseUrl(config()->string('services.bluesky.appview_url'))
            ->acceptJson()
            ->timeout(15)
            ->get('/xrpc/app.bsky.actor.getProfile', ['actor' => $actor]);

        if ($response->badRequest()) {
            return null;
        }

        $response->throw();

        /** @var array{did?: string, handle?: string, displayName?: string, avatar?: string} $profile */
        $profile = $response->json();

        if (! is_string($profile['did'] ?? null)) {
            return null;
        }

        return Author::query()->updateOrCreate(['did' => $profile['did']], [
            'handle' => $profile['handle'] ?? null,
            'display_name' => $profile['displayName'] ?? null,
            'avatar_url' => $profile['avatar'] ?? null,
            'resolved_at' => now(),
        ]);
    }
}
