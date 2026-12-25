<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Feed;
use App\Models\Post;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Deletes a feed with its follows, and the posts that were only in that feed. Posts also in other feeds stay there.
 */
final class DeleteFeed
{
    public function handle(Feed $feed): void
    {
        throw_if($feed->is_main, LogicException::class, 'The main feed cannot be deleted.');

        DB::transaction(function () use ($feed): void {
            Post::query()
                ->whereHas('feeds', fn (Builder $feeds) => $feeds->whereKey($feed->id))
                ->whereDoesntHave('feeds', fn (Builder $feeds) => $feeds->whereKeyNot($feed->id))
                ->delete();

            $feed->delete();
        });
    }
}
