<?php

declare(strict_types=1);

namespace App\Application\Services;

use App\Application\Import\LastSuccessfulImport;
use App\Application\Seo\ListingCollection;
use App\Application\Seo\ListingFacts;
use App\Application\Seo\ListingIndexability;
use App\Application\Seo\ListingIntroduction;
use App\Application\Seo\ListingScope;
use App\Application\Seo\RobotsDirective;
use App\Domain\Services\CatalogCategoryLabels;
use App\Domain\ValueObjects\CatalogCollection;
use App\Domain\ValueObjects\ExpansionId;
use App\Http\Localization\AppLocale;
use App\Http\Localization\LocalizedUrls;
use App\Models\WowAchievement;
use App\Models\WowAppearance;
use App\Models\WowDecor;
use App\Models\WowMount;
use App\Models\WowPet;
use App\Models\WowProfession;
use App\Models\WowQuest;
use App\Models\WowRecipe;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Number;
use Spatie\Sitemap\Sitemap;

/**
 * @phpstan-type BreadcrumbJsonLd array{'@type': string, itemListElement: list<array{'@type': string, position: int, name: string, item: string}>}
 * @phpstan-type CollectionPageJsonLd array{'@type': string, name: string, url: string, description: string, inLanguage: string, breadcrumb: BreadcrumbJsonLd}
 */
class DatabaseSeoService
{
    private const string SITEMAP_CACHE_KEY = 'sitemap_database_xml';

    public function __construct(
        private readonly LocalizedUrls $localizedUrls,
        private readonly CatalogCategoryLabeler $catalogCategoryLabeler,
        private readonly LastSuccessfulImport $lastSuccessfulImport,
        private readonly ListingIntroduction $listingIntroduction,
        private readonly CatalogCategoryLabels $catalogCategoryLabels,
        private readonly ExpansionLabeler $expansionLabeler,
    ) {}

    /**
     * @return array<string, string|null>
     */
    public function getIndexMeta(): array
    {
        $appUrl = $this->appUrl();

        $title = __('seo.database.index.title');
        $description = __('seo.database.index.description');
        $heading = __('database.index.title');

        $canonicalUrl = $this->localizedUrls->current('/base-de-donnees');

        return $this->buildSeoArray($title, $heading, $description, $canonicalUrl, $appUrl, 'website', $this->buildJsonLd([
            '@type' => 'CollectionPage',
            'name' => $title,
            'url' => $canonicalUrl,
            'description' => $description,
            'inLanguage' => AppLocale::current()->value,
            'breadcrumb' => $this->buildBreadcrumbJsonLd($appUrl, [
                [__('seo.database.breadcrumb.index'), $canonicalUrl],
            ]),
        ], $appUrl), RobotsDirective::Indexable);
    }

