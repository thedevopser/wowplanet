<?php

declare(strict_types=1);

namespace App\Infrastructure\Expansion;

/**
 * Rebuilds the whole evidence from the sources pinned in the manifest.
 */
final readonly class CatalogueEvidenceBuilder
{
    public function __construct(
        private BlizzardEvidenceBuilder $blizzardEvidenceBuilder,
        private AttEvidenceBuilder $attEvidenceBuilder,
    ) {}

    public function build(ClientManifest $clientManifest): CatalogueEvidence
    {
        return new CatalogueEvidence(
            $this->blizzardEvidenceBuilder->dates($clientManifest),
            $this->blizzardEvidenceBuilder->recipeTiers($clientManifest),
            $this->attEvidenceBuilder->build($clientManifest),
        );
    }
}
