<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Application\Services\DatabaseQueryService;
use App\Application\Services\DatabaseSeoService;
use App\Domain\ValueObjects\ClassifiedType;
use App\Infrastructure\Expansion\CatalogueEvidence;
use App\Infrastructure\Expansion\LoadedEvidence;
use App\Infrastructure\Logging\AdminAudit;
use App\Models\ExpansionReclassification;
use Illuminate\Support\Facades\DB;

/**
 * Gives the active quests, achievements and recipes the expansion the report proposes, and its
 * origin. It all happens in one transaction, with the evidence whose fingerprint was checked.
 *
 * @phpstan-import-type ElementState from ReclassifiedCatalogue
 */
final readonly class ExpansionReclassifier
{
    public function __construct(
        private ReclassificationGate $reclassificationGate,
        private ReclassifiedCatalogue $reclassifiedCatalogue,
        private ElementClassifier $elementClassifier,
        private AdminAudit $adminAudit,
        private DatabaseQueryService $databaseQueryService,
        private DatabaseSeoService $databaseSeoService,
    ) {}

    /**
     * @return ExpansionReclassification|null Null when every element already is as the rule wants it
     *
     * @throws ReclassificationRefusedException
     */
    public function apply(string $actor): ?ExpansionReclassification
    {
        $this->reclassificationGate->refuseDuringImport();
        $loadedEvidence = $this->reclassificationGate->evidence();
        $reclassification = DB::transaction(fn (): ?ExpansionReclassification => $this->write($loadedEvidence));

        $this->adminAudit->record('Expansion reclassification applied from the admin panel', $actor, [
            'reclassificationId' => $reclassification?->id,
            'elements' => $reclassification->elements ?? 0,
            'fingerprint' => $loadedEvidence->fingerprint,
        ]);

        if ($reclassification instanceof ExpansionReclassification) {
            $this->databaseQueryService->forgetSidebar();
            $this->databaseSeoService->forgetSitemap();
        }

        return $reclassification;
    }

    private function write(LoadedEvidence $loadedEvidence): ?ExpansionReclassification
    {
        $this->reclassifiedCatalogue->lock();
        $this->reclassificationGate->refuseDuringImport();
        $report = $this->reclassificationGate->reportOn($loadedEvidence);
        $active = $this->reclassifiedCatalogue->activeCounts();
        $changes = $this->changes($loadedEvidence->evidence);
        $elements = array_sum(array_map(count(...), $changes));

        if ($elements === 0) {
            return null;
        }

        $reclassification = ExpansionReclassification::query()->create([
            'report_id' => $report->id,
            'evidence_fingerprint' => $loadedEvidence->fingerprint,
            'elements' => $elements,
        ]);

        $this->reclassifiedCatalogue->forgetRestorePoint();

        foreach ($changes as $type => $states) {
            $this->reclassifiedCatalogue->write($reclassification, ClassifiedType::from($type), $states);
        }

        $this->refuseLoss($active);

        return $reclassification;
    }

    /**
     * @return array<string, list<ElementState>>
     */
    private function changes(CatalogueEvidence $catalogueEvidence): array
    {
        $changes = [];

        foreach ($this->reclassifiedCatalogue->types() as $classifiedType) {
            $changes[$classifiedType->value] = $this->changesOf($classifiedType, $catalogueEvidence);
        }

        return $changes;
    }

    /**
     * @return list<ElementState>
     */
    private function changesOf(ClassifiedType $classifiedType, CatalogueEvidence $catalogueEvidence): array
    {
        $changes = [];

        foreach ($this->reclassifiedCatalogue->activeStates($classifiedType) as $current) {
            $classification = $this->elementClassifier->classify($classifiedType, $current['id'], $catalogueEvidence);
            $fresh = ['id' => $current['id'], 'expansion_id' => $classification->verdict->expansion->value, ...$classification->origin->columns()];

            if ($fresh !== $current) {
                $changes[] = $fresh;
            }
        }

        return $changes;
    }

    /**
     * @param  array<string, int>  $before
     */
    private function refuseLoss(array $before): void
    {
        $after = $this->reclassifiedCatalogue->activeCounts();

        if ($after !== $before) {
            throw ActiveCatalogueChangedException::between($before, $after);
        }
    }
}
