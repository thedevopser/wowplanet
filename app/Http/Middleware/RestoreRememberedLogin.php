<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Application\Player\CurrentPlayer;
use App\Application\Player\RememberedCredential;
use App\Application\Player\RememberedLoginRegistry;
use App\Http\Auth\RememberedLoginCookie;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Finds the player of a remembered device again when the session has none, for pages and
 * API calls alike. The administrator rights only come from Battle.net.
 */
final readonly class RestoreRememberedLogin
{
    public function __construct(
        private RememberedLoginRegistry $rememberedLoginRegistry,
        private CurrentPlayer $currentPlayer,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $credential = RememberedLoginCookie::read($request);
        $this->currentPlayer->comeFrom($credential);

        if (! RememberedLoginCookie::isCarriedBy($request) || $this->currentPlayer->isIdentified()) {
            return $next($request);
        }

        $restored = $this->restore($request, $credential);
        $response = $next($request);

        if ($restored) {
            return $response;
        }

        if (! $this->setsTheCookie($response)) {
            $response->headers->setCookie(RememberedLoginCookie::forgotten());
        }

        return $response;
    }

    private function restore(Request $request, ?RememberedCredential $rememberedCredential): bool
    {
        $bnetUserId = $rememberedCredential instanceof RememberedCredential ? $this->rememberedLoginRegistry->restore($rememberedCredential) : null;

        if ($bnetUserId === null) {
            return false;
        }

        $request->session()->regenerate();
        $this->currentPlayer->open($bnetUserId, isAdmin: false);

        return true;
    }

    /**
     * A login that ends in this very request already gave the device a new cookie.
     */
    private function setsTheCookie(Response $response): bool
    {
        return array_any($response->headers->getCookies(), static fn (Cookie $cookie): bool => $cookie->getName() === RememberedLoginCookie::NAME);
    }
}
