<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\WowTitle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WowTitle>
 */
class WowTitleFactory extends Factory
{
    #[\Override]
    protected $model = WowTitle::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id' => fake()->unique()->numberBetween(1, 99999),
            'name_fr' => fake()->words(2, true),
            'achievement_ids' => [],
        ];
    }
}
