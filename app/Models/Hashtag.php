<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FilterType;
use Database\Factories\HashtagFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A hashtag filter: followed in one feed (`feed_id` set) or blocked everywhere (`feed_id` null).
 *
 * @property int $id
 * @property int|null $feed_id
 * @property string $tag
 * @property FilterType $type
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Feed|null $feed
 */
#[Fillable(['feed_id', 'tag', 'type', 'is_active'])]
final class Hashtag extends Model
{
    /** @use HasFactory<HashtagFactory> */
    use HasFactory;

    /**
     * Normalise a hashtag the way Bluesky compares them: no leading "#", trimmed and lowercase.
     */
    public static function normalize(string $tag): string
    {
        return Str::lower(mb_ltrim(mb_trim($tag), '#＃'));
    }

    /**
     * Validation rules for a normalised tag: Bluesky allows up to 64 characters, without spaces or "#".
     *
     * @return list<string>
     */
    public static function tagRules(): array
    {
        return ['required', 'string', 'max:64', 'regex:/^[^\s#＃]+$/u'];
    }

    /**
     * Follow a tag in a feed, reactivating it if it was paused.
     */
    public static function follow(string $tag, Feed $feed): self
    {
        return self::query()->updateOrCreate(
            ['tag' => self::normalize($tag), 'feed_id' => $feed->id],
            ['type' => FilterType::Follow, 'is_active' => true],
        );
    }

    /**
     * Block a tag in every feed, reactivating it if it was paused. Follows of the tag stay but no longer collect posts.
     */
    public static function block(string $tag): self
    {
        return self::query()->updateOrCreate(
            ['tag' => self::normalize($tag), 'feed_id' => null],
            ['type' => FilterType::Block, 'is_active' => true],
        );
    }

    /**
     * @return BelongsTo<Feed, $this>
     */
    public function feed(): BelongsTo
    {
        return $this->belongsTo(Feed::class);
    }

    /**
     * @return BelongsToMany<Post, $this>
     */
    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ofType(Builder $query, FilterType $type): void
    {
        $query->where('type', $type);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => FilterType::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return Attribute<string, string>
     */
    protected function tag(): Attribute
    {
        return Attribute::make(
            set: fn (string $value): string => self::normalize($value),
        );
    }
}