    /**
     * @return array<string, string|null>|null
     */
    public function getMountsMeta(?string $categorySlug): ?array
    {
        $appUrl = $this->appUrl();
        $builder = WowMount::query()->where('is_active', true);

        if ($categorySlug !== null) {
            $category = $this->deSlugifyCategory($categorySlug, 'mounts');
            $builder->where('category', $category);
            $count = $builder->count();

            if ($count === 0) {
                return null;
            }

            $label = $this->catalogCategoryLabeler->label(CatalogCollection::Mounts, $category);
            $introduction = $this->listingIntroduction->compose(ListingFacts::scoped(ListingCollection::Mounts, $this->categoryScope($category), $label, $count, $this->itemCountsBySource($builder)));
            $title = __('seo.database.mounts.category.title', ['a' => $label, 'b' => (string) $count]);
            $heading = __('seo.database.headings.mounts.category', ['category' => $label]);
            $description = __('seo.database.mounts.category.description', ['a' => (string) $count, 'b' => $label]);
            $canonicalUrl = $this->localizedUrls->current('/base-de-donnees/montures/'.$categorySlug);
            $robots = ListingIndexability::robotsFor($count);
            $breadcrumbs = [
                [__('seo.database.breadcrumb.index'), $this->localizedUrls->current('/base-de-donnees')],
                [__('seo.database.breadcrumb.mounts'), $this->localizedUrls->current('/base-de-donnees/montures')],
                [$label, $canonicalUrl],
            ];
        } else {
            $count = $builder->count();
            $introduction = $this->listingIntroduction->compose(ListingFacts::section(ListingCollection::Mounts, $count, $this->itemCountsBySource($builder)));
            $title = __('seo.database.mounts.all.title', ['a' => $this->formatCount($count)]);
            $heading = __('database.sections.mounts.label');
            $description = __('seo.database.mounts.all.description', ['a' => (string) $count]);
            $canonicalUrl = $this->localizedUrls->current('/base-de-donnees/montures');
            $robots = RobotsDirective::Indexable;
            $breadcrumbs = [
                [__('seo.database.breadcrumb.index'), $this->localizedUrls->current('/base-de-donnees')],
                [__('seo.database.breadcrumb.mounts'), $canonicalUrl],
            ];
        }

        return $this->buildSeoArray($title, $heading, $description, $canonicalUrl, $appUrl, 'website', $this->buildJsonLd([
            '@type' => 'CollectionPage',
            'name' => $title,
            'url' => $canonicalUrl,
            'description' => $description,
            'inLanguage' => AppLocale::current()->value,
            'breadcrumb' => $this->buildBreadcrumbJsonLd($appUrl, $breadcrumbs),
        ], $appUrl), $robots, $introduction);
    }

    /**
     * @return array<string, string|null>|null
     */
    public function getAchievementsMeta(?string $expansionSlug): ?array
    {
        $appUrl = $this->appUrl();

        if ($expansionSlug !== null) {
            $expansion = ExpansionId::fromSlug($expansionSlug);

            if (! $expansion instanceof ExpansionId) {
                return null;
            }

            $count = WowAchievement::query()->where('is_active', true)
                ->where('expansion_id', $expansion->value)
                ->count();

            ['title' => $title, 'heading' => $heading, 'description' => $description, 'introduction' => $introduction] = $this->expansionTexts(ListingCollection::Achievements, $expansion, $count);
            $introduction = $count === 0 ? null : $introduction;
            $canonicalUrl = $this->localizedUrls->current('/base-de-donnees/hauts-faits/'.$expansionSlug);
            $robots = ListingIndexability::robotsFor($count);
            $breadcrumbs = [
                [__('seo.database.breadcrumb.index'), $this->localizedUrls->current('/base-de-donnees')],
                [__('seo.database.breadcrumb.achievements'), $this->localizedUrls->current('/base-de-donnees/hauts-faits')],
                [$this->expansionLabeler->label($expansion), $canonicalUrl],
            ];
        } else {
            $count = WowAchievement::query()->where('is_active', true)->count();
            $introduction = $this->listingIntroduction->compose(ListingFacts::section(ListingCollection::Achievements, $count));
            $title = __('seo.database.achievements.all.title', ['a' => $this->formatCount($count)]);
            $heading = __('database.sections.achievements.label');
            $description = __('seo.database.achievements.all.description', ['a' => (string) $count]);
            $canonicalUrl = $this->localizedUrls->current('/base-de-donnees/hauts-faits');
            $robots = RobotsDirective::Indexable;
            $breadcrumbs = [
                [__('seo.database.breadcrumb.index'), $this->localizedUrls->current('/base-de-donnees')],
                [__('seo.database.breadcrumb.achievements'), $canonicalUrl],
            ];
        }

        return $this->buildSeoArray($title, $heading, $description, $canonicalUrl, $appUrl, 'website', $this->buildJsonLd([
            '@type' => 'CollectionPage',
            'name' => $title,
            'url' => $canonicalUrl,
            'description' => $description,
            'inLanguage' => AppLocale::current()->value,
            'breadcrumb' => $this->buildBreadcrumbJsonLd($appUrl, $breadcrumbs),
        ], $appUrl), $robots, $introduction);
    }

