<?php

declare(strict_types=1);

use App\Actions\FindAccount;
use App\Models\Author;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('normalises handles, DIDs and profile links', function (string $input, ?string $expected): void {
    expect(FindAccount::normalizeActor($input))->toBe($expected);
})->with([
    'handle' => ['alice.bsky.social', 'alice.bsky.social'],
    'with @ and case' => ['  @Alice.BSKY.social ', 'alice.bsky.social'],
    'custom domain' => ['example.com', 'example.com'],
    'did' => ['did:plc:abc123', 'did:plc:abc123'],
    'profile link' => ['https://bsky.app/profile/alice.bsky.social/post/3kabc', 'alice.bsky.social'],
    'profile link with did' => ['bsky.app/profile/did:plc:abc123', 'did:plc:abc123'],
    'no dot' => ['alice', null],
    'spaces' => ['alice bsky.social', null],
    'bad did' => ['did:plc:', null],
]);

it('looks up the account and stores it as an author', function (): void {
    Http::fake(['*/xrpc/app.bsky.actor.getProfile*' => Http::response([
        'did' => 'did:plc:alice', 'handle' => 'alice.bsky.social', 'displayName' => 'Alice', 'avatar' => 'https://cdn.example/a.jpg',
    ])]);

    $author = resolve(FindAccount::class)->handle('alice.bsky.social');

    expect($author?->did)->toBe('did:plc:alice')
        ->and(Author::query()->sole()->only(['handle', 'display_name', 'avatar_url']))->toBe([
            'handle' => 'alice.bsky.social', 'display_name' => 'Alice', 'avatar_url' => 'https://cdn.example/a.jpg',
        ]);
    Http::assertSent(fn (Request $request): bool => $request['actor'] === 'alice.bsky.social');
});

it('updates an author that is already known', function (): void {
    Author::factory()->create(['did' => 'did:plc:alice', 'handle' => 'old.bsky.social']);
    Http::fake(['*' => Http::response(['did' => 'did:plc:alice', 'handle' => 'new.bsky.social'])]);

    resolve(FindAccount::class)->handle('new.bsky.social');

    expect(Author::query()->sole()->handle)->toBe('new.bsky.social');
});

it('returns null for unknown accounts', function (): void {
    Http::fake(['*' => Http::response(['error' => 'InvalidRequest', 'message' => 'Profile not found'], 400)]);

    expect(resolve(FindAccount::class)->handle('nobody.bsky.social'))->toBeNull()
        ->and(Author::query()->count())->toBe(0);
});

it('throws when Bluesky cannot be reached', function (): void {
    Http::fake(['*' => Http::failedConnection()]);

    resolve(FindAccount::class)->handle('alice.bsky.social');
})->throws(ConnectionException::class);
