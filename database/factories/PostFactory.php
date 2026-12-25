<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Author;
use App\Models\Feed;
use App\Models\Post;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Post>
 */
final class PostFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'author_did' => Author::factory(),
            'uri' => fn (array $attributes): string => 'at://'.$attributes['author_did'].'/app.bsky.feed.post/'.Str::lower(Str::random(13)),
            'text' => fake()->sentence(),
            'facets' => null,
            'images' => null,
            'posted_at' => now(),
        ];
    }

    /**
     * Put the post in a feed, the main feed by default.
     */
    public function inFeed(?Feed $feed = null): static
    {
        return $this->hasAttached($feed ?? Feed::main(), [], 'feeds');
    }
}
