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
 * A followed or blocked Bluesky account, identified by DID so it survives handle changes.
 *
 * @property int $id
 * @property string $author_did
 * @property FilterType $type
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Author $author
 */
#[Fillable(['author_did', 'type', 'is_active'])]
final class AccountFilter extends Model
{
    /** @use HasFactory<AccountFilterFactory> */
    use HasFactory;

    /**
     * Put an account on the followed or blocked list and make sure it is active, moving it from the other list if needed.
     */
    public static function assign(string $did, FilterType $type): self
    {
        return self::query()->updateOrCreate(
            ['author_did' => $did],
            ['type' => $type, 'is_active' => true],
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
