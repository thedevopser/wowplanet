<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

/**
 * What the Talebound game mode rewards, among what the site can follow: decor and
 * transmog appearances are left out, nothing reliable marking them as coming from the mode.
 */
enum TaleboundRewardKind: string
{
    case Mount = 'mount';
    case Pet = 'pet';
    case Toy = 'toy';
    case Title = 'title';
}
