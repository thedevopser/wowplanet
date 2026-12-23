<?php

declare(strict_types=1);

use App\Domain\Services\ObtainingSources;
use App\Domain\ValueObjects\ObtainingSource;

it('files each curated source under the way it is obtained', function (string $source, ObtainingSource $obtainingSource): void {
    expect(ObtainingSources::main([$source => 1]))->toBe([$obtainingSource]);
})->with([
    ['Vendor', ObtainingSource::Vendor],
    ['Neighbourhood Vendor', ObtainingSource::Vendor],
    ['Class Hall Vendors', ObtainingSource::Vendor],
    ['Achievement', ObtainingSource::Achievement],
    ['Class Hall Achievements', ObtainingSource::Achievement],
    ['Quest', ObtainingSource::Quest],
    ['Night Fae Quest', ObtainingSource::Quest],
    ['Reputation', ObtainingSource::Reputation],
    ['Paragon Reputation', ObtainingSource::Reputation],
    ['Renown', ObtainingSource::Reputation],
    ['Renown: Silvermoon Court', ObtainingSource::Reputation],
    ['Kyrian Renown', ObtainingSource::Reputation],
    ['Raid Drop', ObtainingSource::RaidDrop],
    ['Dungeon Drop', ObtainingSource::DungeonDrop],
    ['Rare Spawn', ObtainingSource::RareCreature],
    ['Rare', ObtainingSource::RareCreature],
    ['World Boss', ObtainingSource::RareCreature],
    ['Treasure', ObtainingSource::Treasure],
    ['World Drop', ObtainingSource::WorldDrop],
    ['World Drop: Kalimdor', ObtainingSource::WorldDrop],
    ['Zone Drop', ObtainingSource::WorldDrop],
    ['Inscription', ObtainingSource::Profession],
    ['Blacksmithing', ObtainingSource::Profession],
    ['Fishing', ObtainingSource::Profession],
    ['Vicious Saddle', ObtainingSource::Pvp],
    ['Gladiator', ObtainingSource::Pvp],
    ['Blizzard Store', ObtainingSource::Store],
    ['Trading Post', ObtainingSource::TradingPost],
    ['Trading Post Originals', ObtainingSource::TradingPost],
    ['Darkmoon Faire', ObtainingSource::WorldEvent],
    ["Hallow's End", ObtainingSource::WorldEvent],
    ['Pet Charm', ObtainingSource::PetBattle],
    ['Timewalking', ObtainingSource::Timewalking],
    ['Delves', ObtainingSource::Delve],
    ["Collector's Edition", ObtainingSource::Promotion],
]);

it('knows no way of obtaining a source it cannot file', function (string $source): void {
    expect(ObtainingSources::main([$source => 40]))->toBe([]);
})->with(['Undiscovered Sources', 'Remix: Legion', 'Unknown', '']);

it('adds up the sources filed under the same way of obtaining', function (): void {
    expect(ObtainingSources::main(['Quest' => 6, 'Vendor' => 3, 'Neighbourhood Vendor' => 5]))
        ->toBe([ObtainingSource::Vendor, ObtainingSource::Quest]);
});

it('keeps the three ways that bring the most items, the largest first', function (): void {
    expect(ObtainingSources::main([
        'Treasure' => 2,
        'Raid Drop' => 9,
        'Achievement' => 4,
        'Vendor' => 7,
        'Undiscovered Sources' => 50,
    ]))->toBe([ObtainingSource::RaidDrop, ObtainingSource::Vendor, ObtainingSource::Achievement]);
});

it('breaks a tie in a stable order, whatever the order of the counts', function (): void {
    expect(ObtainingSources::main(['Quest' => 3, 'Vendor' => 3]))->toBe([ObtainingSource::Vendor, ObtainingSource::Quest])
        ->and(ObtainingSources::main(['Vendor' => 3, 'Quest' => 3]))->toBe([ObtainingSource::Vendor, ObtainingSource::Quest]);
});

it('ignores a source that brings no item', function (): void {
    expect(ObtainingSources::main(['Vendor' => 0, 'Quest' => 1]))->toBe([ObtainingSource::Quest]);
});

it('refuses a negative count', function (): void {
    ObtainingSources::main(['Vendor' => -1]);
})->throws(InvalidArgumentException::class, 'Source "Vendor" cannot bring -1 items.');
