<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $uri
 * @property string $author_did
 * @property string $text
 * @property list<array{index: array{byteStart: int, byteEnd: int}, features: list<array<string, mixed>>}>|null $facets
 * @property list<array{cid: string, alt: string}>|null $images
 * @property Carbon $posted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['uri', 'author_did', 'text', 'facets', 'images', 'posted_at'])]
final class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Author, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Author::class, 'author_did', 'did');
    }

    /**
     * The feeds the post was collected into.
     *
     * @return BelongsToMany<Feed, $this>
     */
    public function feeds(): BelongsToMany
    {
        return $this->belongsToMany(Feed::class);
    }

    /**
     * The followed hashtags (each belonging to one feed) that matched when the post was ingested.
     *
     * @return BelongsToMany<Hashtag, $this>
     */
    public function hashtags(): BelongsToMany
    {
        return $this->belongsToMany(Hashtag::class);
    }

    /**
     * The record key: the last segment of the at:// URI.
     */
    public function rkey(): string
    {
        return Str::afterLast($this->uri, '/');
    }

    public function webUrl(): string
    {
        return 'https://bsky.app/profile/'.$this->author_did.'/post/'.$this->rkey();
    }

    /**
     * @return list<array{thumb: string, full: string, alt: string}>
     */
    public function imageUrls(): array
    {
        return array_map(fn (array $image): array => [
            'thumb' => 'https://cdn.bsky.app/img/feed_thumbnail/plain/'.$this->author_did.'/'.$image['cid'].'@jpeg',
            'full' => 'https://cdn.bsky.app/img/feed_fullsize/plain/'.$this->author_did.'/'.$image['cid'].'@jpeg',
            'alt' => $image['alt'],
        ], $this->images ?? []);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'facets' => 'array',
            'images' => 'array',
            'posted_at' => 'datetime',
        ];
    }
}
