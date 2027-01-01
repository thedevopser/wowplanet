<?php

declare(strict_types=1);

namespace App\Infrastructure\Reference\Exceptions;

final class DownloadFailedException extends ReferenceSyncException
{
    public static function status(string $source, int $status): self
    {
        return new self(sprintf('Téléchargement de la table DB2 %s refusé par wago.tools (HTTP %d).', $source, $status));
    }

    public static function empty(string $source): self
    {
        return new self(sprintf('Téléchargement de la table DB2 %s vide.', $source));
    }

    public static function archive(string $source, string $build, int $status): self
    {
        return new self(sprintf('Téléchargement de la table DB2 %s du client %s refusé par wago.tools (HTTP %d).', $source, $build, $status));
    }

    public static function att(string $path, string $commit, int $status): self
    {
        return new self(sprintf('Téléchargement de %s dans ATT au commit %s refusé par GitHub (HTTP %d).', $path, $commit, $status));
    }

    public static function attEmpty(string $path, string $commit): self
    {
        return new self(sprintf('%s est vide dans ATT au commit %s.', $path, $commit));
    }
}
