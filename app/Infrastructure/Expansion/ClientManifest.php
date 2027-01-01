<?php

declare(strict_types=1);

namespace App\Infrastructure\Expansion;

use App\Domain\ValueObjects\ClientVersion;
use App\Infrastructure\Expansion\Exceptions\InvalidManifestException;
use InvalidArgumentException;

/**
 * The client versions and the commit of ATT the evidence is built from, pinned by hand in `manifest.json`.
 */
final readonly class ClientManifest
{
    private const string COMMIT = '/^[0-9a-f]{40}$/D';

    /**
     * @param  non-empty-list<ClientVersion>  $retail
     * @param  non-empty-list<ClientVersion>  $classic
     */
    private function __construct(
        public array $retail,
        public array $classic,
        public string $attCommit,
    ) {}

    public static function fromJson(string $json): self
    {
        return new self(self::versions($json, 'retail'), self::versions($json, 'classic'), self::commit($json));
    }

    public function latestRetail(): ClientVersion
    {
        return array_reduce(
            $this->retail,
            static fn (ClientVersion $latest, ClientVersion $candidate): ClientVersion => $candidate->compareTo($latest) > 0 ? $candidate : $latest,
            $this->retail[0],
        );
    }

    /**
     * Only a whole commit names the same files for ever: a branch or a tag may move.
     */
    private static function commit(string $json): string
    {
        $manifest = json_decode($json, true);
        $commit = is_array($manifest) ? ($manifest['att'] ?? null) : null;

        return is_string($commit) && preg_match(self::COMMIT, $commit) === 1
            ? $commit
            : throw InvalidManifestException::because('no commit of ATT');
    }

    /**
     * @return non-empty-list<ClientVersion>
     */
    private static function versions(string $json, string $family): array
    {
        $manifest = json_decode($json, true);
        $listed = is_array($manifest) ? ($manifest[$family] ?? null) : null;

        if (! is_array($listed) || $listed === []) {
            throw InvalidManifestException::because(sprintf('no list of %s clients', $family));
        }

        $versions = [];

        foreach ($listed as $version) {
            if (! is_string($version)) {
                throw InvalidManifestException::because(sprintf('a %s version is not a text', $family));
            }

            $versions[] = self::version($version);
        }

        return $versions;
    }

    private static function version(string $version): ClientVersion
    {
        try {
            return new ClientVersion($version);
        } catch (InvalidArgumentException $invalidArgumentException) {
            throw InvalidManifestException::because($invalidArgumentException->getMessage(), $invalidArgumentException);
        }
    }
}
