<?php

declare(strict_types=1);

use App\Application\Player\LoginOrigin;
use App\Application\Player\LoginTrigger;
use App\Application\Player\RememberedCredential;
use App\Application\Player\RememberedLoginRegistry;
use App\Application\Seo\ListingCollection;
use App\Http\Auth\RememberedLoginCookie;
use App\Http\Controllers\AuthController;
use App\Infrastructure\Blizzard\BlizzardApiClient;
use App\Infrastructure\Blizzard\Responses\ResponsePayload;
use App\Models\Player;
use App\Models\PlayerLogin;
use App\Models\RememberedLogin;
use Carbon\CarbonImmutable;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Request as PsrRequest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;
use Tests\TestCase;

const USER_TOKEN = 'user-token-secret';

const ACCOUNT_PROFILE = [
    'wow_accounts' => [
        ['characters' => [[
            'id' => 101,
            'name' => 'Thrall',
            'realm' => ['name' => 'Hyjal', 'slug' => 'hyjal'],
            'level' => 80,
            'playable_class' => ['id' => 7, 'name' => 'Chaman'],
            'playable_race' => ['id' => 2, 'name' => 'Orc'],
            'faction' => ['type' => 'HORDE', 'name' => 'Horde'],
        ]]],
        ['characters' => [[
            'id' => 202,
            'name' => 'Jaina',
            'realm' => ['name' => 'Kirin Tor', 'slug' => 'kirin-tor'],
            'level' => 70,
            'playable_class' => ['id' => 8, 'name' => 'Mage'],
            'playable_race' => ['id' => 1, 'name' => 'Humain'],
            'faction' => ['type' => 'ALLIANCE', 'name' => 'Alliance'],
        ]]],
    ],
];

beforeEach(function (): void {
    config([
        'logging.channels.capture' => ['driver' => 'monolog', 'handler' => TestHandler::class, 'level' => 'debug'],
        'logging.default' => 'capture',
    ]);
    $this->travelTo(CarbonImmutable::parse('2026-12-26 20:00:00'));
});

/**
 * @return list<array{message: string, context: array<array-key, mixed>}>
 */
function capturedLogs(): array
{
    $handler = Log::channel('capture')->getLogger()->getHandlers()[0];
    throw_unless($handler instanceof TestHandler, RuntimeException::class, 'The default channel is not the in-memory one.');

    return array_map(
        static fn (LogRecord $logRecord): array => ['message' => $logRecord->message, 'context' => $logRecord->context],
        $handler->getRecords(),
    );
}

/**
 * The account list is read through the Blizzard client, which carries the hourly budget
 * and the rate limit. One answer per login, in order: the router keeps the controller,
 * and its client, from one request of a test to the next.
 */
function accountProfileAnswers(callable|array ...$profiles): void
{
    $answers = array_map(
        static fn (callable|array $profile): callable => is_callable($profile) ? $profile : fn (): ResponsePayload => ResponsePayload::forEndpoint('profile/user/wow', $profile),
        $profiles,
    );

    test()->mock(BlizzardApiClient::class)
        ->shouldReceive('getWithUserToken')
        ->with('profile/user/wow', USER_TOKEN)
        ->andReturnUsing(static function () use (&$answers): ResponsePayload {
            $answer = count($answers) > 1 ? array_shift($answers) : $answers[0];

            return $answer();
        });
}

/**
 * @param  array<string, mixed>|null  $token
 * @param  array<string, mixed>|callable|null  $userInfo
 */
function fakeBattleNet(?array $token = null, callable|array|null $userInfo = null): void
{
    // A second fake would only add stubs behind the first ones, which keep answering.
    $factory = new HttpFactory;
    $factory->preventStrayRequests();
    Http::swap($factory);

    Http::fake([
        '*.battle.net/oauth/token' => Http::response($token ?? ['access_token' => USER_TOKEN, 'token_type' => 'bearer', 'expires_in' => 86399]),
        '*.battle.net/oauth/userinfo' => is_callable($userInfo) ? $userInfo : Http::response($userInfo ?? ['sub' => '12345', 'battletag' => 'Thrall#1234']),
    ]);
}

