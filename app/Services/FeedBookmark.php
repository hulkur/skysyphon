<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Post;
use App\Models\Setting;

/**
 * The read position in the feed: every post with an id up to the bookmark has been seen.
 *
 * Post ids follow ingest order, so a post that arrives late with an older timestamp still counts as unseen.
 */
final class FeedBookmark
{
    public static function postId(): int
    {
        $postId = Setting::get(Setting::BookmarkPostId, 0);

        return is_int($postId) ? $postId : 0;
    }

    public static function unseenCount(): int
    {
        return Post::query()->where('id', '>', self::postId())->count();
    }

    /**
     * Move the bookmark forward to the given post. It never moves back.
     */
    public static function markSeenUpTo(int $postId): void
    {
        if ($postId > self::postId()) {
            Setting::put(Setting::BookmarkPostId, $postId);
        }
    }

    public static function markAllSeen(): void
    {
        $latestId = Post::query()->max('id');

        if (is_int($latestId)) {
            self::markSeenUpTo($latestId);
        }
    }
}
