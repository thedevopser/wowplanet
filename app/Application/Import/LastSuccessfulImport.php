<?php

declare(strict_types=1);

namespace App\Application\Import;

use App\Models\ImportHistoryEntry;
use Carbon\CarbonImmutable;

/**
 * La date à laquelle la base a été synchronisée pour la dernière fois : la fin du dernier
 * import de la chaîne archivé comme abouti. Un import échoué, annulé ou resté en route
 * n'a pas laissé une base à jour, il ne compte pas.
 *
 * Deux lectures, parce que l'absence d'import n'a pas le même sens partout : le sitemap
 * ne peut pas annoncer de date de mise à jour sans en avoir une, alors qu'une page qui
 * affiche la date de synchronisation se contente de taire la mention.
 */
final readonly class LastSuccessfulImport
{
    public function latest(): ?CarbonImmutable
    {
        return ImportHistoryEntry::query()
            ->where('status', ImportRunState::Completed->value)
            ->whereNotNull('finished_at')
            ->latest('finished_at')
            ->first(['finished_at'])
            ?->finished_at
            ?->toImmutable();
    }

    /**
     * @throws NoSuccessfulImportException
     */
    public function latestOrFail(): CarbonImmutable
    {
        return $this->latest() ?? throw NoSuccessfulImportException::yet();
    }
}
