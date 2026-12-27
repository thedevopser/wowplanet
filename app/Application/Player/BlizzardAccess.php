<?php

declare(strict_types=1);

namespace App\Application\Player;

/**
 * Whether the site can still read the account on Battle.net for an identified player. It says
 * nothing about identity: an expired access leaves the player signed in.
 */
enum BlizzardAccess: string
{
    case Valid = 'valid';
    case Expired = 'expired';
}
