<?php

declare(strict_types=1);

use App\Actions\ResolveAuthors;
use App\Models\Author;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function profilesResponse(array $profiles): array
{
    return ['public.api.bsky.app/xrpc/app.bsky.actor.getProfiles*' => Http::response(['profiles' => $profiles])];
}

it('resolves new authors and updates a changed handle', function (): void {
    Author::factory()->unresolved()->create(['did' => 'did:plc:new']);
    Author::factory()->create(['did' => 'did:plc:old', 'handle' => 'old.bsky.social', 'resolved_at' => now()->subDays(2)]);
    Http::fake(profilesResponse([
        ['did' => 'did:plc:new', 'handle' => 'new.bsky.social', 'displayName' => 'New', 'avatar' => 'https://cdn.example/a.jpg'],
        ['did' => 'did:plc:old', 'handle' => 'renamed.bsky.social'],
    ]));

    expect(resolve(ResolveAuthors::class)->handle())->toBe(2);

    expect(Author::query()->find('did:plc:new'))
        ->handle->toBe('new.bsky.social')
        ->display_name->toBe('New')
        ->avatar_url->toBe('https://cdn.example/a.jpg')
        ->and(Author::query()->find('did:plc:old')->handle)->toBe('renamed.bsky.social');

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'actors=did%3Aplc%3Anew')
        && str_contains($request->url(), 'actors=did%3Aplc%3Aold'));
});

it('skips authors resolved recently', function (): void {
    Author::factory()->create(['resolved_at' => now()->subHour()]);
    Http::fake();

    expect(resolve(ResolveAuthors::class)->handle())->toBe(0);
    Http::assertNothingSent();
});

it('looks up profiles in batches of 25', function (): void {
    Author::factory()->unresolved()->count(30)->create();
    Http::fake(profilesResponse([]));

    resolve(ResolveAuthors::class)->handle();

    Http::assertSentCount(2);
});

it('marks authors without a profile as resolved so they are not retried every run', function (): void {
    Author::factory()->unresolved()->create(['did' => 'did:plc:gone']);
    Http::fake(profilesResponse([]));

    resolve(ResolveAuthors::class)->handle();

    expect(Author::query()->find('did:plc:gone')->resolved_at)->not->toBeNull();
});

it('leaves authors unresolved when the lookup fails', function (): void {
    Author::factory()->unresolved()->create(['did' => 'did:plc:wait']);
    Http::fake(['*' => Http::response(status: 503)]);

    expect(resolve(ResolveAuthors::class)->handle())->toBe(0)
        ->and(Author::query()->find('did:plc:wait')->resolved_at)->toBeNull();
});
