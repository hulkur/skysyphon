<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\FilterType;
use App\Models\AccountFilter;
use App\Models\Author;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AccountFilter>
 */
final class AccountFilterFactory extends Factory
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
            'type' => FilterType::Follow,
            'is_active' => true,
        ];
    }

    public function blocked(): self
    {
        return $this->state(fn (array $attributes): array => [
            'type' => FilterType::Block,
        ]);
    }

    public function inactive(): self
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }
}
