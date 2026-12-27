<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Player\BattleNetLogin;
use App\Application\Player\CurrentPlayer;
use App\Application\Player\LoginTrigger;
use App\Application\Player\PendingLogin;
use App\Application\Player\PlayerRegistry;
use App\Application\Player\RememberedCredential;
use App\Application\Player\RememberedLoginRegistry;
use App\Http\Auth\RememberedLoginCookie;
use App\Http\Localization\AppLocale;
use App\Http\Localization\LocalizedRouteTable;
use App\Http\Localization\LocalizedUrls;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

class AuthController extends Controller
{
    public const string INTENDED_URL_SESSION_KEY = 'url.intended';

    /** The language of the page the login started from, to come back to it. */
    public const string LOCALE_SESSION_KEY = 'auth.locale';

    public const string PENDING_LOGIN_SESSION_KEY = 'auth.pending_login';

    private const string LOCALE_QUERY = 'lang';

    private const string HOME_PATH = '/';

    private const string DEFAULT_LANDING_PATH = '/mon-compte';

    private const string INTERRUPTED_LOGIN = 'auth.login.interrupted';

    private const string REFUSED_LOGIN = 'auth.login.refused';

    private const string FAILED_LOGIN = 'auth.login.failed';

    private const string REFRESHED_ACCOUNT = 'auth.notice.refreshed';

    private readonly string $clientId;

    private readonly string $clientSecret;

    private readonly string $redirectUri;

    private readonly string $region;

    public function __construct(
        private readonly PlayerRegistry $playerRegistry,
        private readonly RememberedLoginRegistry $rememberedLoginRegistry,
        private readonly LocalizedRouteTable $localizedRouteTable,
    ) {
        /** @var string $clientId */
        $clientId = config('services.blizzard.client_id', '');
        $this->clientId = $clientId;

        /** @var string $clientSecret */
        $clientSecret = config('services.blizzard.client_secret', '');
        $this->clientSecret = $clientSecret;

        /** @var string $redirectUri */
        $redirectUri = config('services.blizzard.redirect_uri', '');
        $this->redirectUri = $redirectUri;

        /** @var string $region */
        $region = config('services.blizzard.region', 'eu');
        $this->region = $region;
    }

    public function redirect(Request $request): RedirectResponse
    {
        $state = Str::random(40);
        $locale = AppLocale::fromHeader($request->string(self::LOCALE_QUERY)->toString());
        Session::put('blizzard_oauth_state', $state);
        Session::put(self::LOCALE_SESSION_KEY, $locale->value);
        Session::put(self::PENDING_LOGIN_SESSION_KEY, PendingLogin::fromQuery(
            $this->queryString($request, 'from'),
            $this->queryString($request, 'list'),
            $this->queryString($request, 'trigger'),
            $this->queryString($request, 'return'),
            $this->queryString($request, 'remember'),
            $this->localizedRouteTable->alternate(self::DEFAULT_LANDING_PATH, $locale) ?? self::DEFAULT_LANDING_PATH,
        ));

        $query = http_build_query([
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri,
            'response_type' => 'code',
            'scope' => 'wow.profile',
            'state' => $state,
        ]);

        return redirect(sprintf('https://%s.battle.net/oauth/authorize?%s', $this->region, $query));
    }

