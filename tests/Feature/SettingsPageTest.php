<?php

declare(strict_types=1);

use App\Enums\FilterType;
use App\Models\AccountFilter;
use App\Models\Author;
use App\Models\Hashtag;
use App\Models\Post;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

it('renders the settings page with the hashtags tab open', function (): void {
    $this->get(route('settings'))->assertOk()
        ->assertSee('Followed hashtags')
        ->assertSee('Blocked hashtags')
        ->assertDontSee('Followed accounts');
});

it('switches between the hashtags and accounts tabs and keeps the tab in the URL', function (): void {
    Hashtag::factory()->count(3)->create();
    AccountFilter::factory()->for(Author::factory()->create(['display_name' => 'Alice']))->create();

    Livewire::test('pages::settings')
        ->assertSeeHtml('aria-selected="true"')
        ->set('tab', 'accounts')
        ->assertSee('Followed accounts')
        ->assertSee('Alice')
        ->assertDontSee('Followed hashtags')
        ->set('tab', 'hashtags')
        ->assertSee('Followed hashtags')
        ->assertDontSee('Alice');

    $this->get(route('settings', ['tab' => 'accounts']))->assertSee('Followed accounts')->assertDontSee('Followed hashtags');
});

it('shows how many entries each tab holds', function (): void {
    Hashtag::factory()->count(3)->create();
    AccountFilter::factory()->blocked()->create();

    Livewire::test('pages::settings')
        ->assertSeeInOrder(['Hashtags', '3', 'Accounts', '1']);
});

it('adds normalised hashtags to each list', function (): void {
    Livewire::test('pages::settings')
        ->set('followTag', '#Laravel')
        ->call('add', 'follow')
        ->assertHasNoErrors()
        ->assertSet('followTag', '')
        ->set('blockTag', 'Spam')
        ->call('add', 'block')
        ->assertSee('#laravel')
        ->assertSee('#spam');

    expect(Hashtag::query()->pluck('type', 'tag')->all())->toBe([
        'laravel' => FilterType::Follow,
        'spam' => FilterType::Block,
    ]);
});

it('validates hashtags', function (string $input): void {
    Livewire::test('pages::settings')
        ->set('followTag', $input)
        ->call('add', 'follow')
        ->assertHasErrors('followTag');

    expect(Hashtag::query()->count())->toBe(0);
})->with(['empty' => '', 'just a hash' => '#', 'spaces' => 'two words', 'too long' => str_repeat('a', 65)]);

it('rejects duplicates and points to the other list', function (): void {
    Hashtag::factory()->create(['tag' => 'php']);

    Livewire::test('pages::settings')
        ->set('followTag', 'PHP')
        ->call('add', 'follow')
        ->assertHasErrors(['followTag' => '#php is already in this list.'])
        ->set('blockTag', 'php')
        ->call('add', 'block')
        ->assertHasErrors(['blockTag' => '#php is in the Followed list. Use “Move” there to switch it.']);

    expect(Hashtag::query()->count())->toBe(1);
});

it('toggles, moves and deletes hashtags without touching stored posts', function (): void {
    $hashtag = Hashtag::factory()->create(['tag' => 'php']);
    Post::factory()->hasAttached($hashtag)->create();

    $component = Livewire::test('pages::settings')->call('toggle', $hashtag->id);
    expect($hashtag->refresh()->is_active)->toBeFalse();

    $component->call('move', $hashtag->id);
    expect($hashtag->refresh()->type)->toBe(FilterType::Block);

    $component->call('delete', $hashtag->id)->assertDontSee('#php');
    expect(Hashtag::query()->count())->toBe(0)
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

it('adds accounts by handle to each list, stored by DID', function (): void {
    Http::fake(['*/xrpc/app.bsky.actor.getProfile*' => Http::sequence()
        ->push(['did' => 'did:plc:alice', 'handle' => 'alice.bsky.social', 'displayName' => 'Alice'])
        ->push(['did' => 'did:plc:troll', 'handle' => 'troll.bsky.social'])]);

    Livewire::withQueryParams(['tab' => 'accounts'])->test('pages::settings')
        ->set('followAccount', '@alice.bsky.social')
        ->call('addAccount', 'follow')
        ->assertHasNoErrors()
        ->assertSet('followAccount', '')
        ->set('blockAccount', 'https://bsky.app/profile/troll.bsky.social')
        ->call('addAccount', 'block')
        ->assertSee('Alice')
        ->assertSee('@alice.bsky.social')
        ->assertSee('troll.bsky.social');

    expect(AccountFilter::query()->pluck('type', 'author_did')->all())->toBe([
        'did:plc:alice' => FilterType::Follow,
        'did:plc:troll' => FilterType::Block,
    ]);
});

it('explains why an account could not be added', function (?Closure $fake, string $input, string $message): void {
    $fake instanceof Closure ? $fake() : Http::fake();

    Livewire::test('pages::settings')
        ->set('followAccount', $input)
        ->call('addAccount', 'follow')
        ->assertHasErrors(['followAccount' => $message]);

    expect(AccountFilter::query()->count())->toBe(0);
})->with([
    'empty' => [null, ' ', 'Enter a handle.'],
    'invalid' => [null, 'not a handle', 'Enter a handle like alice.bsky.social, a DID or a bsky.app profile link.'],
    'unknown' => [fn () => Http::fake(['*' => Http::response(['error' => 'InvalidRequest'], 400)]), 'nobody.bsky.social', 'No Bluesky account found for nobody.bsky.social.'],
    'unreachable' => [fn () => Http::fake(['*' => Http::failedConnection()]), 'alice.bsky.social', "Bluesky couldn't be reached. Try again in a moment."],
    'server error' => [fn () => Http::fake(['*' => Http::response(status: 502)]), 'alice.bsky.social', "Bluesky couldn't be reached. Try again in a moment."],
]);

it('rejects accounts already on a list', function (): void {
    AccountFilter::factory()->for(Author::factory()->create(['did' => 'did:plc:alice', 'display_name' => 'Alice']))->create();
    Http::fake(['*' => Http::response(['did' => 'did:plc:alice', 'handle' => 'alice.bsky.social', 'displayName' => 'Alice'])]);

    Livewire::test('pages::settings')
        ->set('followAccount', 'alice.bsky.social')
        ->call('addAccount', 'follow')
        ->assertHasErrors(['followAccount' => 'Alice is already in this list.'])
        ->set('blockAccount', 'alice.bsky.social')
        ->call('addAccount', 'block')
        ->assertHasErrors(['blockAccount' => 'Alice is in the Followed list. Use “Move” there to switch it.']);
});

it('toggles, moves and deletes accounts without touching stored posts', function (): void {
    $author = Author::factory()->create();
    $accountFilter = AccountFilter::factory()->for($author)->create();
    Post::factory()->for($author)->create();

    $component = Livewire::test('pages::settings')->call('toggleAccount', $accountFilter->id);
    expect($accountFilter->refresh()->is_active)->toBeFalse();

    $component->call('moveAccount', $accountFilter->id);
    expect($accountFilter->refresh()->type)->toBe(FilterType::Block);

    $component->call('deleteAccount', $accountFilter->id);
    expect(AccountFilter::query()->count())->toBe(0)
        ->and(Author::query()->count())->toBe(1)
        ->and(Post::query()->count())->toBe(1);
});
