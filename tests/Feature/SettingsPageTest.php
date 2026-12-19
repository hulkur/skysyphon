<?php

declare(strict_types=1);

use App\Enums\HashtagType;
use App\Models\Hashtag;
use App\Models\Post;
use App\Models\Setting;
use Livewire\Livewire;

it('renders the settings page', function (): void {
    $this->get(route('settings'))->assertOk()->assertSee('Followed hashtags')->assertSee('Blocked hashtags');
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
        'laravel' => HashtagType::Follow,
        'spam' => HashtagType::Block,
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
    expect($hashtag->refresh()->type)->toBe(HashtagType::Block);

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
