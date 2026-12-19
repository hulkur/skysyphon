<?php

declare(strict_types=1);

namespace App\Services\Jetstream;

use App\Enums\HashtagType;
use App\Models\Hashtag;

/**
 * An in-memory snapshot of the active followed and blocked hashtags, taken at the start of a run.
 */
final readonly class HashtagFilter
{
    /**
     * @param  array<string, int>  $followedIds  Normalised tag => hashtag id.
     * @param  array<string, true>  $blocked  Normalised tag set.
     */
    public function __construct(
        private array $followedIds,
        private array $blocked,
    ) {}

    public static function fromDatabase(): self
    {
        $active = Hashtag::query()->active()->get(['id', 'tag', 'type']);

        return new self(
            followedIds: $active->where('type', HashtagType::Follow)->pluck('id', 'tag')->all(),
            blocked: array_fill_keys($active->where('type', HashtagType::Block)->pluck('tag')->all(), true),
        );
    }

    public function isEmpty(): bool
    {
        return $this->followedIds === [];
    }

    /**
     * The ids of the followed hashtags a post matches, or an empty list when it doesn't match or carries a blocked tag.
     *
     * @param  list<string>  $tags  Normalised tags of the post.
     * @return list<int>
     */
    public function matchingHashtagIds(array $tags): array
    {
        $matched = [];

        foreach ($tags as $tag) {
            if (isset($this->blocked[$tag])) {
                return [];
            }

            if (isset($this->followedIds[$tag])) {
                $matched[$this->followedIds[$tag]] = $this->followedIds[$tag];
            }
        }

        return array_values($matched);
    }
}