function startLogin(TestCase $testCase, string $query = ''): string
{
    $location = (string) $testCase->get('/auth/blizzard/redirect'.($query === '' ? '' : '?'.$query))->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $parameters);

    return is_string($parameters['state'] ?? null) ? $parameters['state'] : '';
}

function finishLogin(TestCase $testCase, string $state): TestResponse
{
    return $testCase->get('/auth/blizzard/callback?code=valid-code&state='.$state);
}

function logIn(TestCase $testCase, string $query = ''): TestResponse
{
    return finishLogin($testCase, startLogin($testCase, $query));
}

function nothingRecorded(): void
{
    expect(Player::query()->count())->toBe(0)
        ->and(PlayerLogin::query()->count())->toBe(0);
}

test('redirect sends to blizzard oauth', function (): void {
    $location = $this->get('/auth/blizzard/redirect')->assertRedirect()->headers->get('Location');

    expect($location)->toBeString()
        ->toContain('battle.net/oauth/authorize')
        ->toContain('wow.profile');
});

test('a first login creates the known player with its battletag', function (): void {
    fakeBattleNet();
    accountProfileAnswers(ACCOUNT_PROFILE);

    logIn($this)->assertRedirect('/mon-compte');

    $player = Player::query()->findOrFail('12345');
    expect($player->battletag)->toBe('Thrall#1234')
        ->and($player->first_seen_at->toDateTimeString())->toBe('2026-12-26 20:00:00')
        ->and($player->last_seen_at->toDateTimeString())->toBe('2026-12-26 20:00:00');
});

test('the user token is kept on the player, encrypted, until the end battle.net gave it', function (): void {
    fakeBattleNet();
    accountProfileAnswers(ACCOUNT_PROFILE);

    logIn($this);

    $stored = DB::table('players')->where('bnet_user_id', '12345')->value('blizzard_token');
    $player = Player::query()->findOrFail('12345');

    expect($stored)->toBeString()->not->toContain(USER_TOKEN)
        ->and($player->blizzard_token)->toBe(USER_TOKEN)
        ->and($player->blizzard_token_expires_at?->toDateTimeString())->toBe('2026-12-27 19:59:59');
});

test('a token without a usable lifetime is due at the time of the login', function (?array $token): void {
    fakeBattleNet(token: $token);
    accountProfileAnswers(ACCOUNT_PROFILE);

    logIn($this)->assertRedirect('/mon-compte');

    expect(Player::query()->findOrFail('12345')->blizzard_token_expires_at?->toDateTimeString())->toBe('2026-12-26 20:00:00');
})->with([
    'no expires_in' => [['access_token' => USER_TOKEN]],
    'expires_in as text' => [['access_token' => USER_TOKEN, 'expires_in' => '86399']],
    'expires_in as float' => [['access_token' => USER_TOKEN, 'expires_in' => 86399.5]],
]);

test('a new login updates the battletag and the last visit and keeps the first one', function (): void {
    fakeBattleNet();
    accountProfileAnswers(ACCOUNT_PROFILE);
    logIn($this);

    $this->travelTo(CarbonImmutable::parse('2026-12-28 09:30:00'));
    fakeBattleNet(userInfo: ['sub' => '12345', 'battletag' => 'Thrall#9999']);
    logIn($this);

    $player = Player::query()->findOrFail('12345');
    expect($player->battletag)->toBe('Thrall#9999')
        ->and($player->first_seen_at->toDateTimeString())->toBe('2026-12-26 20:00:00')
        ->and($player->last_seen_at->toDateTimeString())->toBe('2026-12-28 09:30:00');
});

test('a login stores the characters of the account and when they were read', function (): void {
    fakeBattleNet();
    accountProfileAnswers(ACCOUNT_PROFILE);

    logIn($this);

    $player = Player::query()->findOrFail('12345');
    expect($player->characters->toStored())->toBe([
        ['id' => 101, 'name' => 'Thrall', 'realm' => 'Hyjal', 'realmSlug' => 'hyjal', 'level' => 80, 'classId' => 7, 'raceId' => 2, 'faction' => 'HORDE'],
        ['id' => 202, 'name' => 'Jaina', 'realm' => 'Kirin Tor', 'realmSlug' => 'kirin-tor', 'level' => 70, 'classId' => 8, 'raceId' => 1, 'faction' => 'ALLIANCE'],
    ])
        ->and($player->characters_synced_at?->toDateTimeString())->toBe('2026-12-26 20:00:00');
});