    /**
     * @return array<string, string|null>|null
     */
    public function getQuestsMeta(?string $expansionSlug): ?array
    {
        $appUrl = $this->appUrl();

        if ($expansionSlug !== null) {
            $expansion = ExpansionId::fromSlug($expansionSlug);

            if (! $expansion instanceof ExpansionId) {
                return null;
            }

            $count = WowQuest::query()->where('is_active', true)
                ->where('expansion_id', $expansion->value)
                ->count();

            ['title' => $title, 'heading' => $heading, 'description' => $description, 'introduction' => $introduction] = $this->expansionTexts(ListingCollection::Quests, $expansion, $count);
            $canonicalUrl = $this->localizedUrls->current('/base-de-donnees/quetes/'.$expansionSlug);
            $robots = ListingIndexability::robotsFor($count);
            $breadcrumbs = [
                [__('seo.database.breadcrumb.index'), $this->localizedUrls->current('/base-de-donnees')],
                [__('seo.database.breadcrumb.quests'), $this->localizedUrls->current('/base-de-donnees/quetes')],
                [$this->expansionLabeler->label($expansion), $canonicalUrl],
            ];
        } else {
            $count = WowQuest::query()->where('is_active', true)->count();
            $introduction = $this->listingIntroduction->compose(ListingFacts::section(ListingCollection::Quests, $count));
            $title = __('seo.database.quests.all.title', ['a' => $this->formatCount($count)]);
            $heading = __('database.sections.quests.label');
            $description = __('seo.database.quests.all.description', ['a' => $this->formatCount($count)]);
            $canonicalUrl = $this->localizedUrls->current('/base-de-donnees/quetes');
            $robots = RobotsDirective::Indexable;
            $breadcrumbs = [
                [__('seo.database.breadcrumb.index'), $this->localizedUrls->current('/base-de-donnees')],
                [__('seo.database.breadcrumb.quests'), $canonicalUrl],
            ];
        }

        return $this->buildSeoArray($title, $heading, $description, $canonicalUrl, $appUrl, 'website', $this->buildJsonLd([
            '@type' => 'CollectionPage',
            'name' => $title,
            'url' => $canonicalUrl,
            'description' => $description,
            'inLanguage' => AppLocale::current()->value,
            'breadcrumb' => $this->buildBreadcrumbJsonLd($appUrl, $breadcrumbs),
        ], $appUrl), $robots, $introduction);
    }

    /**
     * @return array<string, string|null>|null
     */
    public function getPetsMeta(?string $categorySlug): ?array
    {
        $appUrl = $this->appUrl();
        $builder = WowPet::query()->where('is_active', true);

        if ($categorySlug !== null) {
            $category = $this->deSlugifyCategory($categorySlug, 'pets');
            $builder->where('category', $category);
            $count = $builder->count();

            if ($count === 0) {
                return null;
            }

            $label = $this->catalogCategoryLabeler->label(CatalogCollection::Pets, $category);
            $introduction = $this->listingIntroduction->compose(ListingFacts::scoped(ListingCollection::Pets, $this->categoryScope($category), $label, $count, $this->itemCountsBySource($builder)));
            $title = __('seo.database.pets.category.title', ['a' => $label, 'b' => (string) $count]);
            $heading = __('seo.database.headings.pets.category', ['category' => $label]);
            $description = __('seo.database.pets.category.description', ['a' => (string) $count, 'b' => $label]);
            $canonicalUrl = $this->localizedUrls->current('/base-de-donnees/mascottes/'.$categorySlug);
            $robots = ListingIndexability::robotsFor($count);
            $breadcrumbs = [
                [__('seo.database.breadcrumb.index'), $this->localizedUrls->current('/base-de-donnees')],
                [__('seo.database.breadcrumb.pets'), $this->localizedUrls->current('/base-de-donnees/mascottes')],
                [$label, $canonicalUrl],
            ];
        } else {
            $count = $builder->count();
            $introduction = $this->listingIntroduction->compose(ListingFacts::section(ListingCollection::Pets, $count, $this->itemCountsBySource($builder)));
            $title = __('seo.database.pets.all.title', ['a' => $this->formatCount($count)]);
            $heading = __('database.sections.pets.label');
            $description = __('seo.database.pets.all.description', ['a' => (string) $count]);
            $canonicalUrl = $this->localizedUrls->current('/base-de-donnees/mascottes');
            $robots = RobotsDirective::Indexable;
            $breadcrumbs = [
                [__('seo.database.breadcrumb.index'), $this->localizedUrls->current('/base-de-donnees')],
                [__('seo.database.breadcrumb.pets'), $canonicalUrl],
            ];
        }

        return $this->buildSeoArray($title, $heading, $description, $canonicalUrl, $appUrl, 'website', $this->buildJsonLd([
            '@type' => 'CollectionPage',
            'name' => $title,
            'url' => $canonicalUrl,
            'description' => $description,
            'inLanguage' => AppLocale::current()->value,
            'breadcrumb' => $this->buildBreadcrumbJsonLd($appUrl, $breadcrumbs),
        ], $appUrl), $robots, $introduction);
    }

