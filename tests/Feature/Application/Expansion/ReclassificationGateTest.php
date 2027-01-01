<?php

declare(strict_types=1);

use App\Application\Expansion\ReclassificationGate;
use App\Application\Expansion\ReclassificationRefusal;
use App\Application\Expansion\ReclassificationRefusedException;
use App\Application\Import\CurrentImport;
use App\Infrastructure\Expansion\LoadedEvidence;
use App\Models\ExpansionReclassification;
use App\Models\ExpansionReport;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->evidenceDirectory = useTestExpansionEvidence();
    writeTestEvidence($this->evidenceDirectory, []);
});

afterEach(function (): void {
    removeDirectory($this->evidenceDirectory);
});

/**
 * @return array{ReclassificationRefusal, string|null}|null
 */
function gateRefusal(Closure $check): ?array
{
    try {
        $check(resolve(ReclassificationGate::class));
    } catch (ReclassificationRefusedException $reclassificationRefusedException) {
        return [$reclassificationRefusedException->refusal, $reclassificationRefusedException->path];
    }

    return null;
}

test('only a running import is refused as such', function (): void {
    $check = fn (ReclassificationGate $reclassificationGate) => $reclassificationGate->refuseDuringImport();

    expect(gateRefusal($check))->toBeNull();

    resolve(CurrentImport::class)->mark('job-1', now()->getTimestamp());

    expect(gateRefusal($check))->toBe([ReclassificationRefusal::ImportRunning, null]);
});

test('an unreadable file of evidence is named', function (): void {
    $path = $this->evidenceDirectory.'/att/quest.csv';
    File::delete($path);

    expect(gateRefusal(fn (ReclassificationGate $reclassificationGate): LoadedEvidence => $reclassificationGate->evidence()))
        ->toBe([ReclassificationRefusal::EvidenceUnreadable, $path]);
});

test('the last report decides, and it has to match the evidence present', function (): void {
    $gate = resolve(ReclassificationGate::class);
    $evidence = $gate->evidence();
    $check = fn (ReclassificationGate $reclassificationGate): ExpansionReport => $reclassificationGate->reportOn($evidence);

    expect(gateRefusal($check))->toBe([ReclassificationRefusal::ReportMissing, null]);

    $matching = ExpansionReport::query()->create(['evidence_fingerprint' => $evidence->fingerprint]);

    expect($gate->reportOn($evidence)->id)->toBe($matching->id);

    ExpansionReport::query()->create(['evidence_fingerprint' => str_repeat('0', 64)]);

    expect(gateRefusal($check))->toBe([ReclassificationRefusal::ReportOutdated, null]);
});

test('only the last reclassification can be undone, while it is in force', function (): void {
    $gate = resolve(ReclassificationGate::class);
    $refusal = fn (int $id): ?array => gateRefusal(fn (ReclassificationGate $reclassificationGate): ExpansionReclassification => $reclassificationGate->undoable($id));
    $notUndoable = [ReclassificationRefusal::NotUndoable, null];

    expect($refusal(1))->toBe($notUndoable);

    [$replaced, $last] = array_map(
        fn (): ExpansionReclassification => ExpansionReclassification::query()->create(['evidence_fingerprint' => str_repeat('0', 64), 'elements' => 1]),
        range(1, 2),
    );

    expect($gate->undoable($last->id)->id)->toBe($last->id)
        ->and($refusal($replaced->id))->toBe($notUndoable);

    ExpansionReclassification::query()->whereKey($last->id)->update(['undone_at' => now()]);

    expect($refusal($last->id))->toBe($notUndoable)
        ->and($refusal($replaced->id))->toBe($notUndoable);
});
