<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Author;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Author>
 */
final class AuthorFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'did' => 'did:plc:'.Str::lower(Str::random(24)),
            'handle' => fake()->unique()->userName().'.bsky.social',
            'display_name' => fake()->name(),
            'avatar_url' => null,
            'resolved_at' => now(),
        ];
    }

    public function unresolved(): static
    {
        return $this->state(fn (array $attributes): array => [
            'handle' => null,
            'display_name' => null,
            'resolved_at' => null,
        ]);
    }
}
