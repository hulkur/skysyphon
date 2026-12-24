<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\AuthorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property string $did
 * @property string|null $handle
 * @property string|null $display_name
 * @property string|null $avatar_url
 * @property Carbon|null $resolved_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read AccountFilter|null $accountFilter
 */
#[Fillable(['did', 'handle', 'display_name', 'avatar_url', 'resolved_at'])]
#[WithoutIncrementing]
final class Author extends Model
{
    /** @use HasFactory<AuthorFactory> */
    use HasFactory;

    protected $primaryKey = 'did';

    protected $keyType = 'string';

    /**
     * @return HasMany<Post, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class, 'author_did', 'did');
    }

    /**
     * @return HasOne<AccountFilter, $this>
     */
    public function accountFilter(): HasOne
    {
        return $this->hasOne(AccountFilter::class, 'author_did', 'did');
    }

    /**
     * The name to show for the author: display name, then handle, then the DID.
     */
    public function displayName(): string
    {
        return $this->display_name ?: ($this->handle ?? $this->did);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'resolved_at' => 'datetime',
        ];
    }
}