test('an unreadable account list keeps the stored one and still logs the player in', function (): void {
    fakeBattleNet();
    accountProfileAnswers(ACCOUNT_PROFILE, fn (): never => throw new ConnectException('timed out', new PsrRequest('GET', 'profile/user/wow')));
    logIn($this);

    $this->travelTo(CarbonImmutable::parse('2026-12-28 09:30:00'));

    logIn($this)->assertRedirect('/mon-compte')->assertSessionMissing('error');

    $player = Player::query()->findOrFail('12345');
    expect($player->characters->all())->toHaveCount(2)
        ->and($player->characters_synced_at?->toDateTimeString())->toBe('2026-12-26 20:00:00')
        ->and($player->last_seen_at->toDateTimeString())->toBe('2026-12-28 09:30:00')
        ->and(session('bnet_user_id'))->toBe('12345');
});

test('a first login whose account list cannot be read leaves an empty undated list', function (): void {
    fakeBattleNet();
    accountProfileAnswers(fn (): never => throw new ConnectException('timed out', new PsrRequest('GET', 'profile/user/wow')));

    logIn($this)->assertRedirect('/mon-compte');

    $player = Player::query()->findOrFail('12345');
    expect($player->characters->isEmpty())->toBeTrue()
        ->and($player->characters_synced_at)->toBeNull();
});

test('an account list that is not json keeps the login', function (): void {
    fakeBattleNet();
    accountProfileAnswers(fn (): never => throw new JsonException('Syntax error'));

    logIn($this)->assertRedirect('/mon-compte')->assertSessionMissing('error');

    expect(Player::query()->findOrFail('12345')->characters_synced_at)->toBeNull();
});

test('an unexpected error during the login leaves no part of the token in the logs', function (): void {
    fakeBattleNet();
    accountProfileAnswers(fn (): never => throw new RuntimeException('boom'));

    logIn($this)->assertRedirect('/')->assertSessionHas('error');

    expect(json_encode(capturedLogs()))->not->toContain(substr(USER_TOKEN, 0, 10))
        ->and(capturedLogs())->toContain(['message' => 'Blizzard OAuth: unexpected error during callback', 'context' => ['exception' => RuntimeException::class, 'message' => 'boom']]);
});

test('a successful login identifies the session without keeping the token in it', function (): void {
    config(['services.blizzard.admin_bnet_id' => '999']);
    fakeBattleNet();
    accountProfileAnswers(ACCOUNT_PROFILE);

    logIn($this)
        ->assertSessionHas('bnet_user_id', '12345')
        ->assertSessionMissing('blizzard_user_token')
        ->assertSessionMissing('bnet_battletag')
        ->assertSessionMissing('is_admin');

    expect(serialize(session()->all()))->not->toContain(USER_TOKEN);
    Http::assertSent(fn ($request): bool => str_ends_with((string) $request->url(), '/oauth/userinfo')
        && $request->hasHeader('Authorization', 'Bearer '.USER_TOKEN));
});

test('a successful login starts a new session', function (): void {
    fakeBattleNet();
    accountProfileAnswers(ACCOUNT_PROFILE);
    $state = startLogin($this);
    $before = session()->getId();

    $this->withCookie((string) config('session.cookie'), $before);
    finishLogin($this, $state);

    expect(session()->getId())->not->toBe($before)
        ->and(session('bnet_user_id'))->toBe('12345');
});

test('the player whose id is the configured admin id is flagged admin', function (): void {
    config(['services.blizzard.admin_bnet_id' => '12345']);
    fakeBattleNet();
    accountProfileAnswers(ACCOUNT_PROFILE);

    logIn($this)->assertSessionHas('is_admin', true);
});

test('the login log names the account by its id only', function (): void {
    fakeBattleNet();
    accountProfileAnswers(ACCOUNT_PROFILE);

    logIn($this);

    $logs = capturedLogs();
    expect($logs)->toContain(['message' => 'Bnet user logged in', 'context' => ['sub' => '12345']])
        ->and(json_encode($logs))->not->toContain('Thrall#1234')
        ->not->toContain(USER_TOKEN);
});