    /**
     * @return array<string, string|null>|null
     */
    public function getDecorsMeta(?string $categorySlug): ?array
    {
        $appUrl = $this->appUrl();
        $builder = WowDecor::query()->where('is_active', true);

        if ($categorySlug !== null) {
            $category = $this->deSlugifyCategory($categorySlug, 'decors');
            $builder->where('category', $category);
            $count = $builder->count();

            if ($count === 0) {
                return null;
            }

            $label = $this->catalogCategoryLabeler->label(CatalogCollection::Decors, $category);
            $introduction = $this->listingIntroduction->compose(ListingFacts::scoped(ListingCollection::Decors, $this->categoryScope($category), $label, $count, $this->itemCountsBySource($builder)));
            $title = __('seo.database.decors.category.title', ['a' => $label, 'b' => (string) $count]);
            $heading = __('seo.database.headings.decors.category', ['category' => $label]);
            $description = __('seo.database.decors.category.description', ['a' => (string) $count, 'b' => $label]);
            $canonicalUrl = $this->localizedUrls->current('/base-de-donnees/decorations/'.$categorySlug);
            $robots = ListingIndexability::robotsFor($count);
            $breadcrumbs = [
                [__('seo.database.breadcrumb.index'), $this->localizedUrls->current('/base-de-donnees')],
                [__('seo.database.breadcrumb.decors'), $this->localizedUrls->current('/base-de-donnees/decorations')],
                [$label, $canonicalUrl],
            ];
        } else {
            $count = $builder->count();
            $introduction = $this->listingIntroduction->compose(ListingFacts::section(ListingCollection::Decors, $count, $this->itemCountsBySource($builder)));
            $title = __('seo.database.decors.all.title', ['a' => $this->formatCount($count)]);
            $heading = __('database.sections.decors.label');
            $description = __('seo.database.decors.all.description', ['a' => (string) $count]);
            $canonicalUrl = $this->localizedUrls->current('/base-de-donnees/decorations');
            $robots = RobotsDirective::Indexable;
            $breadcrumbs = [
                [__('seo.database.breadcrumb.index'), $this->localizedUrls->current('/base-de-donnees')],
                [__('seo.database.breadcrumb.decors'), $canonicalUrl],
            ];
        }

        return $this->buildSeoArray($title, $heading, $description, $canonicalUrl, $appUrl, 'website', $this->buildJsonLd([
            '@type' => 'CollectionPage',
            'name' => $title,
            'url' => $canonicalUrl,
            'description' => $description,
            'inLanguage' => AppLocale::current()->value,
            'breadcrumb' => $this->buildBreadcrumbJsonLd($appUrl, $breadcrumbs),
        ], $appUrl), $robots, $introduction);
    }

