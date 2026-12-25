<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\FilterType;
use App\Models\Feed;
use App\Models\Hashtag;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Hashtag>
 */
final class HashtagFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'feed_id' => fn (): int => Feed::main()->id,
            'tag' => fake()->unique()->word().fake()->unique()->numberBetween(1, 99999),
            'type' => FilterType::Follow,
            'is_active' => true,
        ];
    }

    public function blocked(): static
    {
        return $this->state(fn (array $attributes): array => [
            'feed_id' => null,
            'type' => FilterType::Block,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }
}
