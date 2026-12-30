<?php

declare(strict_types=1);

namespace App\Infrastructure\Expansion;

use App\Domain\ValueObjects\AttEvidence;
use App\Infrastructure\Reference\Exceptions\MalformedSourceException;
use InvalidArgumentException;

/**
 * A file of the compiled ATT database: nested calls such as `h(-12,{awp=30002,g={ach(973)}})`,
 * where `awp` is the patch that added an element. An element without one takes the patch of its
 * nearest parent. Only the identifiers and the patches are read, never the texts.
 */
final readonly class AttCategory
{
    private const string ALIASES = '/^local ([\w,]+)=((?:_\.\w+,)*_\.\w+);$/m';

    private const string TOKENS = '/"(?:[^"\\\\]++|\\\\.)*+"|\b(\w++)\((\d++)|\bawp=(\d++)|[()]/s';

    public function __construct(
        private string $name,
        private string $lua,
    ) {}

    /**
     * @return array<value-of<AttConstructor>, array<int, AttEvidence>>
     */
    public function elements(): array
    {
        $aliases = $this->aliases();
        $elements = [];

        foreach ($this->calls() as [$alias, $identifier, $patch]) {
            $constructor = $aliases[$alias] ?? null;

            if ($constructor === null) {
                continue;
            }

            $known = $elements[$constructor->value][$identifier] ?? null;
            $evidence = $this->evidence($patch);
            $elements[$constructor->value][$identifier] = $known?->mergedWith($evidence) ?? $evidence;
        }

        return $elements;
    }

    /**
     * Each file names the functions it uses: the same name is not promised to mean the same
     * thing in the next one.
     *
     * @return array<string, AttConstructor>
     */
    private function aliases(): array
    {
        if (preg_match(self::ALIASES, $this->lua, $matches) !== 1) {
            throw MalformedSourceException::attCategory($this->name, 'no function is declared');
        }

        $names = explode(',', $matches[1]);
        $functions = explode(',', str_replace('_.', '', $matches[2]));

        if (count($names) !== count($functions)) {
            throw MalformedSourceException::attCategory($this->name, 'the names do not match the functions');
        }

        return array_filter(array_map(AttConstructor::tryFrom(...), array_combine($names, $functions)));
    }

    /**
     * Every call that starts with an identifier, once closed: its patch may come after it opens.
     *
     * @return iterable<int, array{string, int, int|null}>
     */
    private function calls(): iterable
    {
        $open = [];
        $patch = null;

        foreach ($this->tokens() as $token) {
            if (isset($token[3])) {
                $patch = (int) $token[3];

                continue;
            }

            if ($token[0] !== ')') {
                $open[] = [$token[1] ?? '', (int) ($token[2] ?? 0), $patch];

                continue;
            }

            $call = array_pop($open) ?? throw MalformedSourceException::attCategory($this->name, 'a call is closed twice');

            yield [$call[0], $call[1], $patch];

            $patch = $call[2];
        }

        if ($open !== []) {
            throw MalformedSourceException::attCategory($this->name, 'the file is cut');
        }
    }

    /**
     * The tokens are read one at a time: the largest file holds more than a million of them.
     *
     * @return iterable<int, array<int, string>>
     */
    private function tokens(): iterable
    {
        $offset = 0;

        while (preg_match(self::TOKENS, $this->lua, $matches, PREG_OFFSET_CAPTURE, $offset) === 1) {
            [$text, $position] = $matches[0];
            $offset = $position + strlen($text);

            if ($text[0] !== '"') {
                yield array_filter(array_column($matches, 0), static fn (string $group): bool => $group !== '');
            }
        }

        if (preg_last_error() !== PREG_NO_ERROR) {
            throw MalformedSourceException::attCategory($this->name, preg_last_error_msg());
        }
    }

    private function evidence(?int $patch): AttEvidence
    {
        try {
            return new AttEvidence($patch, [$this->name]);
        } catch (InvalidArgumentException $invalidArgumentException) {
            throw MalformedSourceException::attCategory($this->name, $invalidArgumentException->getMessage());
        }
    }
}