    /**
     * @return array<string, string|null>|null
     */
    public function getAppearancesMeta(?string $slotSlug): ?array
    {
        $appUrl = $this->appUrl();
        $builder = WowAppearance::query()->where('is_active', true);

        if ($slotSlug !== null) {
            $slot = $this->deSlugifyCategory($slotSlug, 'appearances');
            $builder->where('slot', $slot);
            $count = $builder->count();

            if ($count === 0) {
                return null;
            }

            $label = $this->catalogCategoryLabeler->label(CatalogCollection::Appearances, $slot);
            $introduction = $this->listingIntroduction->compose(ListingFacts::scoped(ListingCollection::Appearances, ListingScope::Slot, $label, $count));
            $title = __('seo.database.appearances.slot.title', ['a' => $label, 'b' => (string) $count]);
            $heading = __('seo.database.headings.appearances.slot', ['slot' => $label]);
            $description = __('seo.database.appearances.slot.description', ['a' => (string) $count, 'b' => $label]);
            $canonicalUrl = $this->localizedUrls->current('/base-de-donnees/garde-robe/'.$slotSlug);
            $robots = ListingIndexability::robotsFor($count);
            $breadcrumbs = [
                [__('seo.database.breadcrumb.index'), $this->localizedUrls->current('/base-de-donnees')],
                [__('seo.database.breadcrumb.appearances'), $this->localizedUrls->current('/base-de-donnees/garde-robe')],
                [$label, $canonicalUrl],
            ];
        } else {
            $count = $builder->count();
            $introduction = $this->listingIntroduction->compose(ListingFacts::section(ListingCollection::Appearances, $count));
            $title = __('seo.database.appearances.all.title', ['a' => $this->formatCount($count)]);
            $heading = __('database.sections.appearances.label');
            $description = __('seo.database.appearances.all.description', ['a' => (string) $count]);
            $canonicalUrl = $this->localizedUrls->current('/base-de-donnees/garde-robe');
            $robots = RobotsDirective::Indexable;
            $breadcrumbs = [
                [__('seo.database.breadcrumb.index'), $this->localizedUrls->current('/base-de-donnees')],
                [__('seo.database.breadcrumb.appearances'), $canonicalUrl],
            ];
        }

        return $this->buildSeoArray($title, $heading, $description, $canonicalUrl, $appUrl, 'website', $this->buildJsonLd([
            '@type' => 'CollectionPage',
            'name' => $title,
            'url' => $canonicalUrl,
            'description' => $description,
            'inLanguage' => AppLocale::current()->value,
            'breadcrumb' => $this->buildBreadcrumbJsonLd($appUrl, $breadcrumbs),
        ], $appUrl), $robots, $introduction);
    }

    /**
     * @return array<string, string|null>|null
     */
    public function getProfessionsMeta(?string $professionSlug): ?array
    {
        $appUrl = $this->appUrl();

        if ($professionSlug !== null) {
            $professionName = $this->deSlugifyCategory($professionSlug, 'professions');
            $profession = WowProfession::query()->withActiveRecipes()
                ->where('name_fr', $professionName)
                ->first();

            if (! $profession instanceof WowProfession) {
                return null;
            }

            $recipeCount = WowRecipe::query()->where('is_active', true)
                ->where('profession_id', $profession->id)
                ->count();

            $displayedName = AppLocale::current() === AppLocale::English ? $profession->name_en ?? $profession->name_fr : $profession->name_fr;
            $introduction = $this->listingIntroduction->compose(ListingFacts::scoped(ListingCollection::Recipes, ListingScope::Profession, $displayedName, $recipeCount));
            $title = __('seo.database.professions.profession.title', ['a' => $displayedName, 'b' => (string) $recipeCount]);
            $heading = $displayedName;
            $description = __('seo.database.professions.profession.description', ['a' => (string) $recipeCount, 'b' => $displayedName]);
            $canonicalUrl = $this->localizedUrls->current('/base-de-donnees/professions/'.$professionSlug);
            $robots = ListingIndexability::robotsFor($recipeCount);
            $breadcrumbs = [
                [__('seo.database.breadcrumb.index'), $this->localizedUrls->current('/base-de-donnees')],
                [__('seo.database.breadcrumb.professions'), $this->localizedUrls->current('/base-de-donnees/professions')],
                [$displayedName, $canonicalUrl],
            ];
        } else {
            $professionCount = WowProfession::query()->withActiveRecipes()->count();
            $recipeCount = WowRecipe::query()->where('is_active', true)->count();
            $introduction = $this->listingIntroduction->compose(ListingFacts::section(ListingCollection::Recipes, $recipeCount));
            $title = __('seo.database.professions.all.title', ['a' => (string) $professionCount, 'b' => $this->formatCount($recipeCount)]);
            $heading = __('database.sections.professions.label');
            $description = __('seo.database.professions.all.description', ['a' => (string) $professionCount, 'b' => $this->formatCount($recipeCount)]);
            $canonicalUrl = $this->localizedUrls->current('/base-de-donnees/professions');
            $robots = RobotsDirective::Indexable;
            $breadcrumbs = [
                [__('seo.database.breadcrumb.index'), $this->localizedUrls->current('/base-de-donnees')],
                [__('seo.database.breadcrumb.professions'), $canonicalUrl],
            ];
        }

        return $this->buildSeoArray($title, $heading, $description, $canonicalUrl, $appUrl, 'website', $this->buildJsonLd([
            '@type' => 'CollectionPage',
            'name' => $title,
            'url' => $canonicalUrl,
            'description' => $description,
            'inLanguage' => AppLocale::current()->value,
            'breadcrumb' => $this->buildBreadcrumbJsonLd($appUrl, $breadcrumbs),
        ], $appUrl), $robots, $introduction);
    }

