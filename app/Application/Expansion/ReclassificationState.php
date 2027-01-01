<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Models\ExpansionReclassification;

/**
 * What the panel shows of the reclassification: the refusal to expect and the last one applied.
 * It only announces: the checks made again while the catalogue is locked decide.
 *
 * @phpstan-type Refusal array{reason: string, file: string|null}
 * @phpstan-type LatestReclassification array{id: int, createdAt: string, elements: int, undoneAt: string|null}
 * @phpstan-type Reclassification array{refusal: Refusal|null, importRunning: bool, latest: LatestReclassification|null, canUndo: bool}
 */
final readonly class ReclassificationState
{
    public function __construct(private ReclassificationGate $reclassificationGate) {}

    /**
     * @return Reclassification
     */
    public function read(): array
    {
        $latest = ExpansionReclassification::query()->latest('id')->first();

        return [
            'refusal' => $this->refusal(),
            'importRunning' => $this->reclassificationGate->isImportRunning(),
            'latest' => $latest instanceof ExpansionReclassification ? [
                'id' => $latest->id,
                'createdAt' => $latest->created_at->toIso8601String(),
                'elements' => $latest->elements,
                'undoneAt' => $latest->undone_at?->toIso8601String(),
            ] : null,
            'canUndo' => $latest instanceof ExpansionReclassification && $latest->undone_at === null,
        ];
    }

    /**
     * @return Refusal|null
     */
    private function refusal(): ?array
    {
        try {
            $this->reclassificationGate->refuseDuringImport();
            $this->reclassificationGate->reportOn($this->reclassificationGate->evidence());
        } catch (ReclassificationRefusedException $reclassificationRefusedException) {
            return ['reason' => $reclassificationRefusedException->refusal->value, 'file' => $reclassificationRefusedException->path];
        }

        return null;
    }
}