test('a login started from a database list records its origin and comes back to the list', function (): void {
    fakeBattleNet();
    accountProfileAnswers(ACCOUNT_PROFILE);

    logIn($this, 'from=database&list=mounts&return=/base-de-donnees/montures')
        ->assertRedirect('/base-de-donnees/montures');

    $playerLogin = PlayerLogin::query()->sole();
    expect($playerLogin->bnet_user_id)->toBe('12345')
        ->and($playerLogin->origin)->toBe(LoginOrigin::Database)
        ->and($playerLogin->database_list)->toBe(ListingCollection::Mounts)
        ->and($playerLogin->trigger)->toBe(LoginTrigger::Login)
        ->and($playerLogin->logged_in_at->toDateTimeString())->toBe('2026-12-26 20:00:00');
});

test('a login with unknown parameters is recorded as a plain login from elsewhere', function (): void {
    fakeBattleNet();
    accountProfileAnswers(ACCOUNT_PROFILE);

    logIn($this, 'from=hack&trigger=x&list=y');

    $playerLogin = PlayerLogin::query()->sole();
    expect($playerLogin->origin)->toBe(LoginOrigin::Other)
        ->and($playerLogin->database_list)->toBeNull()
        ->and($playerLogin->trigger)->toBe(LoginTrigger::Login);
});

test('a refresh is recorded as such', function (): void {
    fakeBattleNet();
    accountProfileAnswers(ACCOUNT_PROFILE);

    logIn($this, 'from=account&trigger=refresh');

    expect(PlayerLogin::query()->sole()->trigger)->toBe(LoginTrigger::Refresh);
});

test('a refresh comes back to its page and says the account data is refreshed', function (string $query, string $page, string $message): void {
    fakeBattleNet();
    accountProfileAnswers(ACCOUNT_PROFILE);

    logIn($this, $query)->assertRedirect($page)->assertSessionHas('success', $message);
})->with([
    'french' => ['trigger=refresh&from=account&return=%2Fmon-compte%2Fscore', '/mon-compte/score', 'Données du compte actualisées'],
    'english' => ['lang=en&trigger=refresh&from=account&return=%2Fen%2Fmy-account%2Fscore', '/en/my-account/score', 'Account data refreshed'],
]);

test('a plain login says nothing about refreshed data', function (): void {
    fakeBattleNet();
    accountProfileAnswers(ACCOUNT_PROFILE);

    logIn($this)->assertSessionMissing('success');
});

test('a refresh refused by battle.net does not claim the data is refreshed', function (): void {
    fakeBattleNet(token: ['error' => 'invalid_grant']);

    logIn($this, 'trigger=refresh')->assertSessionMissing('success')->assertSessionHas('error');
});

test('every login adds its own line', function (): void {
    fakeBattleNet();
    accountProfileAnswers(ACCOUNT_PROFILE);

    logIn($this, 'from=database&list=pets');
    logIn($this, 'from=character');

    expect(PlayerLogin::query()->orderBy('id')->pluck('origin')->all())->toBe([LoginOrigin::Database, LoginOrigin::Character]);
});

test('a return outside the site leads to the account home of the language', function (string $return, string $home): void {
    fakeBattleNet();
    accountProfileAnswers(ACCOUNT_PROFILE);

    logIn($this, http_build_query(['return' => $return, 'lang' => str_starts_with($home, '/en') ? 'en' : 'fr']))
        ->assertRedirect($home);
})->with([
    ['//evil.example', '/mon-compte'],
    ['https://evil.example/phish', '/mon-compte'],
    ['/\\evil.example', '/en/my-account'],
]);

test('a return named by the link wins over the page remembered by the account', function (): void {
    fakeBattleNet();
    accountProfileAnswers(ACCOUNT_PROFILE);
    session(['url.intended' => '/mon-compte/score']);

    logIn($this, 'return=/base-de-donnees/mascottes')
        ->assertRedirect('/base-de-donnees/mascottes')
        ->assertSessionMissing('url.intended');
});

test('a login without return comes back to the page asked for before signing in', function (): void {
    fakeBattleNet();
    accountProfileAnswers(ACCOUNT_PROFILE);
    session(['url.intended' => '/mon-compte/score']);

    logIn($this)
        ->assertRedirect('/mon-compte/score')
        ->assertSessionMissing('url.intended');
});