    /**
     * @return list<string>
     */
    public function getSitemapUrls(): array
    {
        $appUrl = $this->appUrl();
        $urls = [];

        $urls[] = $appUrl.'/base-de-donnees';
        $urls[] = $appUrl.'/base-de-donnees/montures';
        $urls[] = $appUrl.'/base-de-donnees/hauts-faits';
        $urls[] = $appUrl.'/base-de-donnees/quetes';
        $urls[] = $appUrl.'/base-de-donnees/mascottes';
        $urls[] = $appUrl.'/base-de-donnees/decorations';
        $urls[] = $appUrl.'/base-de-donnees/garde-robe';
        $urls[] = $appUrl.'/base-de-donnees/professions';

        $mountCategories = $this->indexableGroups(WowMount::class, 'category');

        foreach ($mountCategories as $mountCategory) {
            $urls[] = $appUrl.'/base-de-donnees/montures/'.$this->slugify($mountCategory);
        }

        $petCategories = $this->indexableGroups(WowPet::class, 'category');

        foreach ($petCategories as $petCategory) {
            $urls[] = $appUrl.'/base-de-donnees/mascottes/'.$this->slugify($petCategory);
        }

        $decorCategories = $this->indexableGroups(WowDecor::class, 'category');

        foreach ($decorCategories as $decorCategory) {
            $urls[] = $appUrl.'/base-de-donnees/decorations/'.$this->slugify($decorCategory);
        }

        $appearanceSlots = $this->indexableGroups(WowAppearance::class, 'slot');

        foreach ($appearanceSlots as $appearanceSlot) {
            $urls[] = $appUrl.'/base-de-donnees/garde-robe/'.$this->slugify($appearanceSlot);
        }

        $professionNames = $this->indexableProfessionNames();

        foreach ($professionNames as $professionName) {
            $urls[] = $appUrl.'/base-de-donnees/professions/'.$this->slugify($professionName);
        }

        foreach (ExpansionId::allSlugs() as $id => $slug) {
            $achievementCount = WowAchievement::query()->where('is_active', true)->where('expansion_id', $id)->count();
            if (ListingIndexability::isIndexable($achievementCount)) {
                $urls[] = $appUrl.'/base-de-donnees/hauts-faits/'.$slug;
            }

            $questCount = WowQuest::query()->where('is_active', true)->where('expansion_id', $id)->count();
            if (ListingIndexability::isIndexable($questCount)) {
                $urls[] = $appUrl.'/base-de-donnees/quetes/'.$slug;
            }
        }

        return $urls;
    }

