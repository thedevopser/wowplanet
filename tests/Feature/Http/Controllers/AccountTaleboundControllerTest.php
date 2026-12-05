<?php

declare(strict_types=1);

use App\Application\Services\TaleboundAccountService;

test('the Talebound view of the account is served to the signed-in player', function (): void {
    $mock = $this->mock(TaleboundAccountService::class);
    $mock->shouldReceive('get')->once()->andReturn(['status' => 'ready', 'data' => ['talebound' => ['kinds' => [], 'achievements' => ['available' => true, 'completed' => 0, 'total' => 0, 'items' => []]], 'character' => null, 'updatedAt' => '2026-12-05T10:00:00+00:00']]);

    $this->withSession(['blizzard_user_token' => 'fake-token'])
        ->getJson('/api/account/talebound')
        ->assertOk()
        ->assertJsonPath('status', 'ready')
        ->assertJsonPath('data.updatedAt', '2026-12-05T10:00:00+00:00');
});

test('the Talebound view is refused to a visitor who is not signed in', function (): void {
    $mock = $this->mock(TaleboundAccountService::class);
    $mock->shouldReceive('get')->once()->andReturn(['status' => 'unauthenticated']);

    $this->getJson('/api/account/talebound')->assertUnauthorized();
});

test('refreshing the Talebound view drops it for the signed-in player', function (): void {
    $mock = $this->mock(TaleboundAccountService::class);
    $mock->shouldReceive('refresh')->once();

    $this->withSession(['blizzard_user_token' => 'fake-token', 'bnet_user_id' => '42'])
        ->postJson('/api/account/talebound/refresh')
        ->assertOk()
        ->assertExactJson(['success' => true]);
});

test('refreshing is refused to a visitor who is not signed in', function (): void {
    $mock = $this->mock(TaleboundAccountService::class);
    $mock->shouldNotReceive('refresh');

    $this->postJson('/api/account/talebound/refresh')->assertUnauthorized();
});
