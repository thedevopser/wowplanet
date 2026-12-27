<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Application\Player\RememberedCredential;
use App\Models\Player;
use App\Models\RememberedLogin;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RememberedLogin>
 */
class RememberedLoginFactory extends Factory
{
    #[\Override]
    protected $model = RememberedLogin::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $rememberedCredential = RememberedCredential::generate();

        return [
            'selector' => $rememberedCredential->selector,
            'validator_hash' => $rememberedCredential->validatorHash(),
            'bnet_user_id' => Player::factory(),
            'expires_at' => now()->addDays(30),
            'last_used_at' => null,
            'created_at' => now(),
        ];
    }
}