    public function callback(Request $request, LocalizedUrls $localizedUrls, CurrentPlayer $currentPlayer): RedirectResponse
    {
        $locale = $this->pullLoginLocale();
        app()->setLocale($locale->value);
        $home = $localizedUrls->absolute(self::HOME_PATH, $locale);
        $pendingLogin = $this->pullPendingLogin();

        try {
            /** @var string $code */
            $code = $request->input('code', '');
            /** @var string $state */
            $state = $request->input('state', '');
            /** @var string $expectedState */
            $expectedState = Session::pull('blizzard_oauth_state', '');

            if ($code === '' || $state === '' || $state !== $expectedState) {
                Log::warning('Blizzard OAuth: state mismatch or missing params', [
                    'has_code' => $code !== '',
                    'has_state' => $state !== '',
                    'state_matches' => $state === $expectedState,
                ]);

                return redirect($home)->with('error', __(self::INTERRUPTED_LOGIN));
            }

            $response = Http::asForm()
                ->timeout(10)
                ->withBasicAuth($this->clientId, $this->clientSecret)
                ->post(sprintf('https://%s.battle.net/oauth/token', $this->region), [
                    'grant_type' => 'authorization_code',
                    'code' => $code,
                    'redirect_uri' => $this->redirectUri,
                ]);

            if ($response->failed()) {
                Log::error('Blizzard OAuth: token exchange failed', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return redirect($home)->with('error', __(self::REFUSED_LOGIN));
            }

            $tokenData = $response->json();
            $tokenData = is_array($tokenData) ? $tokenData : [];
            $accessToken = $tokenData['access_token'] ?? null;

            if (! is_string($accessToken) || $accessToken === '') {
                Log::error('Blizzard OAuth: missing access_token in response', [
                    'response_keys' => array_keys($tokenData),
                ]);

                return redirect($home)->with('error', __(self::REFUSED_LOGIN));
            }

            $expiresIn = $tokenData['expires_in'] ?? null;
            $battleNetLogin = $this->identify($accessToken, $this->tokenExpiresAt(is_int($expiresIn) ? $expiresIn : null, array_key_exists('expires_in', $tokenData)));
            $this->playerRegistry->recordLogin($battleNetLogin, $pendingLogin);
            $deviceCookie = $pendingLogin->remember ? $this->rememberDevice($request, $battleNetLogin->bnetUserId) : $this->forgetDevice($request);
            $this->openPlayerSession($currentPlayer, $battleNetLogin->bnetUserId);

            Log::info('Bnet user logged in', ['sub' => $battleNetLogin->bnetUserId]);

            $landingPath = $this->pullLandingPath();

            $redirect = $this->comeBack($pendingLogin->returnPath ?? $landingPath ?? $localizedUrls->absolute(self::DEFAULT_LANDING_PATH, $locale), $pendingLogin->trigger);

            return $deviceCookie instanceof Cookie ? $redirect->withCookie($deviceCookie) : $redirect;
        } catch (\Throwable $throwable) {
            // No trace: with exception arguments kept, a frame would copy the start of the user token.
            Log::error('Blizzard OAuth: unexpected error during callback', [
                'exception' => $throwable::class,
                'message' => $throwable->getMessage(),
            ]);

            return redirect($home)->with('error', __(self::FAILED_LOGIN));
        }
    }

    private function rememberDevice(Request $request, string $bnetUserId): Cookie
    {
        return RememberedLoginCookie::carrying($this->rememberedLoginRegistry->remember($bnetUserId, RememberedLoginCookie::read($request)));
    }

    /**
     * The choice made at this login replaces the former one: the device must not bring back
     * a player who logged in for one session.
     */
    private function forgetDevice(Request $request): ?Cookie
    {
        $former = RememberedLoginCookie::read($request);

        if (! $former instanceof RememberedCredential) {
            return null;
        }

        $this->rememberedLoginRegistry->forget($former);

        return RememberedLoginCookie::forgotten();
    }

    private function comeBack(string $url, LoginTrigger $loginTrigger): RedirectResponse
    {
        $redirect = redirect($url);

        return $loginTrigger === LoginTrigger::Refresh ? $redirect->with('success', __(self::REFRESHED_ACCOUNT)) : $redirect;
    }

    private function pullLandingPath(): ?string
    {
        $intended = Session::pull(self::INTENDED_URL_SESSION_KEY);

        if (! is_string($intended) || ! PendingLogin::isSitePath($intended)) {
            return null;
        }

        return $intended;
    }

    private function pullLoginLocale(): AppLocale
    {
        $locale = Session::pull(self::LOCALE_SESSION_KEY);

        return AppLocale::fromHeader(is_string($locale) ? $locale : null);
    }

    private function pullPendingLogin(): PendingLogin
    {
        $pendingLogin = Session::pull(self::PENDING_LOGIN_SESSION_KEY);

        return $pendingLogin instanceof PendingLogin
            ? $pendingLogin
            : PendingLogin::fromQuery(null, null, null, null, null, self::DEFAULT_LANDING_PATH);
    }

    private function queryString(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) ? $value : null;
    }

    /**
     * A lifetime that is not a number of seconds makes the token due at once: the player
     * stays logged in and is offered to refresh.
     */
    private function tokenExpiresAt(?int $expiresIn, bool $lifetimeGiven): CarbonImmutable
    {
        $now = CarbonImmutable::now();

        if ($expiresIn === null) {
            Log::warning('Blizzard OAuth: token without a usable lifetime', ['has_expires_in' => $lifetimeGiven]);

            return $now;
        }

        return $now->addSeconds($expiresIn);
    }

    /**
     * A login without the account id cannot belong to anybody: it fails instead of
     * opening a session without identity.
     *
     * @throws RequestException
     */
    private function identify(#[\SensitiveParameter] string $accessToken, CarbonImmutable $tokenExpiresAt): BattleNetLogin
    {
        $response = Http::withToken($accessToken)
            ->timeout(10)
            ->get(sprintf('https://%s.battle.net/oauth/userinfo', $this->region));
        $userInfo = $response->throw()
            ->json();
        $userInfo = is_array($userInfo) ? $userInfo : [];

        $battleTag = $userInfo['battletag'] ?? null;

        return new BattleNetLogin(
            bnetUserId: is_string($userInfo['sub'] ?? null) ? $userInfo['sub'] : '',
            battleTag: is_string($battleTag) && $battleTag !== '' ? $battleTag : null,
            userToken: $accessToken,
            tokenExpiresAt: $tokenExpiresAt,
        );
    }

    private function openPlayerSession(CurrentPlayer $currentPlayer, string $bnetUserId): void
    {
        /** @var string $adminId */
        $adminId = config('services.blizzard.admin_bnet_id', '');

        Session::regenerate();
        $currentPlayer->open($bnetUserId, isAdmin: $adminId !== '' && $bnetUserId === $adminId);
    }
}
