<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Models\ExpansionReclassification;
use App\Models\ExpansionReport;
use Illuminate\Database\Eloquent\Builder;

/**
 * What the panel shows of the reclassification: the refusal to expect and the last one applied.
 * It only announces: the checks made again while the catalogue is locked decide.
 *
 * @phpstan-type Refusal array{reason: string, file: string|null}
 * @phpstan-type LatestReclassification array{id: int, createdAt: string, elements: int, undoneAt: string|null}
 * @phpstan-type Reclassification array{refusal: Refusal|null, importRunning: bool, latest: LatestReclassification|null, canUndo: bool, reportStale: bool}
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
            'reportStale' => $this->isReportStale(),
        ];
    }

    /**
     * Whether the catalogue changed since the last report: a reclassification applied since is in
     * force, or one the report had seen was undone. Applied and undone since, it changes nothing.
     */
    private function isReportStale(): bool
    {
        $report = ExpansionReport::query()->latest('id')->first();

        return $report instanceof ExpansionReport && ExpansionReclassification::query()
            ->where(fn (Builder $builder): Builder => $builder->whereNull('undone_at')->where('created_at', '>=', $report->created_at))
            ->orWhere(fn (Builder $builder): Builder => $builder->where('created_at', '<', $report->created_at)->where('undone_at', '>=', $report->created_at))
            ->exists();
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
