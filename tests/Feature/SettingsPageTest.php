<?php

declare(strict_types=1);

use App\Models\AccountFilter;
use App\Models\Author;
use App\Models\Feed;
use App\Models\Hashtag;
use App\Models\Post;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

it('opens on the main feed with a tab for every feed and for blocks', function (): void {
    Feed::factory()->create(['name' => 'Work']);
    Hashtag::factory()->count(2)->create();
    Hashtag::factory()->blocked()->create();

    $this->get(route('settings'))->assertOk()
        ->assertSeeInOrder(['Main', '2', 'Work', '0', 'Blocked', '1'])
        ->assertSee('Followed hashtags')
        ->assertSee('Followed accounts')
        ->assertSeeText("The main feed can't be deleted.")
        ->assertDontSee('Blocked hashtags');
});

it('switches tabs and keeps the tab in the URL', function (): void {
    $work = Feed::factory()->create(['name' => 'Work']);
    Hashtag::factory()->for($work)->create(['tag' => 'laravel']);
    Hashtag::factory()->create(['tag' => 'mainonly']);
    Hashtag::factory()->blocked()->create(['tag' => 'spam']);

    Livewire::test('pages::settings')
        ->assertSee('#mainonly')
        ->set('tab', (string) $work->id)
        ->assertSee('#laravel')
        ->assertDontSee('#mainonly')
        ->assertSet('feedName', 'Work')
        ->set('tab', 'blocked')
        ->assertSee('Blocked hashtags')
        ->assertSee('#spam')
        ->assertDontSee('#laravel');

    $this->get(route('settings', ['tab' => 'blocked']))->assertSee('Blocked accounts')->assertDontSee('Followed hashtags');
});

it('creates, renames and validates feeds', function (): void {
    Feed::factory()->create(['name' => 'Work']);

    $component = Livewire::test('pages::settings')
        ->set('newFeedName', '  Hobby ')
        ->call('createFeed')
        ->assertHasNoErrors();

    $hobby = Feed::query()->where('name', 'Hobby')->sole();
    $component->assertSet('tab', (string) $hobby->id)
        ->assertSet('feedName', 'Hobby')
        ->assertSet('newFeedName', '')
        ->set('newFeedName', 'Work')
        ->call('createFeed')
        ->assertHasErrors(['newFeedName' => 'There is already a feed with that name.'])
        ->set('newFeedName', '')
        ->call('createFeed')
        ->assertHasErrors(['newFeedName' => 'Enter a name for the feed.'])
        ->set('feedName', 'Fandom')
        ->call('renameFeed')
        ->assertHasNoErrors(['feedName'])
        ->set('feedName', 'Work')
        ->call('renameFeed')
        ->assertHasErrors(['feedName' => 'There is already a feed with that name.']);

    expect($hobby->refresh()->name)->toBe('Fandom');
});

it('deletes a feed with its follows and the posts that were only in it', function (): void {
    $work = Feed::factory()->create(['name' => 'Work']);
    Hashtag::factory()->for($work)->create();
    AccountFilter::factory()->for($work)->create();
    $onlyInWork = Post::factory()->inFeed($work)->create();
    $shared = Post::factory()->inFeed($work)->inFeed()->create();
    $blocked = Hashtag::factory()->blocked()->create();

    Livewire::withQueryParams(['tab' => (string) $work->id])->test('pages::settings')
        ->assertSeeHtml('wire:confirm=')
        ->call('deleteFeed')
        ->assertSet('tab', '');

    expect(Feed::query()->pluck('name')->all())->toBe(['Main'])
        ->and(Post::query()->pluck('id')->all())->toBe([$shared->id])
        ->and(Post::query()->find($onlyInWork->id))->toBeNull()
        ->and(Hashtag::query()->pluck('id')->all())->toBe([$blocked->id])
        ->and(AccountFilter::query()->count())->toBe(0);
});

it('never deletes the main feed', function (): void {
    Livewire::test('pages::settings')
        ->assertDontSee('Delete feed')
        ->call('deleteFeed');

    expect(Feed::query()->where('is_main', true)->count())->toBe(1);
});