test('a login ignores a remembered page outside the site', function (string $intended): void {
    fakeBattleNet();
    accountProfileAnswers(ACCOUNT_PROFILE);
    session(['url.intended' => $intended]);

    logIn($this)->assertRedirect('/mon-compte');
})->with(['https://evil.example/phish', '//evil.example', '/\\evil.example', 'my-score']);

test('a callback whose state does not match records nothing', function (): void {
    fakeBattleNet();
    startLogin($this);

    finishLogin($this, 'invalid')
        ->assertRedirect('/')
        ->assertSessionHas('error', 'La connexion Battle.net a été interrompue. Relancez-la depuis le bouton « Se connecter ».');

    nothingRecorded();
});

test('a callback that was never started records nothing', function (): void {
    $this->get('/auth/blizzard/callback?code=abc&state=invalid')->assertRedirect('/');

    nothingRecorded();
});

test('a login refused by battle.net records nothing and tells the user to retry', function (PromiseInterface $promise): void {
    Http::fake(['*.battle.net/oauth/token' => $promise]);

    logIn($this)
        ->assertRedirect('/')
        ->assertSessionHas('error', 'Battle.net n’a pas validé la connexion. Réessayez dans un instant.');

    nothingRecorded();
})->with([
    'token exchange failure' => fn (): PromiseInterface => Http::response([], 500),
    'token without access token' => fn (): PromiseInterface => Http::response(['token_type' => 'bearer']),
    'access token not a string' => fn (): PromiseInterface => Http::response(['access_token' => 42]),
]);

test('a login whose account cannot be identified records nothing and tells the user to retry', function (callable|array $userInfo): void {
    config(['services.blizzard.admin_bnet_id' => '']);
    fakeBattleNet(userInfo: $userInfo);

    logIn($this)
        ->assertRedirect('/')
        ->assertSessionHas('error', 'Une erreur est survenue pendant la connexion à Battle.net. Réessayez dans un instant.')
        ->assertSessionMissing('bnet_user_id')
        ->assertSessionMissing('is_admin');

    nothingRecorded();
})->with([
    'no sub' => [['battletag' => 'Thrall#1234']],
    'empty sub' => [['sub' => '', 'battletag' => 'Thrall#1234']],
    'sub as number' => [['sub' => 12345, 'battletag' => 'Thrall#1234']],
    'user info failure' => fn (): Closure => fn (): PromiseInterface => Http::response([], 500),
    'user info unreachable' => fn (): Closure => function (): never {
        throw new ConnectionException('Connection timed out');
    },
]);

test('a player without a battletag is still known', function (): void {
    fakeBattleNet(userInfo: ['sub' => '12345', 'battletag' => ['Thrall']]);
    accountProfileAnswers(ACCOUNT_PROFILE);

    logIn($this)->assertRedirect('/mon-compte');

    expect(Player::query()->findOrFail('12345')->battletag)->toBeNull();
});

test('an unexpected login error tells the user to retry', function (): void {
    Http::fake(['*.battle.net/oauth/token' => fn (): never => throw new RuntimeException('network down')]);

    logIn($this)
        ->assertSessionHas('error', 'Une erreur est survenue pendant la connexion à Battle.net. Réessayez dans un instant.');

    nothingRecorded();
});

test('a failed login keeps the remembered page for the next attempt', function (): void {
    $this->withSession(['url.intended' => '/mon-compte/score'])
        ->get('/auth/blizzard/callback?code=abc&state=invalid')
        ->assertRedirect('/')
        ->assertSessionHas('url.intended', '/mon-compte/score');
});

test('a login started from an english page remembers its language', function (): void {
    $this->get('/auth/blizzard/redirect?lang=en')->assertSessionHas(AuthController::LOCALE_SESSION_KEY, 'en');
});

test('a login started with an unknown language remembers french', function (): void {
    $this->get('/auth/blizzard/redirect?lang=de')->assertSessionHas(AuthController::LOCALE_SESSION_KEY, 'fr');
});

test('a successful login started in english leads to the english account hub', function (): void {
    fakeBattleNet();
    accountProfileAnswers(ACCOUNT_PROFILE);

    logIn($this, 'lang=en')
        ->assertRedirect('/en/my-account')
        ->assertSessionMissing(AuthController::LOCALE_SESSION_KEY);
});

