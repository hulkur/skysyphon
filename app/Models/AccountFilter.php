<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FilterType;
use Database\Factories\AccountFilterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A followed (in one feed, `feed_id` set) or blocked (everywhere, `feed_id` null) Bluesky account, identified by DID so it survives handle changes.
 *
 * @property int $id
 * @property int|null $feed_id
 * @property string $author_did
 * @property FilterType $type
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Author|null $author
 * @property-read Feed|null $feed
 */
#[Fillable(['feed_id', 'author_did', 'type', 'is_active'])]
final class AccountFilter extends Model
{
    /** @use HasFactory<AccountFilterFactory> */
    use HasFactory;

    /**
     * Follow an account in a feed, reactivating it if it was paused.
     */
    public static function follow(string $did, Feed $feed): self
    {
        return self::query()->updateOrCreate(
            ['author_did' => $did, 'feed_id' => $feed->id],
            ['type' => FilterType::Follow, 'is_active' => true],
        );
    }

    /**
     * Block an account in every feed, reactivating it if it was paused. Follows of the account stay but no longer collect posts.
     */
    public static function block(string $did): self
    {
        return self::query()->updateOrCreate(
            ['author_did' => $did, 'feed_id' => null],
            ['type' => FilterType::Block, 'is_active' => true],
        );
    }

    /**
     * @return BelongsTo<Author, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Author::class, 'author_did', 'did');
    }

    /**
     * The account's name, or its DID when the author hasn't been stored yet.
     */
    public function displayName(): string
    {
        return $this->author?->displayName() ?? $this->author_did;
    }

    /**
     * @return BelongsTo<Feed, $this>
     */
    public function feed(): BelongsTo
    {
        return $this->belongsTo(Feed::class);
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
}
