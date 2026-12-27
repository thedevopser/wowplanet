<?php

declare(strict_types=1);

namespace App\Application\Player;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * What Battle.net answered to a successful login: who the account is and its user token.
 */
final readonly class BattleNetLogin
{
    public function __construct(
        public string $bnetUserId,
        public ?string $battleTag,
        #[\SensitiveParameter] public string $userToken,
        public CarbonImmutable $tokenExpiresAt,
    ) {
        throw_if($bnetUserId === '', InvalidArgumentException::class, 'A Battle.net login needs the account id.');

        throw_if($userToken === '', InvalidArgumentException::class, 'A Battle.net login needs the user token.');
    }
}
