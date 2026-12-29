<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Exceptions\IncompleteClientHistoryException;
use App\Infrastructure\Expansion\Exceptions\InvalidManifestException;
use App\Infrastructure\Expansion\ExpansionEvidenceStore;
use App\Infrastructure\Expansion\QuestEvidenceBuilder;
use App\Infrastructure\Reference\Exceptions\ReferenceSyncException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Run by hand on the maintainer's machine: it needs the network, and its output is reviewed
 * and committed.
 */
#[Description('Construit les preuves d’extension versionnées depuis les anciens clients de Blizzard')]
#[Signature('app:expansion-evidence-build')]
class ExpansionEvidenceBuildCommand extends Command
{
    public function handle(ExpansionEvidenceStore $expansionEvidenceStore, QuestEvidenceBuilder $questEvidenceBuilder): int
    {
        try {
            $evidence = $questEvidenceBuilder->build($expansionEvidenceStore->manifest());
        } catch (ReferenceSyncException|InvalidManifestException|IncompleteClientHistoryException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $expansionEvidenceStore->writeQuests($evidence);
        $this->info(sprintf('Quêtes : %d lignes de preuves écrites.', count($evidence)));

        return self::SUCCESS;
    }
}
