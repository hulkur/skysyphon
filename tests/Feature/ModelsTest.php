<?php

declare(strict_types=1);

use App\Enums\FilterType;
use App\Models\AccountFilter;
use App\Models\Author;
use App\Models\Hashtag;
use App\Models\Post;
use App\Models\Setting;

it('normalises hashtags on save', function (string $input, string $expected): void {
    $hashtag = Hashtag::factory()->create(['tag' => $input]);

    expect($hashtag->tag)->toBe($expected);
})->with([
    'leading hash' => ['#Laravel', 'laravel'],
    'whitespace' => ['  php  ', 'php'],
    'full-width hash' => ['＃Bluesky', 'bluesky'],
    'unicode' => ['#ÜberTag', 'übertag'],
]);

it('scopes hashtags by type and active state', function (): void {
    $followed = Hashtag::factory()->create();
    Hashtag::factory()->inactive()->create();
    Hashtag::factory()->blocked()->create();

    expect(Hashtag::query()->active()->ofType(FilterType::Follow)->pluck('id')->all())
        ->toBe([$followed->id]);
});

it('links posts to authors by DID', function (): void {
    $author = Author::factory()->create();
    $post = Post::factory()->for($author)->create();

    expect($post->author->is($author))->toBeTrue()
        ->and($author->posts)->toHaveCount(1);
});

it('builds web and image URLs from the DID', function (): void {
    $post = Post::factory()->create([
        'author_did' => Author::factory()->create(['did' => 'did:plc:abc'])->did,
        'uri' => 'at://did:plc:abc/app.bsky.feed.post/3kxyz',
        'images' => [['cid' => 'bafy123', 'alt' => 'A cat']],
    ]);

    expect($post->webUrl())->toBe('https://bsky.app/profile/did:plc:abc/post/3kxyz')
        ->and($post->imageUrls())->toBe([[
            'thumb' => 'https://cdn.bsky.app/img/feed_thumbnail/plain/did:plc:abc/bafy123@jpeg',
            'full' => 'https://cdn.bsky.app/img/feed_fullsize/plain/did:plc:abc/bafy123@jpeg',
            'alt' => 'A cat',
        ]]);
});

it('falls back from display name to handle to DID', function (): void {
    expect(Author::factory()->make(['display_name' => 'Ann'])->displayName())->toBe('Ann')
        ->and(Author::factory()->make(['display_name' => '', 'handle' => 'ann.bsky.social'])->displayName())->toBe('ann.bsky.social')
        ->and(Author::factory()->unresolved()->make(['did' => 'did:plc:x'])->displayName())->toBe('did:plc:x');
});

it('stores and reads settings', function (): void {
    expect(Setting::get('missing', 'fallback'))->toBe('fallback');

    Setting::put(Setting::JetstreamCursor, 1734600000000000);
    Setting::put(Setting::JetstreamCursor, 1734600000000001);

    expect(Setting::get(Setting::JetstreamCursor))->toBe(1734600000000001)
        ->and(Setting::query()->count())->toBe(1);
});

it('names an account filter by its DID when the author is not stored', function (): void {
    $accountFilter = AccountFilter::factory()->make(['author_did' => 'did:plc:orphan'])->setRelation('author', null);

    expect($accountFilter->displayName())->toBe('did:plc:orphan');
});
