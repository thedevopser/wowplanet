<?php

declare(strict_types=1);

namespace App\Infrastructure\Reference\Exceptions;

final class MalformedSourceException extends ReferenceSyncException
{
    public static function withoutHeader(string $source): self
    {
        return new self(sprintf("La table DB2 %s a été servie sans ligne d'en-tête.", $source));
    }

    public static function withoutRows(string $source): self
    {
        return new self(sprintf('La table DB2 %s a été servie sans aucune ligne.', $source));
    }

    public static function identifier(string $source, string $value): self
    {
        return new self(sprintf('La table DB2 %s porte un identifiant illisible : « %s ».', $source, $value));
    }

    public static function number(string $source, string $value): self
    {
        return new self(sprintf('La table DB2 %s porte une valeur qui n’est pas un nombre : « %s ».', $source, $value));
    }

    public static function attCategory(string $name, string $reason): self
    {
        return new self(sprintf('Le fichier ATT %s est illisible : %s.', $name, $reason));
    }
}
