<?php

declare(strict_types=1);

namespace App\Application\Returns;

enum ReachedThreshold: string
{
    case Below = 'below';
    case Passable = 'passable';
    case Good = 'good';
}
