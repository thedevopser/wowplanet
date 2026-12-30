<?php

declare(strict_types=1);

namespace App\Infrastructure\Expansion;

use App\Domain\ValueObjects\AttEvidence;
use App\Domain\ValueObjects\ClassifiedType;
use App\Infrastructure\Reference\WagoClient;

/**
 * Reduces ATT to the patch and the files of each element, under the identifiers of the
 * catalogue. ATT knows the recipes and the mounts by their spell, and the appearances by the
 * item that gives them: the latest Retail client tells which element each one is.
 *
 * @phpstan-type ElementsByConstructor array<value-of<AttConstructor>, array<int, AttEvidence>>
 */
final readonly class AttEvidenceBuilder
{
    /**
     * An item without an appearance of its own is filed under this one, which does not exist.
     */
    private const int NO_ELEMENT = 0;

    public function __construct(
        private AttClient $attClient,
        private WagoClient $wagoClient,
    ) {}

    /**
     * @return array<value-of<ClassifiedType>, array<int, AttEvidence>>
     */
    public function build(ClientManifest $clientManifest): array
    {
        $elements = $this->elements($clientManifest->attCommit);
        $of = static fn (AttConstructor $attConstructor): array => $elements[$attConstructor->value] ?? [];

        return [
            ClassifiedType::Quest->value => array_reduce([
                $of(AttConstructor::Quest),
                $of(AttConstructor::CharacterUnlockQuest),
                $of(AttConstructor::HiddenQuest),
                $of(AttConstructor::BonusReputationQuest),
            ], $this->merged(...), []),
            ClassifiedType::Achievement->value => $this->merged($of(AttConstructor::Achievement), $of(AttConstructor::GuildAchievement)),
            ClassifiedType::Appearance->value => $this->translated(
                $of(AttConstructor::ItemSource),
                $this->links($clientManifest, 'ItemModifiedAppearance', 'ItemAppearanceID', 'ID'),
            ),
            ClassifiedType::Mount->value => $this->translated($of(AttConstructor::Mount), $this->links($clientManifest, 'Mount', 'ID', 'SourceSpellID')),
            ClassifiedType::Pet->value => $of(AttConstructor::Species),
            ClassifiedType::Recipe->value => $this->translated($of(AttConstructor::Recipe), $this->links($clientManifest, 'SkillLineAbility', 'ID', 'Spell')),
        ];
    }

    /**
     * @return ElementsByConstructor
     */
    private function elements(string $commit): array
    {
        $elements = [];

        foreach ($this->attClient->categories($commit) as $category) {
            foreach (new AttCategory($category, $this->attClient->category($commit, $category))->elements() as $constructor => $evidence) {
                $elements[$constructor] = $this->merged($elements[$constructor] ?? [], $evidence);
            }
        }

        return $elements;
    }

    /**
     * What ATT calls the elements of the catalogue, by element.
     *
     * @return array<int, list<int>>
     */
    private function links(ClientManifest $clientManifest, string $table, string $element, string $reference): array
    {
        return new ClientTable($table, $this->wagoClient->fetchArchive($table, $clientManifest->latestRetail()->value))->groups($element, $reference);
    }

    /**
     * @param  array<int, AttEvidence>  $evidence
     * @param  array<int, list<int>>  $links
     * @return array<int, AttEvidence>
     */
    private function translated(array $evidence, array $links): array
    {
        $translated = [];
        unset($links[self::NO_ELEMENT]);

        foreach ($links as $element => $references) {
            $known = array_values(array_intersect_key($evidence, array_flip($references)));

            if ($known !== []) {
                $translated[$element] = array_reduce(
                    $known,
                    static fn (AttEvidence $merged, AttEvidence $attEvidence): AttEvidence => $merged->mergedWith($attEvidence),
                    $known[0],
                );
            }
        }

        return $translated;
    }

    /**
     * @param  array<int, AttEvidence>  $known
     * @param  array<int, AttEvidence>  $others
     * @return array<int, AttEvidence>
     */
    private function merged(array $known, array $others): array
    {
        foreach ($others as $identifier => $evidence) {
            $known[$identifier] = isset($known[$identifier]) ? $known[$identifier]->mergedWith($evidence) : $evidence;
        }

        return $known;
    }
}
