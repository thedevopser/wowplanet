<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Application\Import\CurrentImport;
use App\Infrastructure\Expansion\Exceptions\UnreadableEvidenceException;
use App\Infrastructure\Expansion\ExpansionEvidenceStore;
use App\Infrastructure\Expansion\LoadedEvidence;
use App\Models\ExpansionReclassification;
use App\Models\ExpansionReport;

/**
 * What a reclassification requires before it writes: no import, readable evidence, and a last
 * report made from that very evidence. Undoing it only requires that no import runs, and that it
 * is the last one, still in force. The page announces a refusal by the same checks.
 */
final readonly class ReclassificationGate
{
    public function __construct(
        private CurrentImport $currentImport,
        private ExpansionEvidenceStore $expansionEvidenceStore,
    ) {}

    public function isImportRunning(): bool
    {
        return $this->currentImport->jobId() !== null;
    }

    public function refuseDuringImport(): void
    {
        if ($this->isImportRunning()) {
            throw ReclassificationRefusedException::importRunning();
        }
    }

    public function undoable(int $id): ExpansionReclassification
    {
        $latest = ExpansionReclassification::query()->latest('id')->first();

        return $latest instanceof ExpansionReclassification && $latest->id === $id && $latest->undone_at === null
            ? $latest
            : throw ReclassificationRefusedException::notUndoable();
    }

    public function evidence(): LoadedEvidence
    {
        try {
            return $this->expansionEvidenceStore->load();
        } catch (UnreadableEvidenceException $unreadableEvidenceException) {
            throw ReclassificationRefusedException::unreadable($unreadableEvidenceException);
        }
    }

    public function reportOn(LoadedEvidence $loadedEvidence): ExpansionReport
    {
        $report = ExpansionReport::query()->latest('id')->first();

        if (! $report instanceof ExpansionReport) {
            throw ReclassificationRefusedException::reportMissing();
        }

        return $report->evidence_fingerprint === $loadedEvidence->fingerprint
            ? $report
            : throw ReclassificationRefusedException::reportOutdated();
    }
}
