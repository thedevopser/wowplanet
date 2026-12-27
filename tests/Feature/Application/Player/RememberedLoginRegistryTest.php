<?php

declare(strict_types=1);

use App\Application\Player\RememberedCredential;
use App\Application\Player\RememberedLoginRegistry;
use App\Models\RememberedLogin;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-27 10:00:00'));
    knownPlayer('42');
});

function rememberedLogins(): RememberedLoginRegistry
{
    return resolve(RememberedLoginRegistry::class);
}

function withWrongValidator(RememberedCredential $credential): RememberedCredential
{
    return RememberedCredential::tryFromCookie($credential->selector.':'.str_repeat('0', 64)) ?? throw new LogicException('The forged cookie must be well formed.');
}

test('a device is remembered for thirty days, by the hash of its validator only', function (): void {
    $credential = rememberedLogins()->remember('42', null);

    $row = RememberedLogin::query()->sole();
    [, $validator] = explode(':', $credential->toCookie());
    expect($row->bnet_user_id)->toBe('42')
        ->and($row->selector)->toBe($credential->selector)
        ->and($row->validator_hash)->toBe($credential->validatorHash())
        ->and($row->created_at->toDateTimeString())->toBe('2026-12-27 10:00:00')
        ->and($row->expires_at->toDateTimeString())->toBe('2027-01-26 10:00:00')
        ->and($row->last_used_at)->toBeNull()
        ->and(json_encode(DB::table('remembered_logins')->get()))->not->toContain($validator);
});

test('a device remembered again keeps a single login, the new one', function (): void {
    $former = rememberedLogins()->remember('42', null);
    $this->travel(10)->days();

    $current = rememberedLogins()->remember('42', $former);

    expect(RememberedLogin::query()->sole()->selector)->toBe($current->selector)
        ->and(RememberedLogin::query()->sole()->expires_at->toDateTimeString())->toBe('2027-02-05 10:00:00')
        ->and(rememberedLogins()->restore($former))->toBeNull();
});

test('remembering a device removes the expired logins of its player and nothing else', function (): void {
    knownPlayer('43');
    RememberedLogin::factory()->create(['bnet_user_id' => '42', 'expires_at' => '2026-12-27 10:00:00']);
    $valid = RememberedLogin::factory()->create(['bnet_user_id' => '42', 'expires_at' => '2026-12-27 10:00:01']);
    $foreign = RememberedLogin::factory()->create(['bnet_user_id' => '43', 'expires_at' => '2026-01-01 00:00:00']);

    $credential = rememberedLogins()->remember('42', null);

    expect(RememberedLogin::query()->pluck('selector')->sort()->values()->all())
        ->toBe(collect([$valid->selector, $foreign->selector, $credential->selector])->sort()->values()->all());
});

test('a remembered device gives its player back and dates its use', function (): void {
    $credential = rememberedLogins()->remember('42', null);
    $this->travelTo(CarbonImmutable::parse('2027-01-26 09:59:59'));

    expect(rememberedLogins()->ownerOf($credential))->toBe('42')
        ->and(rememberedLogins()->restore($credential))->toBe('42')
        ->and(RememberedLogin::query()->sole()->last_used_at?->toDateTimeString())->toBe('2027-01-26 09:59:59')
        ->and(RememberedLogin::query()->sole()->expires_at->toDateTimeString())->toBe('2027-01-26 10:00:00');
});

test('looking for the owner of a device does not count as a use', function (): void {
    $credential = rememberedLogins()->remember('42', null);

    rememberedLogins()->ownerOf($credential);

    expect(RememberedLogin::query()->sole()->last_used_at)->toBeNull();
});

test('a device is forgotten at the thirtieth day', function (): void {
    $credential = rememberedLogins()->remember('42', null);
    $this->travelTo(CarbonImmutable::parse('2027-01-26 10:00:00'));

    expect(rememberedLogins()->restore($credential))->toBeNull()
        ->and(rememberedLogins()->ownerOf($credential))->toBeNull()
        ->and(RememberedLogin::query()->sole()->last_used_at)->toBeNull();
});

test('an unknown device gives nobody back and removes nothing', function (): void {
    rememberedLogins()->remember('42', null);

    expect(rememberedLogins()->restore(RememberedCredential::generate()))->toBeNull()
        ->and(rememberedLogins()->ownerOf(RememberedCredential::generate()))->toBeNull()
        ->and(RememberedLogin::query()->count())->toBe(1);
});

test('a known selector with a wrong validator gives nobody back and removes the login', function (): void {
    $credential = rememberedLogins()->remember('42', null);
    $other = rememberedLogins()->remember('42', null);

    expect(rememberedLogins()->ownerOf(withWrongValidator($credential)))->toBeNull()
        ->and(rememberedLogins()->restore(withWrongValidator($credential)))->toBeNull()
        ->and(RememberedLogin::query()->sole()->selector)->toBe($other->selector)
        ->and(rememberedLogins()->restore($credential))->toBeNull();
});

test('forgetting a device leaves the other devices of the player', function (): void {
    $credential = rememberedLogins()->remember('42', null);
    $other = rememberedLogins()->remember('42', null);

    rememberedLogins()->forget($credential);

    expect(RememberedLogin::query()->sole()->selector)->toBe($other->selector);
});

test('the remembered logins leave with their player', function (): void {
    rememberedLogins()->remember('42', null);

    DB::table('players')->where('bnet_user_id', '42')->delete();

    expect(RememberedLogin::query()->count())->toBe(0);
});
