<?php

declare(strict_types=1);

use App\Actions\CatchUpJetstream;
use App\Actions\RefreshFeed;
use App\Jobs\RefreshFeedJob;
use App\Models\Author;
use App\Models\Hashtag;
use App\Models\Post;
use App\Models\Setting;
use App\Services\Jetstream\JetstreamConnection;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;
use Tests\Fakes\FakeJetstreamConnection;

beforeEach(function (): void {
    Http::fake(['*' => Http::response(['profiles' => [['did' => 'did:plc:ann', 'handle' => 'ann.bsky.social']]])]);
    Hashtag::factory()->create(['tag' => 'laravel']);
    $nowUs = (int) now()->format('Uu');
    Setting::put(Setting::JetstreamCursor, $nowUs - 5_000_000);
    app()->instance(JetstreamConnection::class, new FakeJetstreamConnection([
        jetstreamPost(['laravel'], did: 'did:plc:ann', timeUs: $nowUs - 1_000_000),
        jetstreamPost(['laravel'], timeUs: $nowUs + 1_000_000),
    ]));
});

it('stores posts and resolves their authors', function (): void {
    $this->artisan('feed:refresh')
        ->expectsOutputToContain('stored 2 new posts')
        ->assertSuccessful();

    expect(Post::query()->count())->toBe(2)
        ->and(Author::query()->find('did:plc:ann')->handle)->toBe('ann.bsky.social');
});

it('reports when the cursor is initialised', function (): void {
    Setting::query()->delete();

    $this->artisan('feed:refresh')
        ->expectsOutputToContain('cursor initialised')
        ->assertSuccessful();
});

it('does nothing while another refresh is running', function (): void {
    CatchUpJetstream::lock()->get();

    $this->artisan('feed:refresh')
        ->expectsOutputToContain('already running')
        ->assertSuccessful();

    expect(Post::query()->count())->toBe(0);
});

it('fails when the connection drops', function (): void {
    app()->instance(JetstreamConnection::class, new FakeJetstreamConnection([], failAfterEvents: true));

    $this->artisan('feed:refresh')->assertFailed();
});

it('is scheduled every 15 minutes without overlapping', function (): void {
    $event = collect(resolve(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, 'feed:refresh'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('*/15 * * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('runs the refresh from the queued job and clears the pending request', function (): void {
    RefreshFeed::markRequested();

    expect(RefreshFeed::isPending())->toBeTrue();

    dispatch(new RefreshFeedJob);

    expect(Post::query()->count())->toBe(2)
        ->and(RefreshFeed::isPending())->toBeFalse();
});
