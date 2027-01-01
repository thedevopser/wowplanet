<?php

declare(strict_types=1);

namespace App\Application\Expansion;

/**
 * Why a reclassification is refused, as the panel spells it.
 */
enum ReclassificationRefusal: string
{
    case ImportRunning = 'import_running';
    case Busy = 'busy';
    case ReportMissing = 'report_missing';
    case ReportOutdated = 'report_outdated';
    case EvidenceUnreadable = 'evidence_unreadable';
}
