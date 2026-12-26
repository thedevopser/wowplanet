<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Application\Player\AccountRoster;
use App\Models\Player;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Player>
 */
class PlayerFactory extends Factory
{
    #[\Override]
    protected $model = Player::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bnet_user_id' => (string) fake()->unique()->numberBetween(10000, 99999999),
            'battletag' => fake()->firstName().'#'.fake()->numberBetween(1000, 9999),
            'blizzard_token' => 'user-token',
            'blizzard_token_expires_at' => now()->addDay(),
            'characters' => new AccountRoster([]),
            'characters_synced_at' => now(),
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ];
    }
}
