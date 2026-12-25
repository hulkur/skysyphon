<?php

declare(strict_types=1);

use App\Actions\RefreshFeed;
use App\Enums\FilterType;
use App\Jobs\RefreshFeedJob;
use App\Models\AccountFilter;
use App\Models\Author;
use App\Models\Feed;
use App\Models\Hashtag;
use App\Models\Post;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

it('renders the main feed newest first with author and the tags matched in this feed', function (): void {
    $hashtag = Hashtag::factory()->create(['tag' => 'php']);
    $otherFeedTag = Hashtag::factory()->for(Feed::factory())->create(['tag' => 'elsewhere']);
    $author = Author::factory()->create(['display_name' => 'Ann', 'handle' => 'ann.bsky.social']);
    Post::factory()->for($author)->inFeed()->hasAttached($hashtag)->hasAttached($otherFeedTag)->create(['text' => 'Older post', 'posted_at' => now()->subHour()]);
    Post::factory()->for($author)->inFeed()->create(['text' => 'Newer post', 'posted_at' => now()]);

    $this->get(route('home'))
        ->assertOk()
        ->assertSeeInOrder(['Newer post', 'Older post'])
        ->assertSee('Ann')
        ->assertSee('@ann.bsky.social')
        ->assertSee('#php')
        ->assertDontSee('#elsewhere');
});

it('shows only the posts of the open feed', function (): void {
    $work = Feed::factory()->create(['name' => 'Work']);
    Post::factory()->inFeed()->create(['text' => 'Main only']);
    Post::factory()->inFeed($work)->create(['text' => 'Work only']);
    Post::factory()->inFeed()->inFeed($work)->create(['text' => 'In both']);

    $this->get(route('feeds.show', $work))
        ->assertOk()
        ->assertSee('Work only')
        ->assertSee('In both')
        ->assertDontSee('Main only');

    $this->get(route('home'))->assertSee('Main only')->assertSee('In both')->assertDontSee('Work only');
});

it('lists every feed with its unseen count in the switcher', function (): void {
    $work = Feed::factory()->create(['name' => 'Work']);
    Post::factory()->count(2)->inFeed($work)->create();

    Livewire::test('pages::feed')
        ->assertSeeInOrder(['Main', 'Work', '2'])
        ->assertSeeHtml('href="'.route('feeds.show', $work).'"')
        ->assertSeeHtml('aria-current="page"');
});

it('shows the DID for authors not resolved yet', function (): void {
    Post::factory()->for(Author::factory()->unresolved()->create(['did' => 'did:plc:pending']))->inFeed()->create();

    Livewire::test('pages::feed')->assertSee('did:plc:pending');
});

it('points to the feed filters when nothing is followed in the feed', function (): void {
    $work = Feed::factory()->create(['name' => 'Work']);
    Hashtag::factory()->create();

    Livewire::test('pages::feed', ['feed' => $work])
        ->assertSee('Nothing is followed in Work yet.')
        ->assertSeeHtml('href="'.route('settings', ['tab' => $work->id]).'"');
});

