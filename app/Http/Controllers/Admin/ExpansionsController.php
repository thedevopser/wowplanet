<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Application\Expansion\DraenorLegionComparison;
use App\Application\Expansion\ExpansionDisagreements;
use App\Application\Expansion\ExpansionReportProducer;
use App\Application\Expansion\ExpansionReportReader;
use App\Application\Expansion\ExpansionReportTotals;
use App\Application\Expansion\ExpansionSample;
use App\Application\Expansion\OriginQuery;
use App\Application\Expansion\ReclassificationState;
use App\Application\Expansion\ReportView;
use App\Application\Import\ImportAlreadyRunningException;
use App\Domain\ValueObjects\ExpansionId;
use App\Http\Controllers\Concerns\ReadsAddressParameters;
use App\Http\Controllers\Concerns\ResolvesBnetUser;
use App\Http\Controllers\Controller;
use App\Infrastructure\Expansion\Exceptions\UnreadableEvidenceException;
use App\Jobs\RunImportJob;
use App\Models\ExpansionReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * @phpstan-import-type ReportHeader from ExpansionReportReader
 * @phpstan-import-type ReportTiles from ExpansionReportReader
 * @phpstan-import-type ReportSummary from ExpansionReportReader
 * @phpstan-import-type ReportChanges from ExpansionReportReader
 * @phpstan-import-type Disagreements from ExpansionDisagreements
 * @phpstan-import-type Comparison from DraenorLegionComparison
 * @phpstan-import-type Sample from ExpansionSample
 */
class ExpansionsController extends Controller
{
    use ReadsAddressParameters;
    use ResolvesBnetUser;

    public function __construct(
        private readonly ExpansionReportReader $expansionReportReader,
        private readonly ExpansionDisagreements $expansionDisagreements,
        private readonly DraenorLegionComparison $draenorLegionComparison,
        private readonly ExpansionSample $expansionSample,
        private readonly ReclassificationState $reclassificationState,
    ) {}

    public function page(Request $request): InertiaResponse
    {
        $view = ReportView::tryFrom($this->parameter($request, 'view') ?? '') ?? ReportView::Summary;
        $report = $this->expansionReportReader->latest();

        return Inertia::render('AdminExpansionsPage', [
            'view' => $view->value,
            'expansionNames' => $this->expansionNames(),
            'reclassification' => $view === ReportView::Summary ? $this->reclassificationState->read() : null,
            'originSearch' => $view === ReportView::Search ? $this->originSearch($request) : null,
            'summary' => null,
            'changes' => null,
            'disagreements' => null,
            'draenorLegion' => null,
            'sample' => null,
            ...$report instanceof ExpansionReport ? $this->reportProps($report, $view, $request) : [
                'report' => null,
                'totals' => null,
            ],
        ]);
    }

    public function produce(ExpansionReportProducer $expansionReportProducer): JsonResponse
    {
        try {
            $report = $expansionReportProducer->produce($this->getAuthenticatedUserId() ?? RunImportJob::PANEL_TRIGGER);
        } catch (ImportAlreadyRunningException $importAlreadyRunningException) {
            return response()->json(['message' => $importAlreadyRunningException->getMessage()], 409);
        } catch (UnreadableEvidenceException $unreadableEvidenceException) {
            Log::error('Expansion report refused', ['exception' => $unreadableEvidenceException]);

            return response()->json([
                'message' => $unreadableEvidenceException->getMessage(),
                'file' => $unreadableEvidenceException->path,
            ], 422);
        }

        return response()->json(['id' => $report->id], 201);
    }

    /**
     * Only the view asked for is read.
     *
     * @return array<string, ReportHeader|ReportTiles|ReportSummary|ReportChanges|Disagreements|Comparison|Sample>
     */
    private function reportProps(ExpansionReport $expansionReport, ReportView $reportView, Request $request): array
    {
        $totals = $this->expansionReportReader->totals($expansionReport);
        $type = $this->parameter($request, 'type');
        $page = (int) $this->parameter($request, 'page');

        return [
            'report' => $this->expansionReportReader->header($expansionReport, $totals),
            'totals' => $this->expansionReportReader->tiles($totals),
            ...match ($reportView) {
                ReportView::Summary => ['summary' => $this->expansionReportReader->summary($totals, $type)],
                ReportView::Changes => ['changes' => $this->changes($expansionReport, $totals, $request, $page)],
                ReportView::Disagreements => ['disagreements' => $this->expansionDisagreements->read($expansionReport, $type, $page)],
                ReportView::DraenorLegion => ['draenorLegion' => $this->draenorLegionComparison->read($expansionReport, $this->parameter($request, 'scope'), $page)],
                ReportView::Sample => ['sample' => $this->expansionSample->read($expansionReport, $type)],
                ReportView::Search => [],
            },
        ];
    }

    /**
     * @return ReportChanges
     */
    private function changes(ExpansionReport $expansionReport, ExpansionReportTotals $expansionReportTotals, Request $request, int $page): array
    {
        return $this->expansionReportReader->changes(
            $expansionReport,
            $expansionReportTotals,
            $this->parameter($request, 'type'),
            $this->parameter($request, 'nature'),
            $this->parameter($request, 'from'),
            $this->parameter($request, 'to'),
            $page,
        );
    }

    /**
     * @return array{search: string, type: string|null, page: int}
     */
    private function originSearch(Request $request): array
    {
        return OriginQuery::fromAddress(
            $this->parameter($request, 'search'),
            $this->parameter($request, 'type'),
            $this->parameter($request, 'page'),
        )->toArray();
    }

    /**
     * @return array<int, string>
     */
    private function expansionNames(): array
    {
        $names = [];

        foreach (array_keys(ExpansionId::allSlugs()) as $expansion) {
            $names[$expansion] = new ExpansionId($expansion)->toString();
        }

        return $names;
    }
}
