<?php

declare(strict_types=1);

namespace App\Application\Import;

/**
 * Aucun import n'a encore abouti : il n'existe pas de date à laquelle les données de la
 * base auraient été synchronisées, et rien ne doit en inventer une.
 */
final class NoSuccessfulImportException extends \RuntimeException
{
    public static function yet(): self
    {
        return new self("Aucun import n'a encore abouti.");
    }
}