    public function generateSitemap(): string
    {
        /** @var string $xml */
        $xml = Cache::remember(self::SITEMAP_CACHE_KEY, 86400, function (): string {
            $sitemap = Sitemap::create();
            $lastImport = $this->lastSuccessfulImport->latestOrFail();

            foreach ($this->getSitemapUrls() as $frenchUrl) {
                foreach ($this->localizedUrls->sitemapEntries((string) parse_url($frenchUrl, PHP_URL_PATH)) as $url) {
                    $sitemap->add($url->setLastModificationDate($lastImport));
                }
            }

            return $sitemap->render();
        });

        return $xml;
    }

    /**
     * A reclassification fills and empties the pages of an expansion outside of any import: the
     * sitemap must not announce the old ones for the rest of the day.
     */
    public function forgetSitemap(): void
    {
        Cache::forget(self::SITEMAP_CACHE_KEY);
    }

    /**
     * @param  class-string<WowMount|WowPet|WowDecor|WowAppearance>  $model
     * @return list<string>
     */
    private function indexableGroups(string $model, string $column): array
    {
        /** @var array<string, int> $itemCounts */
        $itemCounts = $model::query()->where('is_active', true)
            ->whereNotNull($column)
            ->groupBy($column)
            ->select($column)
            ->selectRaw('count(*) as item_count')
            ->pluck('item_count', $column)
            ->all();

        return array_keys(array_filter($itemCounts, ListingIndexability::isIndexable(...)));
    }

    /**
     * @return list<string>
     */
    private function indexableProfessionNames(): array
    {
        /** @var array<string, int> $recipeCounts */
        $recipeCounts = WowProfession::query()->withActiveRecipes()
            ->withCount(['recipes as active_recipe_count' => fn (Builder $builder): Builder => $builder->where('is_active', true)])
            ->pluck('active_recipe_count', 'name_fr')
            ->all();

        return array_keys(array_filter($recipeCounts, ListingIndexability::isIndexable(...)));
    }

    private function slugify(string $text): string
    {
        $slug = mb_strtolower($text);
        $slug = str_replace(
            [' ', "'", "\u{2019}", ':', '(', ')', ',', '.'],
            ['-', '-', '-', '', '', '', '', ''],
            $slug,
        );
        $slug = (string) preg_replace('/[^a-z0-9\-]/', '-', $slug);
        $slug = (string) preg_replace('/-+/', '-', $slug);

        return trim($slug, '-');
    }

    private function deSlugifyCategory(string $slug, string $context): string
    {
        /** @var list<string> $candidates */
        $candidates = match ($context) {
            'mounts' => WowMount::query()->where('is_active', true)
                ->whereNotNull('category')
                ->distinct()
                ->pluck('category')
                ->all(),
            'pets' => WowPet::query()->where('is_active', true)
                ->whereNotNull('category')
                ->distinct()
                ->pluck('category')
                ->all(),
            'decors' => WowDecor::query()->where('is_active', true)
                ->whereNotNull('category')
                ->distinct()
                ->pluck('category')
                ->all(),
            'appearances' => WowAppearance::query()->where('is_active', true)
                ->whereNotNull('slot')
                ->distinct()
                ->pluck('slot')
                ->all(),
            'professions' => WowProfession::query()->withActiveRecipes()
                ->pluck('name_fr')
                ->all(),
            default => [],
        };

        foreach ($candidates as $candidate) {
            if ($this->slugify($candidate) === $slug) {
                return $candidate;
            }
        }

        $text = str_replace('-', ' ', $slug);

        return mb_convert_case($text, MB_CASE_TITLE, 'UTF-8');
    }

    /**
     * A collection category is either an expansion or a theme, and the introduction names the
     * two differently: « de Legion », but « de la catégorie Durée limitée ».
     */
    private function categoryScope(string $category): ListingScope
    {
        return $this->catalogCategoryLabels->isExpansion($category) ? ListingScope::Expansion : ListingScope::Category;
    }

    /**
     * @param  Builder<WowMount>|Builder<WowPet>|Builder<WowDecor>  $builder
     * @return array<string, int>
     */
    private function itemCountsBySource(Builder $builder): array
    {
        /** @var array<string, int> $itemCounts */
        $itemCounts = (clone $builder)
            ->whereNotNull('source')
            ->groupBy('source')
            ->select('source')
            ->selectRaw('count(*) as item_count')
            ->pluck('item_count', 'source')
            ->all();

        return $itemCounts;
    }

