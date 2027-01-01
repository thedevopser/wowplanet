<?php

declare(strict_types=1);

namespace App\Infrastructure\Expansion;

use App\Infrastructure\Reference\Exceptions\MalformedSourceException;
use App\Infrastructure\Reference\Exceptions\MissingColumnException;
use Generator;
use RuntimeException;

/**
 * A DB2 table of a client, read from its CSV export. The columns are found by their name: their
 * order changes from one client to the next.
 */
final readonly class ClientTable
{
    private const string IDENTIFIER = 'ID';

    public function __construct(
        private string $name,
        private string $csv,
    ) {}

    /**
     * @return array<int, true>
     */
    public function identifiers(string $column = self::IDENTIFIER): array
    {
        $identifiers = [];

        foreach ($this->rows([$column]) as [$identifier]) {
            $identifiers[$this->identifier($identifier)] = true;
        }

        return $identifiers;
    }

    /**
     * @return array<int, int>
     */
    public function integers(string $column): array
    {
        $integers = [];

        foreach ($this->rows([self::IDENTIFIER, $column]) as [$identifier, $value]) {
            $integers[$this->identifier($identifier)] = $this->integer($value);
        }

        return $integers;
    }

    /**
     * @return array<int, string>
     */
    public function texts(string $column): array
    {
        $texts = [];

        foreach ($this->rows([self::IDENTIFIER, $column]) as [$identifier, $value]) {
            $texts[$this->identifier($identifier)] = $value;
        }

        return $texts;
    }

    /**
     * The identifiers of a column, grouped by those of another one.
     *
     * @return array<int, list<int>>
     */
    public function groups(string $by, string $column): array
    {
        $groups = [];

        foreach ($this->rows([$by, $column]) as [$group, $value]) {
            $groups[$this->identifier($group)][] = $this->identifier($value);
        }

        return $groups;
    }

    /**
     * @param  non-empty-list<string>  $columns
     * @return Generator<int, list<string>>
     */
    private function rows(array $columns): Generator
    {
        $stream = $this->stream();
        $positions = $this->positions($columns, $this->line($stream));
        $line = $this->line($stream);

        if ($line === []) {
            throw MalformedSourceException::withoutRows($this->name);
        }

        while ($line !== []) {
            yield array_map(static fn (int $position): string => $line[$position] ?? '', $positions);

            $line = $this->line($stream);
        }
    }

    /**
     * A text of the game may hold a line break: the file is read field by field, not split into
     * lines.
     *
     * @return resource
     */
    private function stream()
    {
        $stream = fopen('php://temp', 'r+b');

        if ($stream === false) {
            throw new RuntimeException(sprintf('The table %s could not be buffered.', $this->name));
        }

        fwrite($stream, rtrim($this->csv));
        rewind($stream);

        return $stream;
    }

    /**
     * @param  resource  $stream
     * @return list<string>
     */
    private function line($stream): array
    {
        $line = fgetcsv($stream, escape: '');

        return $line === false ? [] : array_map(strval(...), $line);
    }

    /**
     * @param  non-empty-list<string>  $columns
     * @param  list<string>  $header
     * @return non-empty-list<int>
     */
    private function positions(array $columns, array $header): array
    {
        return array_map(function (string $column) use ($header): int {
            $position = array_search($column, $header, true);

            return $position === false ? throw MissingColumnException::for($this->name, $column) : $position;
        }, $columns);
    }

    private function identifier(string $value): int
    {
        return ctype_digit($value) ? (int) $value : throw MalformedSourceException::identifier($this->name, $value);
    }

    private function integer(string $value): int
    {
        return preg_match('/^-?\d+$/D', $value) === 1 ? (int) $value : throw MalformedSourceException::number($this->name, $value);
    }
}
