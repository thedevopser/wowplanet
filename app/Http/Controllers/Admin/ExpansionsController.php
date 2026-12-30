<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Application\Expansion\ExpansionReportProducer;
use App\Application\Expansion\ExpansionReportReader;
use App\Application\Import\ImportAlreadyRunningException;
use App\Domain\ValueObjects\ExpansionId;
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

class ExpansionsController extends Controller
{
    use ResolvesBnetUser;

    private const string VIEW_SUMMARY = 'summary';

    private const string VIEW_CHANGES = 'changes';

    public function __construct(
        private readonly ExpansionReportReader $expansionReportReader,
    ) {}

    public function page(Request $request): InertiaResponse
    {
        $view = $this->parameter($request, 'view') === self::VIEW_CHANGES ? self::VIEW_CHANGES : self::VIEW_SUMMARY;
        $report = $this->expansionReportReader->latest();

        return Inertia::render('AdminExpansionsPage', [
            'view' => $view,
            'expansionNames' => $this->expansionNames(),
            ...$report instanceof ExpansionReport ? $this->reportProps($report, $view, $request) : [
                'report' => null,
                'totals' => null,
                'summary' => null,
                'changes' => null,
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
     * @return array<string, array<string, array<array-key, array<string, int|string|null>|int|string>|int|string|null>|null>
     */
    private function reportProps(ExpansionReport $expansionReport, string $view, Request $request): array
    {
        $totals = $this->expansionReportReader->totals($expansionReport);

        return [
            'report' => $this->expansionReportReader->header($expansionReport, $totals),
            'totals' => $this->expansionReportReader->tiles($totals),
            'summary' => $view === self::VIEW_SUMMARY ? $this->expansionReportReader->summary($totals, $this->parameter($request, 'type')) : null,
            'changes' => $view === self::VIEW_CHANGES ? $this->expansionReportReader->changes(
                $expansionReport,
                $totals,
                $this->parameter($request, 'type'),
                $this->parameter($request, 'nature'),
                $this->parameter($request, 'from'),
                $this->parameter($request, 'to'),
                (int) $this->parameter($request, 'page'),
            ) : null,
        ];
    }

    private function parameter(Request $request, string $name): ?string
    {
        $value = $request->query($name);

        return is_string($value) ? $value : null;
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