it('follows normalised hashtags in the open feed and blocks them globally', function (): void {
    $work = Feed::factory()->create();

    Livewire::withQueryParams(['tab' => (string) $work->id])->test('pages::settings')
        ->set('followTag', '#Laravel')
        ->call('followHashtag')
        ->assertHasNoErrors()
        ->assertSet('followTag', '')
        ->assertSee('#laravel')
        ->set('tab', 'blocked')
        ->set('blockTag', 'Spam')
        ->call('blockHashtag')
        ->assertSee('#spam');

    expect(Hashtag::query()->get(['tag', 'type', 'feed_id'])->toArray())->toBe([
        ['tag' => 'laravel', 'type' => 'follow', 'feed_id' => $work->id],
        ['tag' => 'spam', 'type' => 'block', 'feed_id' => null],
    ]);
});

it('lets the same hashtag be followed in several feeds', function (): void {
    $work = Feed::factory()->create();
    Hashtag::factory()->create(['tag' => 'php']);

    Livewire::withQueryParams(['tab' => (string) $work->id])->test('pages::settings')
        ->set('followTag', 'php')
        ->call('followHashtag')
        ->assertHasNoErrors();

    expect(Hashtag::query()->where('tag', 'php')->count())->toBe(2);
});

it('validates hashtags', function (string $input): void {
    Livewire::test('pages::settings')
        ->set('followTag', $input)
        ->call('followHashtag')
        ->assertHasErrors('followTag');

    expect(Hashtag::query()->count())->toBe(0);
})->with(['empty' => '', 'just a hash' => '#', 'spaces' => 'two words', 'too long' => str_repeat('a', 65)]);

it('rejects duplicate follows, duplicate blocks and follows of blocked hashtags', function (): void {
    Hashtag::factory()->create(['tag' => 'php']);
    Hashtag::factory()->blocked()->create(['tag' => 'spam']);

    Livewire::test('pages::settings')
        ->set('followTag', 'PHP')
        ->call('followHashtag')
        ->assertHasErrors(['followTag' => '#php is already followed in Main.'])
        ->set('followTag', 'spam')
        ->call('followHashtag')
        ->assertHasErrors(['followTag' => '#spam is blocked everywhere. Unblock it on the Blocked tab first.'])
        ->set('tab', 'blocked')
        ->set('blockTag', 'spam')
        ->call('blockHashtag')
        ->assertHasErrors(['blockTag' => '#spam is already blocked.']);

    expect(Hashtag::query()->count())->toBe(2);
});

it('marks followed hashtags that a block overrides', function (): void {
    Hashtag::factory()->create(['tag' => 'php']);
    Hashtag::factory()->blocked()->create(['tag' => 'php']);

    Livewire::test('pages::settings')->assertSeeHtml('title="Blocked everywhere, so this follow collects nothing"');
});

it('pauses and deletes hashtags without touching stored posts', function (): void {
    $hashtag = Hashtag::factory()->create(['tag' => 'php']);
    Post::factory()->inFeed()->hasAttached($hashtag)->create();

    $component = Livewire::test('pages::settings')->call('toggleHashtag', $hashtag->id);
    expect($hashtag->refresh()->is_active)->toBeFalse();

    $component->call('deleteHashtag', $hashtag->id)->assertDontSee('#php');
    expect(Hashtag::query()->count())->toBe(0)
        ->and(Post::query()->count())->toBe(1);
});

it('follows accounts by handle in the open feed and blocks them globally, stored by DID', function (): void {
    $work = Feed::factory()->create();
    Http::fake(['*/xrpc/app.bsky.actor.getProfile*' => Http::sequence()
        ->push(['did' => 'did:plc:alice', 'handle' => 'alice.bsky.social', 'displayName' => 'Alice'])
        ->push(['did' => 'did:plc:troll', 'handle' => 'troll.bsky.social'])]);

    Livewire::withQueryParams(['tab' => (string) $work->id])->test('pages::settings')
        ->set('followHandle', '@alice.bsky.social')
        ->call('followAccount')
        ->assertHasNoErrors()
        ->assertSet('followHandle', '')
        ->assertSee('Alice')
        ->assertSee('@alice.bsky.social')
        ->set('tab', 'blocked')
        ->set('blockHandle', 'https://bsky.app/profile/troll.bsky.social')
        ->call('blockAccount')
        ->assertSee('troll.bsky.social');

    expect(AccountFilter::query()->get(['author_did', 'type', 'feed_id'])->toArray())->toBe([
        ['author_did' => 'did:plc:alice', 'type' => 'follow', 'feed_id' => $work->id],
        ['author_did' => 'did:plc:troll', 'type' => 'block', 'feed_id' => null],
    ]);
});

