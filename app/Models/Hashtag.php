<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\HashtagType;
use Database\Factories\HashtagFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $tag
 * @property HashtagType $type
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['tag', 'type', 'is_active'])]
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
     * Put a tag on the followed or blocked list and make sure it is active, moving it from the other list if needed.
     */
    public static function assign(string $tag, HashtagType $type): self
    {
        return self::query()->updateOrCreate(
            ['tag' => self::normalize($tag)],
            ['type' => $type, 'is_active' => true],
        );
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
    protected function ofType(Builder $query, HashtagType $type): void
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
            'type' => HashtagType::class,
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
