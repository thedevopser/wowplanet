<?php

declare(strict_types=1);

namespace App\Infrastructure\Expansion;

use App\Infrastructure\Reference\Exceptions\MalformedSourceException;
use App\Infrastructure\Reference\Exceptions\MissingColumnException;

/**
 * The identifiers a DB2 table of a client holds, read from its CSV export.
 */
final class ClientTableIdentifiers
{
    private const string COLUMN = 'ID';

    /**
     * @return array<int, true>
     */
    public static function read(string $table, string $csv): array
    {
        $lines = explode("\n", rtrim($csv));
        $header = str_getcsv(array_shift($lines), escape: '');
        $position = array_search(self::COLUMN, $header, true);

        if ($position === false) {
            throw MissingColumnException::for($table, self::COLUMN);
        }

        $identifiers = [];

        foreach ($lines as $line) {
            $identifier = str_getcsv($line, escape: '')[$position] ?? '';

            if (! ctype_digit($identifier)) {
                throw MalformedSourceException::identifier($table, $identifier);
            }

            $identifiers[(int) $identifier] = true;
        }

        if ($identifiers === []) {
            throw MalformedSourceException::withoutRows($table);
        }

        return $identifiers;
    }
}
