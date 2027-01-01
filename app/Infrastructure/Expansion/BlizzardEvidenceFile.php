<?php

declare(strict_types=1);

namespace App\Infrastructure\Expansion;

use App\Domain\ValueObjects\BlizzardEvidence;
use App\Domain\ValueObjects\ClientVersion;
use App\Domain\ValueObjects\EvidenceMethod;
use App\Domain\ValueObjects\ExpansionId;
use InvalidArgumentException;

/**
 * The format of a `blizzard/{type}.csv` file.
 */
final readonly class BlizzardEvidenceFile
{
    private const string HEADER = 'id,expansion,method,version';

    private const int FIELDS_AFTER_IDENTIFIER = 3;

    /**
     * @param  array<int, BlizzardEvidence>  $evidence
     */
    public function render(array $evidence): string
    {
        return new EvidenceLines(self::HEADER)->render(array_map($this->fields(...), $evidence));
    }

    /**
     * @return array<int, BlizzardEvidence>
     */
    public function parse(string $contents, string $path): array
    {
        // The files hold some 170,000 lines for a few dozen distinct proofs: each is built once.
        $known = [];

        return new EvidenceLines(self::HEADER)->parse(
            $contents,
            $path,
            function (string $fields) use (&$known): ?BlizzardEvidence {
                return $known[$fields] ??= $this->parseFields($fields);
            },
        );
    }

    /**
     * The evidence is rebuilt from its fields, then written again: any field that disagrees with
     * the others, the expansion included, makes the line invalid.
     */
    private function parseFields(string $fields): ?BlizzardEvidence
    {
        $columns = explode(',', $fields);

        if (count($columns) !== self::FIELDS_AFTER_IDENTIFIER) {
            return null;
        }

        try {
            $blizzardEvidence = $this->evidence(...$columns);
        } catch (InvalidArgumentException) {
            return null;
        }

        return $blizzardEvidence instanceof BlizzardEvidence && $this->fields($blizzardEvidence) === $fields
            ? $blizzardEvidence
            : null;
    }

    private function evidence(string $expansion, string $method, string $version): ?BlizzardEvidence
    {
        $evidenceMethod = EvidenceMethod::tryFrom($method);
        $clientVersion = new ClientVersion($version);

        return match ($evidenceMethod) {
            EvidenceMethod::Client, EvidenceMethod::Spell, EvidenceMethod::Item => BlizzardEvidence::firstClient($clientVersion, $evidenceMethod),
            EvidenceMethod::ItemExpansion, EvidenceMethod::Category => BlizzardEvidence::declared($clientVersion, $evidenceMethod, new ExpansionId((int) $expansion)),
            EvidenceMethod::SilentCategory => BlizzardEvidence::silentCategory($clientVersion),
            EvidenceMethod::Undecided => BlizzardEvidence::undecided($clientVersion),
            null => null,
        };
    }

    private function fields(BlizzardEvidence $blizzardEvidence): string
    {
        return implode(',', [
            $blizzardEvidence->expansion->value ?? '',
            $blizzardEvidence->method->value,
            $blizzardEvidence->version->value,
        ]);
    }
}
