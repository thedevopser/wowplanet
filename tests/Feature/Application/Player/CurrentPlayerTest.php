<?php

declare(strict_types=1);

use App\Application\Player\AccountRoster;
use App\Application\Player\BlizzardAccess;
use App\Application\Player\CurrentPlayer;
use App\Application\Player\PlayerNotIdentifiedException;
use App\Application\Player\RememberedCredential;
use App\Application\Player\RememberedLoginRegistry;
use App\Application\Player\RosterCharacter;
use App\Models\Player;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Session;

function currentPlayer(): CurrentPlayer
{
    return resolve(CurrentPlayer::class);
}

test('a session without identity is anonymous', function (): void {
    $currentPlayer = currentPlayer();

    expect($currentPlayer->id())->toBeNull()
        ->and($currentPlayer->isIdentified())->toBeFalse()
        ->and($currentPlayer->player())->toBeNull()
        ->and($currentPlayer->battleTag())->toBeNull()
        ->and($currentPlayer->isAdmin())->toBeFalse()
        ->and($currentPlayer->userToken())->toBeNull()
        ->and($currentPlayer->roster()->isEmpty())->toBeTrue();
});

test('an anonymous session has no id to require', function (): void {
    expect(fn (): string => currentPlayer()->requireId())->toThrow(PlayerNotIdentifiedException::class);
});

test('a session whose account id is not text is anonymous', function (): void {
    Player::factory()->create(['bnet_user_id' => '42']);
    Session::put('bnet_user_id', 42);

    expect(currentPlayer()->isIdentified())->toBeFalse();
});

test('a session naming a known player identifies it', function (): void {
    $player = Player::factory()->create(['bnet_user_id' => '42', 'battletag' => 'Thrall#1234']);
    currentPlayer()->open('42', isAdmin: false);

    $currentPlayer = currentPlayer();
    expect($currentPlayer->id())->toBe('42')
        ->and($currentPlayer->requireId())->toBe('42')
        ->and($currentPlayer->isIdentified())->toBeTrue()
        ->and($currentPlayer->player()?->is($player))->toBeTrue()
        ->and($currentPlayer->battleTag())->toBe('Thrall#1234')
        ->and($currentPlayer->isAdmin())->toBeFalse();
});

test('a session whose player no longer exists is anonymous and loses its identity', function (): void {
    Session::put(['bnet_user_id' => '42', 'is_admin' => true]);

    expect(currentPlayer()->id())->toBeNull()
        ->and(currentPlayer()->isAdmin())->toBeFalse()
        ->and(Session::has('bnet_user_id'))->toBeFalse()
        ->and(Session::has('is_admin'))->toBeFalse();
});

test('a player opened as admin is admin, an identified player is not by default', function (): void {
    Player::factory()->create(['bnet_user_id' => '1']);

    currentPlayer()->open('1', isAdmin: true);

    expect(currentPlayer()->isAdmin())->toBeTrue();
});

test('the admin flag alone does not make a session admin', function (): void {
    Session::put('is_admin', true);

    expect(currentPlayer()->isAdmin())->toBeFalse();
});

test('the user token is given while it is valid', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-26 20:00:00'));
    Player::factory()->create(['bnet_user_id' => '42', 'blizzard_token' => 'secret', 'blizzard_token_expires_at' => CarbonImmutable::parse('2026-12-26 20:00:01')]);
    currentPlayer()->open('42', isAdmin: false);

    expect(currentPlayer()->userToken())->toBe('secret');
});

test('an expired or missing user token is not given', function (?string $token, ?string $expiresAt): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-26 20:00:00'));
    Player::factory()->create(['bnet_user_id' => '42', 'blizzard_token' => $token, 'blizzard_token_expires_at' => $expiresAt]);
    currentPlayer()->open('42', isAdmin: false);

    expect(currentPlayer()->userToken())->toBeNull();
})->with([
    'due now' => ['secret', '2026-12-26 20:00:00'],
    'past' => ['secret', '2026-12-25 10:00:00'],
    'no due date' => ['secret', null],
    'no token' => [null, '2026-12-27 20:00:00'],
]);

test('the roster is the stored list of the player', function (): void {
    Player::factory()->create(['bnet_user_id' => '42', 'characters' => new AccountRoster([new RosterCharacter(1, 'Thrall', 'Hyjal', 'hyjal', 80, 7, 2, 'HORDE')])]);
    currentPlayer()->open('42', isAdmin: false);

    expect(currentPlayer()->roster()->owns('hyjal', 'thrall'))->toBeTrue();
});

