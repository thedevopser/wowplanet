<?php

declare(strict_types=1);

namespace App\Infrastructure\Expansion;

use App\Domain\ValueObjects\AttEvidence;
use App\Domain\ValueObjects\BlizzardEvidence;
use App\Domain\ValueObjects\ClassifiedType;
use App\Infrastructure\Expansion\Exceptions\InvalidManifestException;
use App\Infrastructure\Expansion\Exceptions\UnreadableEvidenceException;
use RuntimeException;

/**
 * The versioned evidence files of `database/data/expansion-evidence`.
 */
final readonly class ExpansionEvidenceStore
{
    private const string MANIFEST = 'manifest.json';

    private const string BLIZZARD = 'blizzard/%s.csv';

    private const string ATT = 'att/%s.csv';

    private const string ATT_LICENSE = 'att/LICENSE';

    private const string RECIPE_TIERS = 'blizzard/recipe_tier.csv';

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
        $files = [];

        foreach ($this->files() as $file) {
            $files[$file] = $this->contents($file);
        }

        return new LoadedEvidence(
            new CatalogueEvidence(
                $this->parseBlizzard($files),
                new RecipeTierFile()->parse($files[self::RECIPE_TIERS], $this->displayed(self::RECIPE_TIERS)),
                $this->parseAtt($files),
            ),
            EvidenceFingerprint::of($files),
        );
    }

    /**
     * Every file is drafted before the first one is replaced: a write that fails leaves the
     * previous evidence whole.
     */
    public function write(CatalogueEvidence $catalogueEvidence, string $attLicense): void
    {
        $files = [
            self::RECIPE_TIERS => new RecipeTierFile()->render($catalogueEvidence->recipeTiers),
            self::ATT_LICENSE => $attLicense,
        ];

        foreach ($catalogueEvidence->blizzard as $type => $evidence) {
            $files[sprintf(self::BLIZZARD, $type)] = new BlizzardEvidenceFile()->render($evidence);
        }

        foreach ($catalogueEvidence->att as $type => $evidence) {
            $files[sprintf(self::ATT, $type)] = new AttEvidenceFile()->render($evidence);
        }

        $drafts = [];

        foreach ($files as $file => $contents) {
            $drafts[$this->absolute($file)] = $this->draft($this->absolute($file), $contents);
        }

        foreach ($drafts as $path => $draft) {
            if (! rename($draft, $path)) {
                throw new RuntimeException(sprintf('The evidence file %s could not be written.', $path));
            }
        }
    }

    private function draft(string $path, string $contents): string
    {
        $draft = $path.'.tmp';

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0o755, true);
        }

        if (file_put_contents($draft, $contents) !== strlen($contents)) {
            throw new RuntimeException(sprintf('The evidence file %s could not be written.', $path));
        }

        return $draft;
    }

    /**
     * @param  array<string, string>  $files
     * @return array<value-of<ClassifiedType>, array<int, BlizzardEvidence>>
     */
    private function parseBlizzard(array $files): array
    {
        $evidence = [];

        foreach (ClassifiedType::cases() as $type) {
            $file = $this->blizzardFile($type);
            $evidence[$type->value] = new BlizzardEvidenceFile()->parse($files[$file], $this->displayed($file));
        }

        return $evidence;
    }

    /**
     * @param  array<string, string>  $files
     * @return array<value-of<ClassifiedType>, array<int, AttEvidence>>
     */
    private function parseAtt(array $files): array
    {
        $evidence = [];

        foreach (ClassifiedType::cases() as $type) {
            $file = $this->attFile($type);
            $evidence[$type->value] = new AttEvidenceFile()->parse($files[$file], $this->displayed($file));
        }

        return $evidence;
    }

    /**
     * @return list<string>
     */
    private function files(): array
    {
        return [
            ...array_map($this->blizzardFile(...), ClassifiedType::cases()),
            self::RECIPE_TIERS,
            ...array_map($this->attFile(...), ClassifiedType::cases()),
        ];
    }

    private function attFile(ClassifiedType $classifiedType): string
    {
        return sprintf(self::ATT, $classifiedType->value);
    }

    private function blizzardFile(ClassifiedType $classifiedType): string
    {
        return sprintf(self::BLIZZARD, $classifiedType->value);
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
