<?php

declare(strict_types=1);

use App\Actions\RefreshFeed;
use App\Enums\FilterType;
use App\Jobs\RefreshFeedJob;
use App\Models\AccountFilter;
use App\Models\Author;
use App\Models\Hashtag;
use App\Models\Post;
use App\Models\Setting;
use App\Services\FeedBookmark;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

it('renders stored posts newest first with author and matched tags', function (): void {
    $hashtag = Hashtag::factory()->create(['tag' => 'php']);
    $author = Author::factory()->create(['display_name' => 'Ann', 'handle' => 'ann.bsky.social']);
    Post::factory()->for($author)->hasAttached($hashtag)->create(['text' => 'Older post', 'posted_at' => now()->subHour()]);
    Post::factory()->for($author)->create(['text' => 'Newer post', 'posted_at' => now()]);

    $this->get(route('home'))
        ->assertOk()
        ->assertSeeInOrder(['Newer post', 'Older post'])
        ->assertSee('Ann')
        ->assertSee('@ann.bsky.social')
        ->assertSee('#php');
});

it('shows the DID for authors not resolved yet', function (): void {
    Post::factory()->for(Author::factory()->unresolved()->create(['did' => 'did:plc:pending']))->create();

    Livewire::test('pages::feed')->assertSee('did:plc:pending');
});

it('points to settings when nothing is followed', function (): void {
    Livewire::test('pages::feed')->assertSee('Add hashtags or accounts in Settings');
});

it('dispatches a refresh and reports new posts once it finishes', function (): void {
    Queue::fake();
    Post::factory()->create();

    $component = Livewire::test('pages::feed')
        ->call('refresh')
        ->assertSet('refreshing', true)
        ->assertSee('Refreshing…');

    Queue::assertPushed(RefreshFeedJob::class, 1);

    $component->call('checkRefresh')->assertSet('refreshing', true);

    Post::factory()->count(2)->create();
    Setting::put(Setting::JetstreamLastRun, ['finished_at' => now()->addSecond()->toIso8601String()]);
    Cache::flush();

    $component->call('checkRefresh')
        ->assertSet('refreshing', false)
        ->assertSee('2 new posts.')
        ->assertDispatched('feed-updated');
});

it('tells the user when no queue worker picks up the refresh', function (): void {
    Queue::fake();

    $component = Livewire::test('pages::feed')->call('refresh');

    $this->travel(RefreshFeed::WorkerExpectedWithinSeconds + 1)->seconds();

    $component->call('checkRefresh')
        ->assertSet('waitingForWorker', true)
        ->assertSee('Waiting for a queue worker');

    $this->travel(11)->minutes();

    $component->call('checkRefresh')
        ->assertSet('refreshing', false)
        ->assertSet('waitingForWorker', false)
        ->assertSee('The refresh did not run');
});

it('does not queue a second refresh while one is pending', function (): void {
    Queue::fake();
    RefreshFeed::markRequested();

    Livewire::test('pages::feed')
        ->assertSet('refreshing', true)
        ->call('refresh');

    Queue::assertNothingPushed();
});

it('highlights unseen posts and marks a divider at the bookmark', function (): void {
    $seen = Post::factory()->create(['text' => 'Seen one', 'posted_at' => now()->subHour()]);
    Post::factory()->create(['text' => 'Unseen one', 'posted_at' => now()]);
    FeedBookmark::markSeenUpTo($seen->id);

    Livewire::test('pages::feed')
        ->assertSee('1 unseen')
        ->assertSeeInOrder(['Unseen one', 'Seen before', 'Seen one']);
});

it('marks posts as seen up to a post and all at once, never moving back', function (): void {
    [$first, $second, $third] = Post::factory()->count(3)->create();

    $component = Livewire::test('pages::feed')
        ->call('markSeenUpTo', $second->id)
        ->assertDispatched('feed-updated');

    expect(FeedBookmark::postId())->toBe($second->id)
        ->and(FeedBookmark::unseenCount())->toBe(1);

    $component->call('markSeenUpTo', $first->id);
    expect(FeedBookmark::postId())->toBe($second->id);

    $component->call('markAllSeen');
    expect(FeedBookmark::postId())->toBe($third->id)
        ->and(FeedBookmark::unseenCount())->toBe(0);
});

it('filters to unseen posts', function (): void {
    $seen = Post::factory()->create(['text' => 'Seen one']);
    Post::factory()->create(['text' => 'Unseen one']);
    FeedBookmark::markSeenUpTo($seen->id);

    Livewire::test('pages::feed')
        ->set('unseenOnly', true)
        ->assertSee('Unseen one')
        ->assertDontSee('Seen one');
});

it('warns about errors and gaps from the last run', function (): void {
    Setting::put(Setting::JetstreamLastRun, ['finished_at' => now()->toIso8601String(), 'gap_seconds' => 120, 'error' => 'Connection dropped.']);

    Livewire::test('pages::feed')
        ->assertSee('Connection dropped.')
        ->assertSee('Some posts were missed');
});

it('shows the unseen count in the navigation and updates it', function (): void {
    Post::factory()->create();

    $badge = Livewire::test('unseen-count')->assertSeeHtml('title="Unseen posts">1</span>');

    FeedBookmark::markAllSeen();

    $badge->dispatch('feed-updated')->assertDontSeeHtml('Unseen posts');
});

