<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Exceptions\IncompleteClientHistoryException;
use App\Infrastructure\Expansion\AttClient;
use App\Infrastructure\Expansion\CatalogueEvidenceBuilder;
use App\Infrastructure\Expansion\Exceptions\InvalidManifestException;
use App\Infrastructure\Expansion\ExpansionEvidenceStore;
use App\Infrastructure\Reference\Exceptions\ReferenceSyncException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Run by hand on the maintainer's machine: it needs the network, and its output is reviewed
 * and committed.
 */
#[Description('Construit les preuves d’extension versionnées depuis les anciens clients de Blizzard et ATT')]
#[Signature('app:expansion-evidence-build')]
class ExpansionEvidenceBuildCommand extends Command
{
    public function handle(ExpansionEvidenceStore $expansionEvidenceStore, CatalogueEvidenceBuilder $catalogueEvidenceBuilder, AttClient $attClient): int
    {
        try {
            $manifest = $expansionEvidenceStore->manifest();
            $evidence = $catalogueEvidenceBuilder->build($manifest);
            $license = $attClient->license($manifest->attCommit);
        } catch (ReferenceSyncException|InvalidManifestException|IncompleteClientHistoryException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $expansionEvidenceStore->write($evidence, $license);

        foreach ($evidence->blizzard as $type => $lines) {
            $this->info(sprintf('%s : %d lignes de Blizzard et %d d’ATT écrites.', $type, count($lines), count($evidence->att[$type])));
        }

        $this->info(sprintf('recipe_tier : %d paliers écrits.', count($evidence->recipeTiers)));

        return self::SUCCESS;
    }
}
