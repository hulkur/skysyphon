<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', fn () => $this->toBe(1));

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Build a Jetstream commit event for a post.
 *
 * @param  list<string>  $facetTags  Tags added as `#tag` facets.
 * @param  array<string, mixed>  $record  Extra record fields (tags, reply, embed, ...).
 * @return array<string, mixed>
 */
function jetstreamPost(
    array $facetTags = [],
    array $record = [],
    string $did = 'did:plc:author',
    ?string $rkey = null,
    ?int $timeUs = null,
    string $operation = 'create',
): array {
    return [
        'did' => $did,
        'time_us' => $timeUs ?? 1_797_700_000_000_000,
        'kind' => 'commit',
        'commit' => [
            'rev' => 'rev',
            'operation' => $operation,
            'collection' => 'app.bsky.feed.post',
            'rkey' => $rkey ?? Str::lower(Str::random(13)),
            'record' => [
                '$type' => 'app.bsky.feed.post',
                'createdAt' => '2026-12-19T10:00:00.000Z',
                'text' => 'Hello '.implode(' ', array_map(fn (string $tag): string => '#'.$tag, $facetTags)),
                'facets' => array_map(static fn (string $tag): array => [
                    'index' => ['byteStart' => 0, 'byteEnd' => 1],
                    'features' => [['$type' => 'app.bsky.richtext.facet#tag', 'tag' => $tag]],
                ], $facetTags),
                ...$record,
            ],
        ],
    ];
}
