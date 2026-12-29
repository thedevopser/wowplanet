<?php

declare(strict_types=1);

namespace App\Infrastructure\Expansion;

use App\Domain\ValueObjects\BlizzardEvidence;
use App\Infrastructure\Expansion\Exceptions\InvalidManifestException;
use App\Infrastructure\Expansion\Exceptions\UnreadableEvidenceException;
use RuntimeException;

/**
 * The versioned evidence files of `database/data/expansion-evidence`.
 */
final readonly class ExpansionEvidenceStore
{
    private const string MANIFEST = 'manifest.json';

    private const string BLIZZARD_QUESTS = 'blizzard/quest.csv';

    public function __construct(private ?string $directory = null) {}

    public function manifest(): ClientManifest
    {
        $path = $this->absolute(self::MANIFEST);

        if (! is_file($path)) {
            throw InvalidManifestException::because('missing');
        }

        return ClientManifest::fromJson((string) file_get_contents($path));
    }

    /**
     * The contents parsed are the very ones the fingerprint covers: each file is read once.
     */
    public function load(): LoadedEvidence
    {
        $files = [self::BLIZZARD_QUESTS => $this->contents(self::BLIZZARD_QUESTS)];

        return new LoadedEvidence(
            new BlizzardEvidenceFile()->parse($files[self::BLIZZARD_QUESTS], $this->displayed(self::BLIZZARD_QUESTS)),
            EvidenceFingerprint::of($files),
        );
    }

    /**
     * The file is replaced in one go: a write that fails leaves the previous evidence whole.
     *
     * @param  array<int, BlizzardEvidence>  $evidence
     */
    public function writeQuests(array $evidence): void
    {
        $path = $this->absolute(self::BLIZZARD_QUESTS);
        $draft = $path.'.tmp';
        $contents = new BlizzardEvidenceFile()->render($evidence);

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0o755, true);
        }

        if (file_put_contents($draft, $contents) !== strlen($contents) || ! rename($draft, $path)) {
            throw new RuntimeException(sprintf('The evidence file %s could not be written.', $path));
        }
    }

    private function contents(string $file): string
    {
        $path = $this->absolute($file);
        $contents = is_file($path) && is_readable($path) ? file_get_contents($path) : false;

        if ($contents === false) {
            throw UnreadableEvidenceException::missing($this->displayed($file));
        }

        return $contents;
    }

    private function absolute(string $file): string
    {
        return ($this->directory ?? database_path('data/expansion-evidence')).'/'.$file;
    }

    private function displayed(string $file): string
    {
        return str_replace(base_path().'/', '', $this->absolute($file));
    }
}
