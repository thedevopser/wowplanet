<?php

declare(strict_types=1);

namespace App\Models\Casts;

use App\Application\Player\AccountRoster;
use App\Application\Player\RosterCharacter;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use UnexpectedValueException;

/**
 * The jsonb column is decoded here and nowhere else: a malformed entry is a broken roster,
 * not a character with empty fields.
 *
 * @implements CastsAttributes<AccountRoster, AccountRoster>
 */
final class AccountRosterCast implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): AccountRoster
    {
        $decoded = json_decode(is_string($value) ? $value : '[]', true);

        throw_if(! is_array($decoded) || ! array_is_list($decoded), UnexpectedValueException::class, 'The stored roster is not a list.');

        return new AccountRoster(array_map($this->character(...), $decoded));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): string
    {
        throw_unless($value instanceof AccountRoster, InvalidArgumentException::class, 'Only an account roster can be stored.');

        return json_encode($value->toStored(), JSON_THROW_ON_ERROR);
    }

    private function character(mixed $entry): RosterCharacter
    {
        throw_unless(is_array($entry), UnexpectedValueException::class, 'A stored roster entry is not an object.');

        return new RosterCharacter(
            id: $this->integer($entry, 'id'),
            name: $this->text($entry, 'name'),
            realm: $this->text($entry, 'realm'),
            realmSlug: $this->text($entry, 'realmSlug'),
            level: $this->integer($entry, 'level'),
            classId: $this->integer($entry, 'classId'),
            raceId: $this->integer($entry, 'raceId'),
            faction: $this->text($entry, 'faction'),
        );
    }

    /**
     * @param  array<array-key, mixed>  $entry
     */
    private function integer(array $entry, string $field): int
    {
        $value = $entry[$field] ?? null;

        if (! is_int($value)) {
            throw new UnexpectedValueException(sprintf('A stored roster entry has no integer "%s".', $field));
        }

        return $value;
    }

    /**
     * @param  array<array-key, mixed>  $entry
     */
    private function text(array $entry, string $field): string
    {
        $value = $entry[$field] ?? null;

        if (! is_string($value)) {
            throw new UnexpectedValueException(sprintf('A stored roster entry has no string "%s".', $field));
        }

        return $value;
    }
}