it('explains why an account could not be added', function (?Closure $fake, string $input, string $message): void {
    $fake instanceof Closure ? $fake() : Http::fake();

    Livewire::test('pages::settings')
        ->set('followHandle', $input)
        ->call('followAccount')
        ->assertHasErrors(['followHandle' => $message]);

    expect(AccountFilter::query()->count())->toBe(0);
})->with([
    'empty' => [null, ' ', 'Enter a handle.'],
    'invalid' => [null, 'not a handle', 'Enter a handle like alice.bsky.social, a DID or a bsky.app profile link.'],
    'unknown' => [fn () => Http::fake(['*' => Http::response(['error' => 'InvalidRequest'], 400)]), 'nobody.bsky.social', 'No Bluesky account found for nobody.bsky.social.'],
    'unreachable' => [fn () => Http::fake(['*' => Http::failedConnection()]), 'alice.bsky.social', "Bluesky couldn't be reached. Try again in a moment."],
    'server error' => [fn () => Http::fake(['*' => Http::response(status: 502)]), 'alice.bsky.social', "Bluesky couldn't be reached. Try again in a moment."],
]);

it('rejects duplicate account follows, duplicate blocks and follows of blocked accounts', function (): void {
    $alice = Author::factory()->create(['did' => 'did:plc:alice', 'display_name' => 'Alice']);
    AccountFilter::factory()->for($alice)->create();
    AccountFilter::factory()->blocked()->for(Author::factory()->create(['did' => 'did:plc:troll', 'display_name' => 'Troll']))->create();
    Http::fake(['*' => Http::sequence()
        ->push(['did' => 'did:plc:alice', 'displayName' => 'Alice'])
        ->push(['did' => 'did:plc:troll', 'displayName' => 'Troll'])
        ->push(['did' => 'did:plc:troll', 'displayName' => 'Troll'])]);

    Livewire::test('pages::settings')
        ->set('followHandle', 'alice.bsky.social')
        ->call('followAccount')
        ->assertHasErrors(['followHandle' => 'Alice is already followed in Main.'])
        ->set('followHandle', 'troll.bsky.social')
        ->call('followAccount')
        ->assertHasErrors(['followHandle' => 'Troll is blocked everywhere. Unblock them on the Blocked tab first.'])
        ->set('tab', 'blocked')
        ->set('blockHandle', 'troll.bsky.social')
        ->call('blockAccount')
        ->assertHasErrors(['blockHandle' => 'Troll is already blocked.']);

    expect(AccountFilter::query()->count())->toBe(2);
});

it('pauses and deletes accounts without touching stored posts', function (): void {
    $author = Author::factory()->create();
    $accountFilter = AccountFilter::factory()->for($author)->create();
    Post::factory()->for($author)->inFeed()->create();

    $component = Livewire::test('pages::settings')->call('toggleAccount', $accountFilter->id);
    expect($accountFilter->refresh()->is_active)->toBeFalse();

    $component->call('deleteAccount', $accountFilter->id);
    expect(AccountFilter::query()->count())->toBe(0)
        ->and(Author::query()->count())->toBe(1)
        ->and(Post::query()->count())->toBe(1);
});

it('shows the status of the last run', function (): void {
    Setting::put(Setting::JetstreamLastRun, [
        'finished_at' => now()->toIso8601String(),
        'processed' => 12345,
        'stored' => 7,
        'caught_up' => false,
        'lag_seconds' => 90,
        'gap_seconds' => 3600,
        'error' => 'Connection dropped.',
    ]);

    Livewire::test('pages::settings')
        ->assertSee('12,345')
        ->assertSee('1m 30s')
        ->assertSee('Posts were missed')
        ->assertSee('Connection dropped.');
});
it('explains when nothing has run yet', function (): void {
    Livewire::test('pages::settings')->assertSee('No refresh has run yet');
});

it('gives form inputs and actions different names so the browser can call the action', function (): void {
    $component = Livewire::test('pages::settings')->instance();
    $reflection = new ReflectionObject($component);

    $properties = collect($reflection->getProperties(ReflectionProperty::IS_PUBLIC))
        ->reject->isStatic()->map->getName();
    $methods = collect($reflection->getMethods(ReflectionMethod::IS_PUBLIC))->map->getName();

    expect($properties->intersect($methods)->values()->all())->toBe([]);
});