it('dispatches a refresh and reports new posts in this feed once it finishes', function (): void {
    Queue::fake();
    Post::factory()->inFeed()->create();

    $component = Livewire::test('pages::feed')
        ->call('refresh')
        ->assertSet('refreshing', true)
        ->assertSee('Refreshing…');

    Queue::assertPushed(RefreshFeedJob::class, 1);

    $component->call('checkRefresh')->assertSet('refreshing', true);

    Post::factory()->count(2)->inFeed()->create();
    Post::factory()->inFeed(Feed::factory()->create())->create();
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

it('highlights unseen posts and marks a divider at the seen position', function (): void {
    $seen = Post::factory()->inFeed()->create(['text' => 'Seen one', 'posted_at' => now()->subHour()]);
    Post::factory()->inFeed()->create(['text' => 'Unseen one', 'posted_at' => now()]);
    Feed::main()->markSeenUpTo($seen->id);

    Livewire::test('pages::feed')
        ->assertSee('1 unseen')
        ->assertSeeInOrder(['Unseen one', 'Seen before', 'Seen one']);
});

it('marks posts as seen per feed, never moving back', function (): void {
    $work = Feed::factory()->create();
    [$first, $second, $third] = Post::factory()->count(3)->inFeed()->inFeed($work)->create();

    $component = Livewire::test('pages::feed')
        ->call('markSeenUpTo', $second->id)
        ->assertDispatched('feed-updated');

    expect(Feed::main()->seen_post_id)->toBe($second->id)
        ->and(Feed::main()->unseenCount())->toBe(1);

    $component->call('markSeenUpTo', $first->id);
    expect(Feed::main()->seen_post_id)->toBe($second->id);

    $component->call('markAllSeen');
    expect(Feed::main()->seen_post_id)->toBe($third->id)
        ->and($work->refresh()->unseenCount())->toBe(3);
});

it('filters to unseen posts', function (): void {
    $seen = Post::factory()->inFeed()->create(['text' => 'Seen one']);
    Post::factory()->inFeed()->create(['text' => 'Unseen one']);
    Feed::main()->markSeenUpTo($seen->id);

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

it('counts posts unseen in any feed once in the navigation and updates it', function (): void {
    $work = Feed::factory()->create();
    Post::factory()->inFeed()->inFeed($work)->create();

    $badge = Livewire::test('unseen-count')->assertSeeHtml('title="Unseen posts">1</span>');

    Feed::main()->markAllSeen();
    $badge->dispatch('feed-updated')->assertSeeHtml('title="Unseen posts">1</span>');

    $work->markAllSeen();
    $badge->dispatch('feed-updated')->assertDontSeeHtml('Unseen posts');
});

it('offers a hover menu on hashtags based on this feed and global blocks', function (): void {
    $followed = Hashtag::factory()->create(['tag' => 'php']);
    Hashtag::factory()->blocked()->create(['tag' => 'spam']);
    Post::factory()->inFeed()->hasAttached($followed)->create([
        'text' => '#PHP #Rust #spam',
        'facets' => [
            ['index' => ['byteStart' => 0, 'byteEnd' => 4], 'features' => [['$type' => 'app.bsky.richtext.facet#tag', 'tag' => 'PHP']]],
            ['index' => ['byteStart' => 5, 'byteEnd' => 10], 'features' => [['$type' => 'app.bsky.richtext.facet#tag', 'tag' => 'Rust']]],
            ['index' => ['byteStart' => 11, 'byteEnd' => 16], 'features' => [['$type' => 'app.bsky.richtext.facet#tag', 'tag' => 'spam']]],
        ],
    ]);

    Livewire::test('pages::feed')
        ->assertSeeHtml('wire:click="followHashtag(\'rust\')"')
        ->assertSeeHtml('wire:click="blockHashtag(\'rust\')"')
        ->assertSeeHtml('wire:click="unfollowHashtag(\'php\')"')
        ->assertDontSeeHtml('wire:click="followHashtag(\'php\')"')
        ->assertSeeHtml('wire:click="unblockHashtag(\'spam\')"')
        ->assertDontSeeHtml('wire:click="blockHashtag(\'spam\')"')
        ->assertSee('Follow in Main')
        ->assertSee('Block everywhere');
});

it('follows and unfollows hashtags in the open feed only', function (): void {
    $work = Feed::factory()->create(['name' => 'Work']);
    Hashtag::factory()->create(['tag' => 'rust']);

    Livewire::test('pages::feed', ['feed' => $work])
        ->call('followHashtag', 'Rust')
        ->assertSee('#rust is now followed in Work');

    expect($work->hashtags()->pluck('tag')->all())->toBe(['rust'])
        ->and(Feed::main()->hashtags()->pluck('tag')->all())->toBe(['rust']);

    Livewire::test('pages::feed', ['feed' => $work])
        ->call('unfollowHashtag', 'rust')
        ->assertSee('#rust is no longer followed in Work');

    expect($work->hashtags()->count())->toBe(0)
        ->and(Feed::main()->hashtags()->count())->toBe(1);
});

it('blocks and unblocks hashtags everywhere, keeping follows', function (): void {
    Hashtag::factory()->create(['tag' => 'php']);

    $component = Livewire::test('pages::feed')
        ->call('blockHashtag', 'PHP')
        ->assertSee('#php is now blocked in every feed')
        ->call('followHashtag', 'php')
        ->assertSee('#php is blocked. Unblock it first.');

    expect(Hashtag::query()->ofType(FilterType::Block)->sole()->feed_id)->toBeNull()
        ->and(Feed::main()->hashtags()->count())->toBe(1);

    $component->call('unblockHashtag', 'php')->assertSee('#php is no longer blocked.');

    expect(Hashtag::query()->ofType(FilterType::Block)->count())->toBe(0);
});

it('reactivates a paused hashtag when followed from the menu', function (): void {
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

it('offers a hover menu on author names based on this feed and global blocks', function (): void {
    $followed = Author::factory()->create(['did' => 'did:plc:fan']);
    AccountFilter::factory()->for($followed)->create();
    Post::factory()->for($followed)->inFeed()->create();
    Post::factory()->for(Author::factory()->create(['did' => 'did:plc:new']))->inFeed()->create();
    $blocked = Author::factory()->create(['did' => 'did:plc:troll']);
    AccountFilter::factory()->blocked()->for($blocked)->create();
    Post::factory()->for($blocked)->inFeed()->create();

    Livewire::test('pages::feed')
        ->assertSeeHtml('wire:click="followAccount(\'did:plc:new\')"')
        ->assertSeeHtml('wire:click="blockAccount(\'did:plc:new\')"')
        ->assertSeeHtml('wire:click="unfollowAccount(\'did:plc:fan\')"')
        ->assertDontSeeHtml('wire:click="followAccount(\'did:plc:fan\')"')
        ->assertSeeHtml('wire:click="unblockAccount(\'did:plc:troll\')"');
});

it('follows, unfollows, blocks and unblocks accounts from the menu', function (): void {
    $work = Feed::factory()->create(['name' => 'Work']);
    Author::factory()->create(['did' => 'did:plc:alice', 'display_name' => 'Alice']);

    $component = Livewire::test('pages::feed', ['feed' => $work])
        ->call('followAccount', 'did:plc:alice')
        ->assertSee('Alice is now followed in Work');

    expect($work->accountFilters()->pluck('author_did')->all())->toBe(['did:plc:alice']);

    $component->call('blockAccount', 'did:plc:alice')
        ->assertSee('Alice is now blocked in every feed')
        ->call('followAccount', 'did:plc:alice')
        ->assertSee('Alice is blocked. Unblock them first.')
        ->call('unblockAccount', 'did:plc:alice')
        ->assertSee('Alice is no longer blocked.')
        ->call('unfollowAccount', 'did:plc:alice')
        ->assertSee('Alice is no longer followed in Work');

    expect(AccountFilter::query()->count())->toBe(0);
});

it('ignores unknown accounts from the menu', function (): void {
    Livewire::test('pages::feed')
        ->call('followAccount', 'did:plc:ghost')
        ->assertSee("That account isn't in the feed any more.");

    expect(AccountFilter::query()->count())->toBe(0);
});

it('opens post images in a keyboard-navigable slider', function (): void {
    Post::factory()->for(Author::factory()->create(['did' => 'did:plc:pics']))->inFeed()->create([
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
    Post::factory()->inFeed()->create(['images' => [['cid' => 'bafyone', 'alt' => '']]]);

    Livewire::test('pages::feed')
        ->assertSeeHtml('aria-roledescription="carousel"')
        ->assertDontSeeHtml('aria-label="Next image"');
});
