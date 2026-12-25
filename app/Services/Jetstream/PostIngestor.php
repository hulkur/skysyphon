<?php

declare(strict_types=1);

namespace App\Services\Jetstream;

use App\Models\Author;
use App\Models\Hashtag;
use App\Models\Post;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Turns a Jetstream event into a stored post when it is a new top-level post accepted by the feed filter.
 */
final readonly class PostIngestor
{
    private const string PostCollection = 'app.bsky.feed.post';

    private const string TagFeature = 'app.bsky.richtext.facet#tag';

    public function __construct(private FeedFilter $filter) {}

    /**
     * All hashtags of a post record, from `#tag` facets and the record's `tags` field, normalised and unique.
     *
     * @param  array<string, mixed>  $record
     * @return list<string>
     */
    public static function tagsOf(array $record): array
    {
        $tags = [];

        foreach (self::listOf($record['facets'] ?? null) as $facet) {
            foreach (self::listOf($facet['features'] ?? null) as $feature) {
                if (($feature['$type'] ?? null) === self::TagFeature && is_string($feature['tag'] ?? null)) {
                    $tags[] = Hashtag::normalize($feature['tag']);
                }
            }
        }

        foreach (is_array($record['tags'] ?? null) ? $record['tags'] : [] as $tag) {
            if (is_string($tag)) {
                $tags[] = Hashtag::normalize($tag);
            }
        }

        return array_values(array_unique(array_filter($tags, fn (string $tag): bool => $tag !== '')));
    }

    /**
     * Image blobs from an images embed, directly or inside a record-with-media embed.
     *
     * @param  array<string, mixed>  $record
     * @return list<array{cid: string, alt: string}>
     */
    public static function imagesOf(array $record): array
    {
        $embed = is_array($record['embed'] ?? null) ? $record['embed'] : [];

        if (($embed['$type'] ?? null) === 'app.bsky.embed.recordWithMedia') {
            $embed = is_array($embed['media'] ?? null) ? $embed['media'] : [];
        }

        if (($embed['$type'] ?? null) !== 'app.bsky.embed.images') {
            return [];
        }

        $images = [];

        foreach (self::listOf($embed['images'] ?? null) as $image) {
            $cid = $image['image']['ref']['$link'] ?? null;

            if (is_string($cid)) {
                $images[] = ['cid' => $cid, 'alt' => is_string($image['alt'] ?? null) ? $image['alt'] : ''];
            }
        }

        return $images;
    }

    /**
     * Store the post carried by the event if it qualifies. Returns true when a new post was stored.
     *
     * @param  array<string, mixed>  $event
     */
    public function ingest(array $event): bool
    {
        $record = $this->createdPostRecord($event);

        if ($record === null) {
            return false;
        }

        /** @var string $did */
        $did = $event['did'];
        $tags = self::tagsOf($record);

        $match = $this->filter->matchFeeds($did, $tags);

        if ($match['feedIds'] === []) {
            return false;
        }

        /** @var array{rkey: string} $commit */
        $commit = $event['commit'];

        return $this->store(
            did: $did,
            uri: 'at://'.$did.'/'.self::PostCollection.'/'.$commit['rkey'],
            record: $record,
            eventTime: $this->eventTime($event),
            feedIds: $match['feedIds'],
            hashtagIds: $match['hashtagIds'],
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function listOf(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, is_array(...)));
    }

    /**
     * The author's claimed creation time, never later than when the network saw the post.
     *
     * @param  array<string, mixed>  $record
     */
    private function postedAt(array $record, CarbonImmutable $eventTime): CarbonImmutable
    {
        try {
            $createdAt = is_string($record['createdAt'] ?? null) ? Date::parse($record['createdAt']) : $eventTime;
        } catch (Throwable) {
            $createdAt = $eventTime;
        }

        return $createdAt->greaterThan($eventTime) ? $eventTime : $createdAt;
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function eventTime(array $event): CarbonImmutable
    {
        $timeUs = $event['time_us'] ?? null;

        return is_int($timeUs) ? Date::createFromTimestampMs(intdiv($timeUs, 1000)) : Date::now();
    }

    /**
     * The post record of a create commit for a top-level post, or null for anything else (deletes, updates, replies, identity events).
     *
     * @param  array<string, mixed>  $event
     * @return array<string, mixed>|null
     */
    private function createdPostRecord(array $event): ?array
    {
        $commit = $event['commit'] ?? null;

        if (($event['kind'] ?? null) !== 'commit' || ! is_string($event['did'] ?? null) || ! is_array($commit)) {
            return null;
        }

        if (($commit['operation'] ?? null) !== 'create' || ($commit['collection'] ?? null) !== self::PostCollection || ! is_string($commit['rkey'] ?? null)) {
            return null;
        }

        $record = $commit['record'] ?? null;

        if (! is_array($record) || isset($record['reply'])) {
            return null;
        }

        /** @var array<string, mixed> $record */
        return $record;
    }

    /**
     * @param  array<string, mixed>  $record
     * @param  list<int>  $feedIds
     * @param  list<int>  $hashtagIds
     *
     * @throws Throwable
     */
    private function store(string $did, string $uri, array $record, CarbonImmutable $eventTime, array $feedIds, array $hashtagIds): bool
    {
        return DB::transaction(function () use ($did, $uri, $record, $eventTime, $feedIds, $hashtagIds): bool {
            if (Post::query()->where('uri', $uri)->exists()) {
                return false;
            }

            Author::query()->firstOrCreate(['did' => $did]);

            $post = Post::query()->create([
                'uri' => $uri,
                'author_did' => $did,
                'text' => is_string($record['text'] ?? null) ? $record['text'] : '',
                'facets' => self::listOf($record['facets'] ?? null) ?: null,
                'images' => self::imagesOf($record) ?: null,
                'posted_at' => $this->postedAt($record, $eventTime),
            ]);

            $post->feeds()->attach($feedIds);
            $post->hashtags()->attach($hashtagIds);

            return true;
        });
    }
}
