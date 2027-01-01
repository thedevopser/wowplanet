<?php

declare(strict_types=1);

namespace App\Infrastructure\Expansion;

use App\Domain\ValueObjects\AttEvidence;
use InvalidArgumentException;

/**
 * The format of an `att/{type}.csv` file.
 */
final readonly class AttEvidenceFile
{
    private const string HEADER = 'id,patch,filing';

    private const string SEPARATOR = '|';

    /**
     * @param  array<int, AttEvidence>  $evidence
     */
    public function render(array $evidence): string
    {
        return new EvidenceLines(self::HEADER)->render(array_map($this->fields(...), $evidence));
    }

    /**
     * @return array<int, AttEvidence>
     */
    public function parse(string $contents, string $path): array
    {
        // Most elements share their patch and their files with others: each pair is built once.
        $known = [];

        return new EvidenceLines(self::HEADER)->parse(
            $contents,
            $path,
            function (string $fields) use (&$known): ?AttEvidence {
                return $known[$fields] ??= $this->parseFields($fields);
            },
        );
    }

    private function parseFields(string $fields): ?AttEvidence
    {
        if (preg_match('/^(\d*),([\w|]+)$/D', $fields, $matches) !== 1) {
            return null;
        }

        try {
            $attEvidence = new AttEvidence($matches[1] === '' ? null : (int) $matches[1], explode(self::SEPARATOR, $matches[2]));
        } catch (InvalidArgumentException) {
            return null;
        }

        return $this->fields($attEvidence) === $fields ? $attEvidence : null;
    }

    private function fields(AttEvidence $attEvidence): string
    {
        return $attEvidence->patch.','.implode(self::SEPARATOR, $attEvidence->filing);
    }
}
