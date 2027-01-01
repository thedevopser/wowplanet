<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Infrastructure\Expansion\Exceptions\UnreadableEvidenceException;
use Illuminate\Database\QueryException;
use RuntimeException;
use Throwable;

/**
 * A reclassification, or its undo, that did not start: the catalogue is untouched.
 */
final class ReclassificationRefusedException extends RuntimeException
{
    private function __construct(
        public readonly ReclassificationRefusal $refusal,
        string $message,
        public readonly ?string $path = null,
        ?Throwable $throwable = null,
    ) {
        parent::__construct($message, previous: $throwable);
    }

    public static function importRunning(): self
    {
        return new self(ReclassificationRefusal::ImportRunning, 'An import is running.');
    }

    public static function busy(QueryException $queryException): self
    {
        return new self(ReclassificationRefusal::Busy, 'The catalogue is being written by another operation.', throwable: $queryException);
    }

    public static function notUndoable(): self
    {
        return new self(ReclassificationRefusal::NotUndoable, 'Only the last reclassification can be undone, and only once.');
    }

    public static function reportMissing(): self
    {
        return new self(ReclassificationRefusal::ReportMissing, 'No report has been produced.');
    }

    public static function reportOutdated(): self
    {
        return new self(ReclassificationRefusal::ReportOutdated, 'The last report was made from other evidence.');
    }

    public static function unreadable(UnreadableEvidenceException $unreadableEvidenceException): self
    {
        return new self(
            ReclassificationRefusal::EvidenceUnreadable,
            $unreadableEvidenceException->getMessage(),
            $unreadableEvidenceException->path,
            $unreadableEvidenceException,
        );
    }
}
