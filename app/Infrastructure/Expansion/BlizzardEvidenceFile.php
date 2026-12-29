<?php

declare(strict_types=1);

namespace App\Infrastructure\Expansion;

use App\Domain\ValueObjects\BlizzardEvidence;
use App\Domain\ValueObjects\ClientVersion;
use App\Domain\ValueObjects\EvidenceMethod;
use App\Infrastructure\Expansion\Exceptions\UnreadableEvidenceException;
use InvalidArgumentException;

/**
 * The format of a `blizzard/{type}.csv` file: one line per element, sorted by identifier. No
 * field ever needs quoting, so a line reads and compares as plain text.
 */
final readonly class BlizzardEvidenceFile
{
    private const string HEADER = 'id,expansion,method,version';

    private const int FIELDS_AFTER_IDENTIFIER = 3;

    private const int FIRST_DATA_LINE = 2;

    /**
     * @param  array<int, BlizzardEvidence>  $evidence
     */
    public function render(array $evidence): string
    {
        ksort($evidence);
        $lines = [self::HEADER];

        foreach ($evidence as $identifier => $blizzardEvidence) {
            $lines[] = $identifier.','.$this->fields($blizzardEvidence);
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * @return array<int, BlizzardEvidence>
     */
    public function parse(string $contents, string $path): array
    {
        if ($contents === '') {
            throw UnreadableEvidenceException::empty($path);
        }

        if (! str_ends_with($contents, "\n")) {
            throw UnreadableEvidenceException::truncated($path);
        }

        $lines = explode("\n", substr($contents, 0, -1));

        if (array_shift($lines) !== self::HEADER) {
            throw UnreadableEvidenceException::header($path);
        }

        if ($lines === []) {
            throw UnreadableEvidenceException::empty($path);
        }

        return $this->parseLines($lines, $path);
    }

    /**
     * @param  list<string>  $lines
     * @return array<int, BlizzardEvidence>
     */
    private function parseLines(array $lines, string $path): array
    {
        $evidence = [];
        $previous = 0;

        foreach ($lines as $index => $line) {
            $fields = explode(',', $line, 2);
            $identifier = ctype_digit($fields[0]) ? (int) $fields[0] : 0;
            $blizzardEvidence = $this->parseFields($fields[1] ?? '');

            if ($identifier <= $previous || ! $blizzardEvidence instanceof BlizzardEvidence) {
                throw UnreadableEvidenceException::line($path, $index + self::FIRST_DATA_LINE);
            }

            $evidence[$identifier] = $blizzardEvidence;
            $previous = $identifier;
        }

        return $evidence;
    }

    /**
     * The evidence is rebuilt from its method and its version, then written again: any field
     * that disagrees with them, the expansion included, makes the line invalid.
     */
    private function parseFields(string $fields): ?BlizzardEvidence
    {
        $columns = explode(',', $fields);

        if (count($columns) !== self::FIELDS_AFTER_IDENTIFIER) {
            return null;
        }

        [, $method, $version] = $columns;

        try {
            $clientVersion = new ClientVersion($version);
        } catch (InvalidArgumentException) {
            return null;
        }

        $blizzardEvidence = match (EvidenceMethod::tryFrom($method)) {
            EvidenceMethod::Client => BlizzardEvidence::firstClient($clientVersion),
            EvidenceMethod::Undecided => BlizzardEvidence::undecided($clientVersion),
            null => null,
        };

        return $blizzardEvidence instanceof BlizzardEvidence && $this->fields($blizzardEvidence) === $fields
            ? $blizzardEvidence
            : null;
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
