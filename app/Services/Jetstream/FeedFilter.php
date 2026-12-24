<?php

declare(strict_types=1);

namespace App\Services\Jetstream;

use App\Enums\FilterType;
use App\Models\AccountFilter;
use App\Models\Hashtag;

/**
 * An in-memory snapshot of the active followed and blocked hashtags and accounts, taken at the start of a run.
 *
 * A post is kept when it has a followed tag or comes from a followed account, unless it has a blocked tag
 * or comes from a blocked account: blocks always win.
 */
final readonly class FeedFilter
{
    /**
     * @param  array<string, int>  $followedTagIds  Normalised tag => hashtag id.
     * @param  array<string, true>  $blockedTags  Normalised tag set.
     * @param  array<string, true>  $followedDids  DID set.
     * @param  array<string, true>  $blockedDids  DID set.
     */
    public function __construct(
        private array $followedTagIds = [],
        private array $blockedTags = [],
        private array $followedDids = [],
        private array $blockedDids = [],
    ) {}

    public static function fromDatabase(): self
    {
        $hashtags = Hashtag::query()->active()->get(['id', 'tag', 'type']);
        $accounts = AccountFilter::query()->active()->get(['author_did', 'type']);

        return new self(
            followedTagIds: $hashtags->where('type', FilterType::Follow)->pluck('id', 'tag')->all(),
            blockedTags: array_fill_keys($hashtags->where('type', FilterType::Block)->pluck('tag')->all(), true),
            followedDids: array_fill_keys($accounts->where('type', FilterType::Follow)->pluck('author_did')->all(), true),
            blockedDids: array_fill_keys($accounts->where('type', FilterType::Block)->pluck('author_did')->all(), true),
        );
    }

    /**
     * True when nothing is followed, so no post can ever be kept.
     */
    public function isEmpty(): bool
    {
        return $this->followedTagIds === [] && $this->followedDids === [];
    }

    /**
     * Whether a post by this author with these tags should be stored.
     *
     * @param  list<string>  $tags  Normalised tags of the post.
     */
    public function accepts(string $did, array $tags): bool
    {
        if (isset($this->blockedDids[$did])) {
            return false;
        }

        foreach ($tags as $tag) {
            if (isset($this->blockedTags[$tag])) {
                return false;
            }
        }

        return isset($this->followedDids[$did]) || $this->matchingHashtagIds($tags) !== [];
    }

    /**
     * The ids of the followed hashtags among a post's tags.
     *
     * @param  list<string>  $tags  Normalised tags of the post.
     * @return list<int>
     */
    public function matchingHashtagIds(array $tags): array
    {
        $matched = [];

        foreach ($tags as $tag) {
            if (isset($this->followedTagIds[$tag])) {
                $matched[$this->followedTagIds[$tag]] = $this->followedTagIds[$tag];
            }
        }

        return array_values($matched);
    }
}
