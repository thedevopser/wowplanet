<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Domain\ValueObjects\ClassifiedType;
use App\Models\ExpansionReport;

/**
 * The elements drawn for the maintainer to check. The current expansion of an element is left
 * out on purpose: it would influence the answer.
 *
 * @phpstan-type SampleItem array{type: string, id: int, name: string, proposed: int, source: string, method: string|null, version: string|null, attPatch: int|null, wowheadId: int|null}
 * @phpstan-type Sample array{type: string, items: list<SampleItem>}
 */
final readonly class ExpansionSample
{
    public function __construct(private ReportItems $reportItems) {}

    /**
     * Every type is given, whichever is shown: the verdict covers them all.
     *
     * @return Sample
     */
    public function read(ExpansionReport $expansionReport, ?string $type): array
    {
        return [
            'type' => (ClassifiedType::tryFrom($type ?? '') ?? ClassifiedType::Quest)->value,
            'items' => array_map(static fn (array $item): array => [
                'type' => $item['type'],
                'id' => $item['id'],
                'name' => $item['name'],
                'proposed' => $item['proposed'],
                'source' => $item['source'],
                'method' => $item['method'],
                'version' => $item['version'],
                'attPatch' => $item['attPatch'],
                'wowheadId' => $item['wowheadId'],
            ], $this->reportItems->all($expansionReport->items()->where('in_sample', true))),
        ];
    }
}
