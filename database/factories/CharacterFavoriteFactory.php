<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\CharacterFavorite;
use App\Models\Player;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CharacterFavorite>
 */
class CharacterFavoriteFactory extends Factory
{
    #[\Override]
    protected $model = CharacterFavorite::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bnet_user_id' => (string) fake()->numberBetween(10000, 99999),
            'realm_slug' => fake()->randomElement(['hyjal', 'dalaran', 'archimonde']),
            'character_name' => strtolower(fake()->firstName()),
            'sort_order' => 0,
        ];
    }

    /**
     * The row belongs to a player by foreign key: one is created for an id given by the test.
     */
    #[\Override]
    public function configure(): static
    {
        return $this->afterMaking(static fn (CharacterFavorite $row): Player => Player::query()->find($row->bnet_user_id)
            ?? Player::factory()->create(['bnet_user_id' => $row->bnet_user_id]));
    }
}
