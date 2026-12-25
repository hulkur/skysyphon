<?php

declare(strict_types=1);

use App\Models\AccountFilter;
use App\Models\Author;
use App\Models\Feed;
use App\Models\Hashtag;
use App\Models\Post;
use App\Services\Jetstream\FeedFilter;
use App\Services\Jetstream\PostIngestor;

function ingest(array $event): bool
{
    return new PostIngestor(FeedFilter::fromDatabase())->ingest($event);
}

beforeEach(function (): void {
    $this->laravel = Hashtag::factory()->create(['tag' => 'laravel']);
    $this->php = Hashtag::factory()->create(['tag' => 'php']);
    Hashtag::factory()->blocked()->create(['tag' => 'spam']);
});

it('stores a post matching any followed tag and records which tags matched', function (): void {
    expect(ingest(jetstreamPost(['Laravel'], did: 'did:plc:ann', rkey: '3kabc')))->toBeTrue();

    $post = Post::query()->sole();

    expect($post->uri)->toBe('at://did:plc:ann/app.bsky.feed.post/3kabc')
        ->and($post->author_did)->toBe('did:plc:ann')
        ->and($post->author)->not->toBeNull()
        ->and($post->hashtags->pluck('tag')->all())->toBe(['laravel']);
});

it('records every followed tag a post matches', function (): void {
    ingest(jetstreamPost(['laravel', 'PHP', 'other']));

    expect(Post::query()->sole()->hashtags->pluck('tag')->sort()->values()->all())->toBe(['laravel', 'php']);
});

it('matches tags from the record tags field', function (): void {
    expect(ingest(jetstreamPost(record: ['tags' => ['#php']])))->toBeTrue();
});

it('ignores posts without a followed tag', function (): void {
    expect(ingest(jetstreamPost(['rust'])))->toBeFalse()
        ->and(Post::query()->count())->toBe(0);
});

it('rejects posts with a blocked tag even when a followed tag matches', function (array $event): void {
    expect(ingest($event))->toBeFalse()
        ->and(Post::query()->count())->toBe(0);
})->with([
    'facet' => fn (): array => jetstreamPost(['laravel', 'SPAM']),
    'tags field' => fn (): array => jetstreamPost(['laravel'], record: ['tags' => ['spam']]),
]);

it('ignores inactive tags', function (): void {
    Hashtag::factory()->inactive()->create(['tag' => 'go']);
    Hashtag::factory()->blocked()->inactive()->create(['tag' => 'meh']);

    expect(ingest(jetstreamPost(['go'])))->toBeFalse()
        ->and(ingest(jetstreamPost(['laravel', 'meh'])))->toBeTrue();
});

it('skips replies', function (): void {
    $reply = ['reply' => ['root' => ['uri' => 'at://x', 'cid' => 'c'], 'parent' => ['uri' => 'at://x', 'cid' => 'c']]];

    expect(ingest(jetstreamPost(['laravel'], record: $reply)))->toBeFalse();
});

it('ignores delete and update commits and non-commit events', function (): void {
    Post::factory()->create(['uri' => 'at://did:plc:author/app.bsky.feed.post/3kgone']);

    expect(ingest(jetstreamPost(['laravel'], rkey: '3kgone', operation: 'delete')))->toBeFalse()
        ->and(ingest(jetstreamPost(['laravel'], operation: 'update')))->toBeFalse()
        ->and(ingest(['did' => 'did:plc:x', 'time_us' => 1, 'kind' => 'identity', 'identity' => []]))->toBeFalse()
        ->and(Post::query()->count())->toBe(1);
});

it('does not store the same post twice', function (): void {
    $event = jetstreamPost(['laravel']);

    expect(ingest($event))->toBeTrue()
        ->and(ingest($event))->toBeFalse()
        ->and(Post::query()->count())->toBe(1);
});

