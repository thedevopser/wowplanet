<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\ValueObjects\TaleboundRewardKind;
use App\Models\WowTaleboundReward;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WowTaleboundReward>
 */
class WowTaleboundRewardFactory extends Factory
{
    #[\Override]
    protected $model = WowTaleboundReward::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kind' => TaleboundRewardKind::Mount,
            'blizzard_id' => fake()->unique()->numberBetween(1, 99999),
            'name_fr' => fake()->words(2, true),
        ];
    }
}
