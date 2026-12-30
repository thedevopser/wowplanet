<?php

declare(strict_types=1);

namespace App\Infrastructure\Expansion;

/**
 * The functions ATT builds the elements of the catalogue with. Their first argument is an
 * achievement, a quest, a spell for the recipes and the mounts, an item appearance source or a
 * pet species.
 */
enum AttConstructor: string
{
    case Achievement = 'CreateAchievement';

    case GuildAchievement = 'CreateGuildAchievement';

    case Quest = 'CreateQuest';

    case CharacterUnlockQuest = 'CreateCharacterUnlockQuest';

    case HiddenQuest = 'CreateHQT';

    case BonusReputationQuest = 'CreateHQTBonusRep';

    case Recipe = 'CreateRecipe';

    case ItemSource = 'CreateItemSource';

    case Mount = 'CreateMount';

    case Species = 'CreateSpecies';
}
