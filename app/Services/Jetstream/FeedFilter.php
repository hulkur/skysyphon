<?php

declare(strict_types=1);

namespace App\Services\Jetstream;

use App\Enums\FilterType;
use App\Models\AccountFilter;
use App\Models\Hashtag;

/**
 * An in-memory snapshot of the active follows (per feed) and blocks (global), taken at the start of a run.
 *
 * A post goes into every feed where it has a followed tag or comes from a followed account, unless it has
 * a blocked tag or comes from a blocked account: blocks always win and apply to every feed.
 */
final readonly class FeedFilter
{
    /**
     * @param  array<string, array<int, int>>  $followedTags  Normalised tag => [feed id => hashtag id].
     * @param  array<string, true>  $blockedTags  Normalised tag set.
     * @param  array<string, list<int>>  $followedDids  DID => feed ids.
     * @param  array<string, true>  $blockedDids  DID set.
     */
    public function __construct(
        private array $followedTags = [],
        private array $blockedTags = [],
        private array $followedDids = [],
        private array $blockedDids = [],
    ) {}

    public static function fromDatabase(): self
    {
        $followedTags = [];
        $blockedTags = [];
        $followedDids = [];
        $blockedDids = [];

        foreach (Hashtag::query()->active()->get(['id', 'feed_id', 'tag', 'type']) as $hashtag) {
            if ($hashtag->type === FilterType::Block) {
                $blockedTags[$hashtag->tag] = true;
            } elseif ($hashtag->feed_id !== null) {
                $followedTags[$hashtag->tag][$hashtag->feed_id] = $hashtag->id;
            }
        }

        foreach (AccountFilter::query()->active()->get(['feed_id', 'author_did', 'type']) as $accountFilter) {
            if ($accountFilter->type === FilterType::Block) {
                $blockedDids[$accountFilter->author_did] = true;
            } elseif ($accountFilter->feed_id !== null) {
                $followedDids[$accountFilter->author_did][] = $accountFilter->feed_id;
            }
        }

        return new self($followedTags, $blockedTags, $followedDids, $blockedDids);
    }

    /**
     * True when nothing is followed in any feed, so no post can ever be kept.
     */
    public function isEmpty(): bool
    {
        return $this->followedTags === [] && $this->followedDids === [];
    }

    /**
     * The feeds a post by this author with these tags belongs in, and the followed hashtags that put it there.
     * Both lists are empty when the post is blocked or matches no feed.
     *
     * @param  list<string>  $tags  Normalised tags of the post.
     * @return array{feedIds: list<int>, hashtagIds: list<int>}
     */
    public function matchFeeds(string $did, array $tags): array
    {
        $none = ['feedIds' => [], 'hashtagIds' => []];

        if (isset($this->blockedDids[$did])) {
            return $none;
        }

        foreach ($tags as $tag) {
            if (isset($this->blockedTags[$tag])) {
                return $none;
            }
        }

        $feedIds = array_fill_keys($this->followedDids[$did] ?? [], true);
        $hashtagIds = [];

        foreach ($tags as $tag) {
            foreach ($this->followedTags[$tag] ?? [] as $feedId => $hashtagId) {
                $feedIds[$feedId] = true;
                $hashtagIds[$hashtagId] = $hashtagId;
            }
        }

        return ['feedIds' => array_keys($feedIds), 'hashtagIds' => array_values($hashtagIds)];
    }
}