it('stores image blobs, including those inside record-with-media embeds', function (): void {
    $image = ['$type' => 'app.bsky.embed.images', 'images' => [
        ['alt' => 'A cat', 'image' => ['$type' => 'blob', 'ref' => ['$link' => 'bafycat'], 'mimeType' => 'image/jpeg', 'size' => 1]],
    ]];

    ingest(jetstreamPost(['laravel'], record: ['embed' => $image], rkey: 'a'));
    ingest(jetstreamPost(['laravel'], record: ['embed' => ['$type' => 'app.bsky.embed.recordWithMedia', 'media' => $image]], rkey: 'b'));

    expect(Post::query()->pluck('images')->all())->toBe([
        [['cid' => 'bafycat', 'alt' => 'A cat']],
        [['cid' => 'bafycat', 'alt' => 'A cat']],
    ]);
});

it('never dates a post later than the network saw it', function (): void {
    $timeUs = 1_797_700_000_000_000;

    ingest(jetstreamPost(['laravel'], record: ['createdAt' => '2099-01-01T00:00:00Z'], timeUs: $timeUs));

    expect(Post::query()->sole()->posted_at->getTimestamp())->toBe(intdiv($timeUs, 1_000_000));
});

it('stores every top-level post from a followed account, without matched tags', function (): void {
    AccountFilter::factory()->for(Author::factory()->create(['did' => 'did:plc:fan']))->create();

    expect(ingest(jetstreamPost(['rust'], did: 'did:plc:fan')))->toBeTrue()
        ->and(Post::query()->sole()->hashtags)->toBeEmpty()
        ->and(ingest(jetstreamPost(['rust'], did: 'did:plc:other')))->toBeFalse();
});

it('still records followed tags on posts from followed accounts', function (): void {
    AccountFilter::factory()->for(Author::factory()->create(['did' => 'did:plc:fan']))->create();

    ingest(jetstreamPost(['php'], did: 'did:plc:fan'));

    expect(Post::query()->sole()->hashtags->pluck('tag')->all())->toBe(['php']);
});

it('rejects posts from blocked accounts even with a followed tag', function (): void {
    AccountFilter::factory()->blocked()->for(Author::factory()->create(['did' => 'did:plc:troll']))->create();

    expect(ingest(jetstreamPost(['laravel'], did: 'did:plc:troll')))->toBeFalse();
});

it('rejects posts from followed accounts that carry a blocked tag', function (): void {
    AccountFilter::factory()->for(Author::factory()->create(['did' => 'did:plc:fan']))->create();

    expect(ingest(jetstreamPost(['spam'], did: 'did:plc:fan')))->toBeFalse();
});

it('ignores paused account filters', function (): void {
    AccountFilter::factory()->inactive()->for(Author::factory()->create(['did' => 'did:plc:fan']))->create();
    AccountFilter::factory()->blocked()->inactive()->for(Author::factory()->create(['did' => 'did:plc:troll']))->create();

    expect(ingest(jetstreamPost(['rust'], did: 'did:plc:fan')))->toBeFalse()
        ->and(ingest(jetstreamPost(['laravel'], did: 'did:plc:troll')))->toBeTrue();
});

it('puts a post in every feed whose follows it matches, recording each matched follow', function (): void {
    $work = Feed::factory()->create();
    $hobby = Feed::factory()->create();
    $workPhp = Hashtag::factory()->for($work)->create(['tag' => 'php']);
    AccountFilter::factory()->for($hobby)->for(Author::factory()->create(['did' => 'did:plc:fan']))->create();
    Feed::factory()->create();

    ingest(jetstreamPost(['php'], did: 'did:plc:fan'));

    $post = Post::query()->sole();

    expect($post->feeds->pluck('id')->sort()->values()->all())->toBe([Feed::main()->id, $work->id, $hobby->id])
        ->and($post->hashtags->pluck('id')->sort()->values()->all())->toBe([$this->php->id, $workPhp->id]);
});

it('applies blocks to every feed', function (): void {
    $work = Feed::factory()->create();
    Hashtag::factory()->for($work)->create(['tag' => 'rust']);

    expect(ingest(jetstreamPost(['rust', 'spam'])))->toBeFalse();
});
