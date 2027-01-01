<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Application\Expansion\ExpansionReclassifier;
use App\Application\Expansion\ReclassificationRefusal;
use App\Application\Expansion\ReclassificationRefusedException;
use App\Http\Controllers\Concerns\ResolvesBnetUser;
use App\Http\Controllers\Controller;
use App\Jobs\RunImportJob;
use App\Models\ExpansionReclassification;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class ExpansionReclassificationsController extends Controller
{
    use ResolvesBnetUser;

    public function apply(ExpansionReclassifier $expansionReclassifier): JsonResponse
    {
        try {
            $reclassification = $expansionReclassifier->apply($this->getAuthenticatedUserId() ?? RunImportJob::PANEL_TRIGGER);
        } catch (ReclassificationRefusedException $reclassificationRefusedException) {
            return $this->refused($reclassificationRefusedException);
        }

        return $reclassification instanceof ExpansionReclassification
            ? response()->json(['id' => $reclassification->id, 'elements' => $reclassification->elements], 201)
            : response()->json(['id' => null, 'elements' => 0]);
    }

    public function undo(ExpansionReclassifier $expansionReclassifier, int $id): JsonResponse
    {
        try {
            $elements = $expansionReclassifier->undo($id, $this->getAuthenticatedUserId() ?? RunImportJob::PANEL_TRIGGER);
        } catch (ReclassificationRefusedException $reclassificationRefusedException) {
            return $this->refused($reclassificationRefusedException);
        }

        return response()->json(['id' => $id, 'elements' => $elements]);
    }

    private function refused(ReclassificationRefusedException $reclassificationRefusedException): JsonResponse
    {
        $body = ['reason' => $reclassificationRefusedException->refusal->value, 'message' => $reclassificationRefusedException->getMessage()];

        if ($reclassificationRefusedException->path !== null) {
            Log::error('Expansion reclassification refused', ['exception' => $reclassificationRefusedException]);
            $body['file'] = $reclassificationRefusedException->path;
        }

        return response()->json($body, match ($reclassificationRefusedException->refusal) {
            ReclassificationRefusal::ImportRunning, ReclassificationRefusal::Busy, ReclassificationRefusal::NotUndoable => 409,
            ReclassificationRefusal::ReportMissing, ReclassificationRefusal::ReportOutdated, ReclassificationRefusal::EvidenceUnreadable => 422,
        });
    }
}
