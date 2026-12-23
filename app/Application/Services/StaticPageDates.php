<?php

declare(strict_types=1);

namespace App\Application\Services;

use App\Application\Import\LastSuccessfulImport;
use Carbon\CarbonImmutable;
use Psr\Clock\ClockInterface;

/**
 * La date de dernière modification de chaque page hors base, telle que le sitemap
 * l'annonce : une date qui ne bouge que quand la page change.
 *
 * L'accueil et la FAQ affichent les compteurs du catalogue, la page À propos la date de
 * synchronisation : elles changent avec l'import.
 * Les pages rédigées gardent la date de leur dernière révision, à reporter ici quand
 * leur texte change. Les classements PvP sont servis en direct par Blizzard : ils sont
 * datés du début du jour, ce qui reste vrai et stable d'une génération à l'autre.
 */
final readonly class StaticPageDates
{
    private const string LIVE_LEADERBOARDS = '/classements-pvp';

    // @pest-mutate-ignore
    /** @var array<string, string|null> */
    private const array PAGES = [
        '/' => null,
        '/privacy' => '2026-11-22',
        '/cgu' => '2026-11-22',
        '/faq' => null,
        '/addons' => '2026-11-22',
        '/a-propos' => null,
        self::LIVE_LEADERBOARDS => null,
    ];

    public function __construct(
        private LastSuccessfulImport $lastSuccessfulImport,
        private ClockInterface $clock,
    ) {}

    /**
     * @return non-empty-array<string, CarbonImmutable>
     */
    public function lastModified(): array
    {
        $lastImport = $this->lastSuccessfulImport->latestOrFail();
        $today = CarbonImmutable::instance($this->clock->now())->startOfDay();
        $dates = [];

        foreach (self::PAGES as $path => $revision) {
            $dates[$path] = match (true) {
                $revision !== null => CarbonImmutable::parse($revision),
                $path === self::LIVE_LEADERBOARDS => $today,
                default => $lastImport,
            };
        }

        return $dates;
    }

    public function latest(): CarbonImmutable
    {
        return max($this->lastModified());
    }
}
