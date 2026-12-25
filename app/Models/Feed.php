<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\FeedFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rules\Unique;

/**
 * A topic feed: the posts its followed hashtags and accounts collected. The main feed always exists and cannot be deleted.
 *
 * Every post with an id up to `seen_post_id` counts as seen in this feed. Post ids follow ingest order, so a post
 * that arrives late with an older timestamp still counts as unseen.
 *
 * @property int $id
 * @property string $name
 * @property bool $is_main
 * @property int $seen_post_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'is_main', 'seen_post_id'])]
final class Feed extends Model
{
    /** @use HasFactory<FeedFactory> */
    use HasFactory;

    public static function main(): self
    {
        return self::query()->firstOrCreate(['is_main' => true], ['name' => 'Main']);
    }

    /**
     * @return list<string|Unique>
     */
    public static function nameRules(?self $ignore = null): array
    {
        return ['required', 'string', 'max:50', new Unique('feeds', 'name')->ignore($ignore)];
    }

    /**
     * @return BelongsToMany<Post, $this>
     */
    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class);
    }

    /**
     * Hashtags followed in this feed.
     *
     * @return HasMany<Hashtag, $this>
     */
    public function hashtags(): HasMany
    {
        return $this->hasMany(Hashtag::class);
    }

    /**
     * Accounts followed in this feed.
     *
     * @return HasMany<AccountFilter, $this>
     */
    public function accountFilters(): HasMany
    {
        return $this->hasMany(AccountFilter::class);
    }

    public function unseenCount(): int
    {
        return $this->posts()->where('posts.id', '>', $this->seen_post_id)->count();
    }

    /**
     * Move the seen position forward to the given post. It never moves back.
     */
    public function markSeenUpTo(int $postId): void
    {
        if ($postId > $this->seen_post_id) {
            $this->update(['seen_post_id' => $postId]);
        }
    }

    public function markAllSeen(): void
    {
        $latestId = $this->posts()->max('posts.id');

        if (is_int($latestId)) {
            $this->markSeenUpTo($latestId);
        }
    }

    /**
     * Main first, then by name.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderByDesc('is_main')->orderBy('name');
    }

    /**
     * Adds `unseen_count`: posts in the feed past its seen position.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withUnseenCount(Builder $query): void
    {
        $query->withCount(['posts as unseen_count' => fn (Builder $posts) => $posts->whereColumn('posts.id', '>', 'feeds.seen_post_id')]);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_main' => 'boolean',
            'seen_post_id' => 'integer',
        ];
    }
}