it('offers a hover menu on hashtags in post text and on badges', function (): void {
    $followed = Hashtag::factory()->create(['tag' => 'php']);
    Post::factory()->hasAttached($followed)->create([
        'text' => '#PHP #Rust',
        'facets' => [
            ['index' => ['byteStart' => 0, 'byteEnd' => 4], 'features' => [['$type' => 'app.bsky.richtext.facet#tag', 'tag' => 'PHP']]],
            ['index' => ['byteStart' => 5, 'byteEnd' => 10], 'features' => [['$type' => 'app.bsky.richtext.facet#tag', 'tag' => 'Rust']]],
        ],
    ]);

    Livewire::test('pages::feed')
        ->assertSeeHtml('wire:click="followHashtag(\'rust\')"')
        ->assertSeeHtml('wire:click="blockHashtag(\'rust\')"')
        ->assertSeeHtml('wire:click="blockHashtag(\'php\')"')
        ->assertDontSeeHtml('wire:click="followHashtag(\'php\')"')
        ->assertSee('Move to blocked');
});

it('follows, blocks and moves hashtags from the hover menu', function (): void {
    Hashtag::factory()->create(['tag' => 'php']);

    Livewire::test('pages::feed')
        ->call('followHashtag', 'Rust')
        ->assertSee('#rust is now followed')
        ->call('blockHashtag', 'PHP')
        ->assertSee('#php is now blocked');

    expect(Hashtag::query()->pluck('type', 'tag')->all())->toBe([
        'php' => FilterType::Block,
        'rust' => FilterType::Follow,
    ]);
});

it('reactivates a paused hashtag when chosen from the menu', function (): void {
    $hashtag = Hashtag::factory()->inactive()->create(['tag' => 'php']);

    Livewire::test('pages::feed')->call('followHashtag', 'php');

    expect($hashtag->refresh()->is_active)->toBeTrue();
});

it('rejects invalid hashtags from the menu', function (): void {
    Livewire::test('pages::feed')
        ->call('followHashtag', 'two words')
        ->assertSee("can't be used as a hashtag filter");

    expect(Hashtag::query()->count())->toBe(0);
});

it('offers a hover menu on author names based on their current list', function (): void {
    $followed = Author::factory()->create(['did' => 'did:plc:fan']);
    AccountFilter::factory()->for($followed)->create();
    Post::factory()->for($followed)->create();
    Post::factory()->for(Author::factory()->create(['did' => 'did:plc:new']))->create();

    Livewire::test('pages::feed')
        ->assertSeeHtml('wire:click="followAccount(\'did:plc:new\')"')
        ->assertSeeHtml('wire:click="blockAccount(\'did:plc:new\')"')
        ->assertDontSeeHtml('wire:click="followAccount(\'did:plc:fan\')"')
        ->assertSee('Move to blocked');
});

it('follows, blocks and moves accounts from the hover menu', function (): void {
    Author::factory()->create(['did' => 'did:plc:alice', 'display_name' => 'Alice']);
    Author::factory()->create(['did' => 'did:plc:troll', 'display_name' => 'Troll']);

    Livewire::test('pages::feed')
        ->call('followAccount', 'did:plc:alice')
        ->assertSee('Alice is now followed')
        ->call('blockAccount', 'did:plc:troll')
        ->assertSee('Troll is now blocked')
        ->call('blockAccount', 'did:plc:alice');

    expect(AccountFilter::query()->pluck('type', 'author_did')->all())->toBe([
        'did:plc:alice' => FilterType::Block,
        'did:plc:troll' => FilterType::Block,
    ]);
});

it('ignores unknown accounts from the menu', function (): void {
    Livewire::test('pages::feed')
        ->call('followAccount', 'did:plc:ghost')
        ->assertSee("That account isn't in the feed any more.");

    expect(AccountFilter::query()->count())->toBe(0);
});

it('opens post images in a keyboard-navigable slider', function (): void {
    Post::factory()->for(Author::factory()->create(['did' => 'did:plc:pics']))->create([
        'images' => [['cid' => 'bafyone', 'alt' => 'A cat'], ['cid' => 'bafytwo', 'alt' => '']],
    ]);

    Livewire::test('pages::feed')
        ->assertSeeHtml('https://cdn.bsky.app/img/feed_thumbnail/plain/did:plc:pics/bafyone@jpeg')
        ->assertSeeHtml('aria-roledescription="carousel"')
        ->assertSeeHtml('aria-label="Open image 1 of 2: A cat"')
        ->assertSeeHtml('aria-label="Next image"')
        ->assertSeeHtml('aria-label="Show image 2"')
        ->assertSeeHtml('feed_fullsize')
        ->assertSeeHtml('bafytwo@jpeg');
});

it('leaves out slider controls for a single image', function (): void {
    Post::factory()->create(['images' => [['cid' => 'bafyone', 'alt' => '']]]);

    Livewire::test('pages::feed')
        ->assertSeeHtml('aria-roledescription="carousel"')
        ->assertDontSeeHtml('aria-label="Next image"');
});
