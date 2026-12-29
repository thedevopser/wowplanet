<?php

declare(strict_types=1);

namespace App\Infrastructure\Expansion;

/**
 * The one fingerprint of a set of evidence files: it ties a report to the exact evidence it
 * was computed from.
 */
final class EvidenceFingerprint
{
    /**
     * @param  array<string, string>  $files  Contents by path, relative to the evidence directory
     */
    public static function of(array $files): string
    {
        ksort($files, SORT_STRING);

        return hash('sha256', implode('', $files));
    }
}
