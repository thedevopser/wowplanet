<?php

declare(strict_types=1);

namespace App\Infrastructure\Expansion;

use App\Domain\Services\ClassicPresence;
use App\Domain\Services\ClientDating;
use App\Domain\Services\DeclaredExpansions;
use App\Domain\ValueObjects\BlizzardEvidence;
use App\Domain\ValueObjects\ClassifiedType;
use App\Domain\ValueObjects\ClientContents;
use App\Domain\ValueObjects\ClientHistory;
use App\Domain\ValueObjects\ClientVersion;
use App\Domain\ValueObjects\ExpansionId;
use App\Domain\ValueObjects\RecipeTier;
use App\Infrastructure\Reference\WagoClient;

/**
 * Dates the catalogue from the clients pinned in the manifest. It reads neither the database
 * nor the catalogue: the same manifest gives the same evidence on any machine. The links from
 * an element to its spell, its items or its category come from the latest Retail client.
 */
final readonly class BlizzardEvidenceBuilder
{
    private const string QUESTS = 'QuestV2';

    private const string ACHIEVEMENTS = 'Achievement';

    private const string ACHIEVEMENT_CATEGORIES = 'Achievement_Category';

    private const string APPEARANCES = 'ItemAppearance';

    private const string APPEARANCE_ITEMS = 'ItemModifiedAppearance';

    private const string ITEMS = 'ItemSparse';

    private const string MOUNTS = 'Mount';

    private const string PETS = 'BattlePetSpecies';

    private const string RECIPES = 'SkillLineAbility';

    private const string PROFESSION_TIERS = 'SkillLine';

    private const string SPELLS = 'SpellName';

    /**
     * `ParentTierIndex` counts the tiers of a profession from 4, the one of the original game.
     */
    private const int FIRST_TIER_INDEX = 4;

    public function __construct(private WagoClient $wagoClient) {}

    /**
     * @return array<value-of<ClassifiedType>, array<int, BlizzardEvidence>>
     */
    public function dates(ClientManifest $clientManifest): array
    {
        $spells = ClientHistory::classic($this->contents(self::SPELLS, $clientManifest->classic));

        return [
            ClassifiedType::Quest->value => $this->quests($clientManifest),
            ClassifiedType::Achievement->value => $this->achievements($clientManifest),
            ClassifiedType::Appearance->value => $this->appearances($clientManifest),
            ClassifiedType::Mount->value => $this->bySpell($clientManifest, $spells, self::MOUNTS, 'SourceSpellID'),
            ClassifiedType::Pet->value => $this->bySpell($clientManifest, $spells, self::PETS, 'SummonSpellID'),
            ClassifiedType::Recipe->value => $this->bySpell($clientManifest, $spells, self::RECIPES, 'Spell'),
        ];
    }

    /**
     * @return array<int, RecipeTier>
     */
    public function recipeTiers(ClientManifest $clientManifest): array
    {
        $latest = $clientManifest->latestRetail();
        $indexes = $this->table(self::PROFESSION_TIERS, $latest)->integers('ParentTierIndex');

        return array_map(
            static fn (int $tier): RecipeTier => new RecipeTier(
                $tier,
                $tier !== RecipeTier::NONE && isset($indexes[$tier]) ? $indexes[$tier] - self::FIRST_TIER_INDEX : null,
            ),
            $this->table(self::RECIPES, $latest)->integers('SkillupSkillLineID'),
        );
    }

    /**
     * @return array<int, BlizzardEvidence>
     */
    private function quests(ClientManifest $clientManifest): array
    {
        return new ClientDating(
            $this->retail(self::QUESTS, $clientManifest),
            ClassicPresence::ofIdentifier(ClientHistory::classic($this->contents(self::QUESTS, $clientManifest->classic))),
        )->evidence();
    }

    /**
     * Achievements came with Wrath: the few rows of the older Classic clients prove nothing.
     *
     * @return array<int, BlizzardEvidence>
     */
    private function achievements(ClientManifest $clientManifest): array
    {
        $latest = $clientManifest->latestRetail();
        $categories = $this->table(self::ACHIEVEMENT_CATEGORIES, $latest);

        return new ClientDating(
            $this->retail(self::ACHIEVEMENTS, $clientManifest),
            ClassicPresence::ofIdentifier(ClientHistory::classic(
                $this->contents(self::ACHIEVEMENTS, $clientManifest->classic),
                new ExpansionId(ExpansionId::WRATH_OF_THE_LICH_KING),
            )),
            DeclaredExpansions::ofCategories(
                $latest,
                $this->table(self::ACHIEVEMENTS, $latest)->integers('Category'),
                AchievementCategoryExpansions::of($categories->texts('Name_lang'), $categories->integers('Parent')),
            ),
        )->evidence();
    }

    /**
     * @return array<int, BlizzardEvidence>
     */
    private function appearances(ClientManifest $clientManifest): array
    {
        $latest = $clientManifest->latestRetail();
        $items = $this->table(self::APPEARANCE_ITEMS, $latest)->groups('ItemAppearanceID', 'ItemID');

        return new ClientDating(
            $this->retail(self::APPEARANCES, $clientManifest),
            ClassicPresence::ofItems(ClientHistory::classic($this->contents(self::APPEARANCE_ITEMS, $clientManifest->classic, 'ItemID')), $items),
            DeclaredExpansions::ofItems($latest, $items, $this->table(self::ITEMS, $latest)->integers('ExpansionID')),
        )->evidence();
    }

    /**
     * @return array<int, BlizzardEvidence>
     */
    private function bySpell(ClientManifest $clientManifest, ClientHistory $spells, string $table, string $spellColumn): array
    {
        return new ClientDating(
            $this->retail($table, $clientManifest),
            ClassicPresence::ofSpell($spells, $this->table($table, $clientManifest->latestRetail())->integers($spellColumn)),
        )->evidence();
    }

    private function retail(string $table, ClientManifest $clientManifest): ClientHistory
    {
        return ClientHistory::retail($this->contents($table, $clientManifest->retail));
    }

    /**
     * @param  list<ClientVersion>  $versions
     * @return list<ClientContents>
     */
    private function contents(string $table, array $versions, string $column = 'ID'): array
    {
        return array_map(
            fn (ClientVersion $clientVersion): ClientContents => new ClientContents(
                $clientVersion,
                $this->table($table, $clientVersion)->identifiers($column),
            ),
            $versions,
        );
    }

    private function table(string $table, ClientVersion $clientVersion): ClientTable
    {
        return new ClientTable($table, $this->wagoClient->fetchArchive($table, $clientVersion->value));
    }
}
