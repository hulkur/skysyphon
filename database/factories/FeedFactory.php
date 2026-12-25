<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Feed;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Feed>
 */
final class FeedFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => Str::ucfirst(fake()->unique()->word()).' '.fake()->unique()->numberBetween(1, 99999),
            'is_main' => false,
            'seen_post_id' => 0,
        ];
    }
}
