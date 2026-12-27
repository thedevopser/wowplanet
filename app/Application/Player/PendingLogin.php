<?php

declare(strict_types=1);

namespace App\Application\Player;

use App\Application\Seo\ListingCollection;

/**
 * A login as its link described it, validated when it leaves for Battle.net and consumed
 * once by the callback.
 */
final readonly class PendingLogin
{
    /**
     * Only a path of this site is followed: the value comes from the request, and following
     * an absolute or protocol-relative one would make an open redirect.
     */
    public const string SITE_PATH_PATTERN = '#^/(?![/\\\\])#';

    private const string REMEMBERED = '1';

    private function __construct(
        public LoginOrigin $origin,
        public ?ListingCollection $databaseList,
        public LoginTrigger $trigger,
        public ?string $returnPath,
        public bool $remember,
    ) {}

    public static function fromQuery(?string $from, ?string $list, ?string $trigger, ?string $return, ?string $remember, string $accountHomePath): self
    {
        $origin = LoginOrigin::fromQuery($from);

        return new self(
            $origin,
            $origin === LoginOrigin::Database ? ListingCollection::tryFrom((string) $list) : null,
            LoginTrigger::fromQuery($trigger),
            self::returnPath($return, $accountHomePath),
            $remember === self::REMEMBERED,
        );
    }

    public static function isSitePath(string $path): bool
    {
        return preg_match(self::SITE_PATH_PATTERN, $path) === 1;
    }

    private static function returnPath(?string $return, string $accountHomePath): ?string
    {
        if ($return === null) {
            return null;
        }

        return self::isSitePath($return) ? $return : $accountHomePath;
    }
}