test('opening an identity replaces the previous one and its admin flag', function (): void {
    Player::factory()->create(['bnet_user_id' => '1']);
    Player::factory()->create(['bnet_user_id' => '2']);
    currentPlayer()->open('1', isAdmin: true);

    currentPlayer()->open('2', isAdmin: false);

    expect(currentPlayer()->id())->toBe('2')
        ->and(currentPlayer()->isAdmin())->toBeFalse();
});

test('forgetting the identity leaves an anonymous session and no former key', function (): void {
    Player::factory()->create(['bnet_user_id' => '42']);
    Session::put(['blizzard_user_token' => 'old', 'bnet_battletag' => 'Old#1', 'owned_characters' => []]);
    currentPlayer()->open('42', isAdmin: true);

    currentPlayer()->forget();

    expect(currentPlayer()->isIdentified())->toBeFalse()
        ->and(Session::all())->not->toHaveKeys(['bnet_user_id', 'is_admin', 'blizzard_user_token', 'bnet_battletag', 'owned_characters']);
});

test('opening an identity drops the keys of the former session', function (): void {
    Player::factory()->create(['bnet_user_id' => '42']);
    Session::put(['blizzard_user_token' => 'old', 'bnet_battletag' => 'Old#1', 'owned_characters' => []]);

    currentPlayer()->open('42', isAdmin: false);

    expect(Session::all())->not->toHaveKeys(['blizzard_user_token', 'bnet_battletag', 'owned_characters']);
});

test('the current player is resolved once per request scope', function (): void {
    $first = currentPlayer();
    expect(currentPlayer())->toBe($first);

    app()->forgetScopedInstances();

    expect(currentPlayer())->not->toBe($first);
});

test('the blizzard access follows the token of the player', function (array $player, BlizzardAccess $blizzardAccess): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-27 10:00:00'));
    Session::put(playerSession('42', $player));

    expect(currentPlayer()->blizzardAccess())->toBe($blizzardAccess);
})->with([
    'still valid' => [['blizzard_token_expires_at' => '2026-12-27 10:00:01'], BlizzardAccess::Valid],
    'due now' => [['blizzard_token_expires_at' => '2026-12-27 10:00:00'], BlizzardAccess::Expired],
    'without a due date' => [['blizzard_token_expires_at' => null], BlizzardAccess::Expired],
    'without a token' => [['blizzard_token' => null], BlizzardAccess::Expired],
]);

test('an anonymous session has neither blizzard access nor account data', function (): void {
    expect(currentPlayer()->blizzardAccess())->toBeNull()
        ->and(currentPlayer()->accountDataSyncedAt())->toBeNull();
});

test('the account data is dated by the last reading of the characters', function (): void {
    Session::put(playerSession('42', ['characters_synced_at' => '2026-12-16 20:00:00']));

    expect(currentPlayer()->accountDataSyncedAt()?->toDateTimeString())->toBe('2026-12-16 20:00:00');
});

test('the visit day is remembered for the session until the identity changes', function (): void {
    Session::put(playerSession());
    expect(currentPlayer()->lastVisitDay())->toBeNull();

    currentPlayer()->rememberVisitDay('2026-12-27');
    expect(currentPlayer()->lastVisitDay())->toBe('2026-12-27');

    currentPlayer()->open('42', isAdmin: false);
    expect(currentPlayer()->lastVisitDay())->toBeNull();
});

test('closing the session empties it and changes its identifier', function (): void {
    Session::put([...adminSession('42'), 'url.intended' => '/mon-compte']);
    $before = Session::getId();
    $currentPlayer = currentPlayer();
    $currentPlayer->id();

    $currentPlayer->close();

    expect($currentPlayer->isIdentified())->toBeFalse()
        ->and(Session::getId())->not->toBe($before)
        ->and(Session::has('is_admin'))->toBeFalse()
        ->and(Session::has('url.intended'))->toBeFalse();
});

test('a browser is a remembered device only for the player it would bring back', function (): void {
    $registry = resolve(RememberedLoginRegistry::class);
    Session::put(playerSession('42'));
    knownPlayer('43');
    $currentPlayer = currentPlayer();

    expect($currentPlayer->hasRememberedDevice())->toBeFalse();

    $currentPlayer->comeFrom($registry->remember('42', null));
    expect($currentPlayer->hasRememberedDevice())->toBeTrue();

    $currentPlayer->comeFrom($registry->remember('43', null));
    expect($currentPlayer->hasRememberedDevice())->toBeFalse();

    $currentPlayer->comeFrom(null);
    expect($currentPlayer->hasRememberedDevice())->toBeFalse();
});

test('an anonymous browser is no remembered device, even with an unknown credential', function (): void {
    $currentPlayer = currentPlayer();

    $currentPlayer->comeFrom(RememberedCredential::generate());

    expect($currentPlayer->hasRememberedDevice())->toBeFalse();
});
