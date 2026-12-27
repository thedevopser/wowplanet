<?php

declare(strict_types=1);

namespace App\Http\Auth;

use App\Application\Player\RememberedCredential;
use App\Application\Player\RememberedLoginRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Encrypted like every other cookie of the site, and always secure whatever the settings
 * of the session cookie.
 */
final readonly class RememberedLoginCookie
{
    public const string NAME = 'wowplanet_remember';

    /**
     * A cookie that could not be decrypted is still there, emptied of its value.
     */
    public static function isCarriedBy(Request $request): bool
    {
        return $request->cookies->has(self::NAME);
    }

    public static function read(Request $request): ?RememberedCredential
    {
        $value = $request->cookie(self::NAME);

        return is_string($value) ? RememberedCredential::tryFromCookie($value) : null;
    }

    public static function carrying(RememberedCredential $rememberedCredential): Cookie
    {
        return self::cookie($rememberedCredential->toCookie(), CarbonImmutable::now()->addDays(RememberedLoginRegistry::LIFETIME_DAYS));
    }

    public static function forgotten(): Cookie
    {
        return self::cookie('', CarbonImmutable::now()->subYear());
    }

    private static function cookie(#[\SensitiveParameter] string $value, CarbonImmutable $expiresAt): Cookie
    {
        return Cookie::create(self::NAME, $value, $expiresAt, secure: true, httpOnly: true, sameSite: Cookie::SAMESITE_LAX);
    }
}
