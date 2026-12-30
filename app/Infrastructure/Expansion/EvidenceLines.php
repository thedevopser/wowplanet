<?php

declare(strict_types=1);

namespace App\Infrastructure\Expansion;

use App\Infrastructure\Expansion\Exceptions\UnreadableEvidenceException;
use Closure;

/**
 * What every evidence file has in common: a header, then one line per element, sorted by
 * identifier. No field ever needs quoting, so a line reads and compares as plain text.
 */
final readonly class EvidenceLines
{
    private const int FIRST_DATA_LINE = 2;

    public function __construct(private string $header) {}

    /**
     * @param  array<int, string>  $fields  What follows the identifier, by identifier
     */
    public function render(array $fields): string
    {
        ksort($fields);
        $lines = [$this->header];

        foreach ($fields as $identifier => $line) {
            $lines[] = $identifier.','.$line;
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * @template TValue of object
     *
     * @param  Closure(string): ?TValue  $parseFields  Null for fields that break the format
     * @return array<int, TValue>
     */
    public function parse(string $contents, string $path, Closure $parseFields): array
    {
        $values = [];
        $previous = 0;

        foreach ($this->lines($contents, $path) as $index => $line) {
            $fields = explode(',', $line, 2);
            $identifier = ctype_digit($fields[0]) ? (int) $fields[0] : 0;
            $value = $parseFields($fields[1] ?? '');

            if ($identifier <= $previous || $value === null) {
                throw UnreadableEvidenceException::line($path, $index + self::FIRST_DATA_LINE);
            }

            $values[$identifier] = $value;
            $previous = $identifier;
        }

        return $values;
    }

    /**
     * @return non-empty-list<string>
     */
    private function lines(string $contents, string $path): array
    {
        if ($contents === '') {
            throw UnreadableEvidenceException::empty($path);
        }

        if (! str_ends_with($contents, "\n")) {
            throw UnreadableEvidenceException::truncated($path);
        }

        $lines = explode("\n", substr($contents, 0, -1));

        if (array_shift($lines) !== $this->header) {
            throw UnreadableEvidenceException::header($path);
        }

        return $lines === [] ? throw UnreadableEvidenceException::empty($path) : $lines;
    }
}
