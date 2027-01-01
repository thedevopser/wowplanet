<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Application\Expansion\ReclassificationAnnouncement;
use App\Application\Player\CurrentPlayer;
use App\Http\Localization\AppLocale;
use App\Http\Localization\LocaleSuggestion;
use App\Http\Localization\LocalizedRouteTable;
use App\Http\Theme\ThemeChoice;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    public function __construct(
        private readonly LocalizedRouteTable $localizedRouteTable,
        private readonly ReclassificationAnnouncement $reclassificationAnnouncement,
    ) {}

    /**
     * Le template Blade racine chargé au premier rendu (contient @inertia / @inertiaHead).
     */
    #[\Override]
    protected $rootView = 'app';

    /**
     * Props partagées avec toutes les pages Inertia.
     *
     * L'état d'auth vient de CurrentPlayer seul, lu en base sans appel Blizzard.
     *
     * Le type de retour est celui du contrat d'Inertia, dont les props partagées par
     * défaut ne sont pas typées.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $currentPlayer = resolve(CurrentPlayer::class);

        return [
            ...parent::share($request),
            'auth' => [
                'isAuthenticated' => $currentPlayer->isIdentified(...),
                'isAdmin' => $currentPlayer->isAdmin(...),
                'battletag' => fn (): string => $currentPlayer->battleTag() ?? '',
                'blizzardAccess' => fn (): ?string => $currentPlayer->blizzardAccess()?->value,
                'accountDataAt' => fn (): ?string => $currentPlayer->accountDataSyncedAt()?->toIso8601String(),
                'rememberedDevice' => $currentPlayer->hasRememberedDevice(...),
            ],
            'theme' => ThemeChoice::fromRequest($request)->value,
            'locale' => fn (): string => app()->getLocale(),
            'alternateUrls' => fn (): ?array => $this->alternateUrls($request),
            'localeSuggestion' => fn (): ?string => $this->alternateUrls($request) === null
                ? null
                : LocaleSuggestion::for($request, AppLocale::fromPath($request->path()))?->value,
            'expansionNotice' => fn (): ?array => $this->expansionNotice($request),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }

    /**
     * @return array{id: int}|null
     */
    private function expansionNotice(Request $request): ?array
    {
        if ($request->is('admin', 'admin/*')) {
            return null;
        }

        $dismissedId = $request->cookie(ReclassificationAnnouncement::COOKIE);

        return $this->reclassificationAnnouncement->notice(is_string($dismissedId) ? $dismissedId : null);
    }

    /**
     * The current page in each locale, query string included, or null for a page that
     * exists in one language only.
     *
     * @return array{fr: string, en: string}|null
     */
    private function alternateUrls(Request $request): ?array
    {
        $query = $request->getQueryString();
        $urls = [];

        foreach (AppLocale::cases() as $locale) {
            $path = $this->localizedRouteTable->alternate('/'.$request->path(), $locale);

            if ($path === null) {
                return null;
            }

            $urls[$locale->value] = url($path).($query === null ? '' : '?'.$query);
        }

        return ['fr' => $urls['fr'], 'en' => $urls['en']];
    }
}