    /**
     * @return array{title: string, heading: string, description: string, introduction: string}
     */
    private function expansionTexts(ListingCollection $listingCollection, ExpansionId $expansionId, int $count): array
    {
        if ($expansionId->value === ExpansionId::UNCLASSIFIED) {
            return $this->unclassifiedTexts($listingCollection, $count);
        }

        $expansionName = $expansionId->toString();
        $keyPrefix = sprintf('seo.database.%s.expansion', $listingCollection->value);

        return [
            'title' => __($keyPrefix.'.title', ['a' => $expansionName, 'b' => (string) $count]),
            'heading' => __(sprintf('seo.database.headings.%s.expansion', $listingCollection->value), ['expansion' => $expansionName]),
            'description' => __($keyPrefix.'.description', ['a' => (string) $count, 'b' => $expansionName]),
            'introduction' => $this->listingIntroduction->compose(ListingFacts::scoped($listingCollection, ListingScope::Expansion, $expansionName, $count)),
        ];
    }

    /**
     * The texts written around the name of an expansion do not read well with the group.
     *
     * @return array{title: string, heading: string, description: string, introduction: string}
     */
    private function unclassifiedTexts(ListingCollection $listingCollection, int $count): array
    {
        $keyPrefix = sprintf('seo.database.%s.unclassified.%s', $listingCollection->value, $count === 1 ? 'one' : 'many');
        $replace = ['count' => $this->formatCount($count)];

        return [
            'title' => __($keyPrefix.'.title', $replace),
            'heading' => __(sprintf('seo.database.headings.%s.unclassified', $listingCollection->value)),
            'description' => __($keyPrefix.'.description', $replace),
            'introduction' => __($keyPrefix.'.introduction', $replace),
        ];
    }

    private function formatCount(int $count): string
    {
        return (string) Number::format($count, locale: AppLocale::current()->value);
    }

    private function appUrl(): string
    {
        /** @var string $configUrl */
        $configUrl = config('app.url', '');

        return rtrim($configUrl, '/');
    }

    /**
     * @param  CollectionPageJsonLd  $schema
     */
    private function buildJsonLd(array $schema, string $appUrl): string
    {
        $jsonLd = array_merge([
            '@context' => 'https://schema.org',
        ], $schema, [
            'isPartOf' => [
                '@type' => 'WebApplication',
                'name' => 'WowPlanet',
                'url' => $appUrl,
            ],
        ]);

        return (string) json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
    }

    /**
     * @param  list<array{0: string, 1: string}>  $items
     * @return BreadcrumbJsonLd
     */
    private function buildBreadcrumbJsonLd(string $appUrl, array $items): array
    {
        $elements = [
            [
                '@type' => 'ListItem',
                'position' => 1,
                'name' => 'WowPlanet',
                'item' => $appUrl,
            ],
        ];

        foreach ($items as $index => $item) {
            $elements[] = [
                '@type' => 'ListItem',
                'position' => $index + 2,
                'name' => $item[0],
                'item' => $item[1],
            ];
        }

        return [
            '@type' => 'BreadcrumbList',
            'itemListElement' => $elements,
        ];
    }

    /**
     * @return array<string, string|null>
     */
    private function buildSeoArray(
        string $title,
        string $heading,
        string $description,
        string $canonicalUrl,
        string $appUrl,
        string $ogType,
        string $jsonLd,
        RobotsDirective $robots,
        ?string $introduction = null,
    ): array {
        return [
            'title' => $title,
            'heading' => $heading,
            'description' => $description,
            'ogTitle' => $title,
            'ogDescription' => $description,
            'ogImage' => $appUrl.'/images/og-default.png',
            'ogUrl' => $canonicalUrl,
            'ogType' => $ogType,
            'canonicalUrl' => $canonicalUrl,
            'jsonLd' => $jsonLd,
            'robots' => $robots->value,
            'introduction' => $introduction,
        ];
    }
}