test('a failed login started in english tells it in english on the english home page', function (): void {
    startLogin($this, 'lang=en');

    finishLogin($this, 'invalid')
        ->assertRedirect('/en')
        ->assertSessionHas('error', 'The Battle.net login was interrupted. Start it again from the “Log in” button.');
});

test('a login asked to be remembered leaves a thirty day cookie on the device', function (): void {
    fakeBattleNet();
    accountProfileAnswers(ACCOUNT_PROFILE);

    $response = logIn($this, 'remember=1')->assertRedirect('/mon-compte');

    $cookie = $response->getCookie(RememberedLoginCookie::NAME);
    $remembered = RememberedLogin::query()->sole();
    $credential = RememberedCredential::tryFromCookie((string) $cookie?->getValue());
    expect($remembered->bnet_user_id)->toBe('12345')
        ->and($remembered->expires_at->toDateTimeString())->toBe('2027-01-25 20:00:00')
        ->and($credential?->selector)->toBe($remembered->selector)
        ->and($credential?->matches($remembered->validator_hash))->toBeTrue()
        ->and($cookie?->isHttpOnly())->toBeTrue()
        ->and($cookie?->isSecure())->toBeTrue()
        ->and($cookie?->getSameSite())->toBe('lax')
        ->and($cookie?->getExpiresTime())->toBe(CarbonImmutable::parse('2027-01-25 20:00:00')->getTimestamp());
});

test('a login that does not ask to be remembered leaves nothing', function (string $query): void {
    fakeBattleNet();
    accountProfileAnswers(ACCOUNT_PROFILE);

    logIn($this, $query)->assertRedirect('/mon-compte')->assertCookieMissing(RememberedLoginCookie::NAME);

    expect(RememberedLogin::query()->count())->toBe(0);
})->with(['absent' => '', 'zero' => 'remember=0', 'text' => 'remember=true', 'list' => 'remember[]=1']);

test('a failed login remembers nobody', function (): void {
    fakeBattleNet(token: ['error' => 'invalid_grant']);

    logIn($this, 'remember=1')->assertCookieMissing(RememberedLoginCookie::NAME);

    expect(RememberedLogin::query()->count())->toBe(0);
});

test('a device that logs in again replaces its remembered login and leaves the other devices', function (): void {
    knownPlayer('12345');
    $registry = resolve(RememberedLoginRegistry::class);
    $former = $registry->remember('12345', null);
    $elsewhere = $registry->remember('12345', null);
    fakeBattleNet();
    accountProfileAnswers(ACCOUNT_PROFILE);

    $response = $this->withCookie(RememberedLoginCookie::NAME, $former->toCookie());
    $renewed = RememberedCredential::tryFromCookie((string) logIn($response, 'trigger=refresh&remember=1')->getCookie(RememberedLoginCookie::NAME)?->getValue());

    expect(RememberedLogin::query()->pluck('selector')->sort()->values()->all())
        ->toBe(collect([$elsewhere->selector, $renewed?->selector])->sort()->values()->all())
        ->and($renewed?->selector)->not->toBe($former->selector);
});

test('a cookie that no longer identifies anybody does not take the place of the new one', function (): void {
    fakeBattleNet();
    accountProfileAnswers(ACCOUNT_PROFILE);

    $state = startLogin($this, 'remember=1');
    $response = finishLogin($this->withCookie(RememberedLoginCookie::NAME, RememberedCredential::generate()->toCookie()), $state);

    expect(RememberedCredential::tryFromCookie((string) $response->getCookie(RememberedLoginCookie::NAME)?->getValue())?->selector)
        ->toBe(RememberedLogin::query()->sole()->selector);
});

test('a login that does not ask to be remembered forgets the device', function (): void {
    knownPlayer('777');
    $former = resolve(RememberedLoginRegistry::class)->remember('777', null);
    fakeBattleNet();
    accountProfileAnswers(ACCOUNT_PROFILE);

    logIn($this->withCookie(RememberedLoginCookie::NAME, $former->toCookie()))->assertCookieExpired(RememberedLoginCookie::NAME);

    expect(RememberedLogin::query()->count())->toBe(0);
});
