<?php

declare(strict_types=1);

use App\Domain\ValueObjects\AttEvidence;
use App\Infrastructure\Expansion\AttCategory;
use App\Infrastructure\Expansion\AttConstructor;
use App\Infrastructure\Reference\Exceptions\MalformedSourceException;

const ATT_HEADER = "---@diagnostic disable: deprecated\nlocal appName, _ = ...\n_.AddEventHandler(\"OnBuildDataCache\", function(categories)\nlocal ach,cq,gach,h,hqt,hqtbr,mnt,p,q,r,s=_.CreateAchievement,_.CreateCharacterUnlockQuest,_.CreateGuildAchievement,_.CreateCustomHeader,_.CreateHQT,_.CreateHQTBonusRep,_.CreateMount,_.CreateSpecies,_.CreateQuest,_.CreateRecipe,_.CreateItemSource;\ncategories.Zones=\n";

/**
 * @return array<int, int|null>
 */
function attPatches(string $body, AttConstructor $attConstructor): array
{
    $elements = new AttCategory('Zones', ATT_HEADER.$body."\nend)\n")->elements();

    return array_map(fn (AttEvidence $attEvidence): ?int => $attEvidence->patch, $elements[$attConstructor->value] ?? []);
}

test('an element takes its own patch, or the one of its nearest dated parent', function (): void {
    $lua = 'h(-732,{awp=30002,g={ach(973),h(-1,{g={ach(974,{awp=40003,g={q(5)}}),ach(975)}}),q(6,{awp=70003})}})';

    expect(attPatches($lua, AttConstructor::Achievement))->toBe([973 => 30002, 974 => 40003, 975 => 30002])
        ->and(attPatches($lua, AttConstructor::Quest))->toBe([5 => 40003, 6 => 70003]);
});

test('an element without any dated parent is known without a patch', function (): void {
    expect(attPatches('h(-1,{g={q(7),h(-2,{awp=40003}),q(8)}})', AttConstructor::Quest))->toBe([7 => null, 8 => null]);
});

test('an element met twice keeps its oldest patch', function (): void {
    expect(attPatches('h(-1,{g={q(7,{awp=70300}),q(7),q(7,{awp=40003}),q(7,{awp=50004})}})', AttConstructor::Quest))->toBe([7 => 40003]);
});

test('the parentheses and the quotes of a text are not read', function (): void {
    expect(attPatches('h(-1,{awp=30002,name="q(1) \" ) awp=70003",g={q(2)}})', AttConstructor::Quest))->toBe([2 => 30002]);
});

test('each kind of element is told by the function that builds it, whatever its alias', function (): void {
    $lua = "local q,h=_.CreateMount,_.CreateCustomHeader;\ncategories.X=h(-1,{awp=30002,g={q(458)}})\n";
    $elements = new AttCategory('Zones', $lua)->elements();

    expect(array_keys($elements))->toBe([AttConstructor::Mount->value])
        ->and($elements[AttConstructor::Mount->value][458]->filing)->toBe(['Zones']);
});

test('every kind the catalogue holds is read, and the others are left out', function (): void {
    $lua = 'h(-1,{awp=30002,g={ach(1),hqt(2),mnt(3),p(4),q(5),r(6),s(7,70),cq(10),hqtbr(11),gach(12),i(8),crit(9)}})';

    expect(array_map(fn (AttConstructor $attConstructor): array => array_keys(attPatches($lua, $attConstructor)), AttConstructor::cases()))
        ->toBe([[1], [12], [5], [10], [2], [11], [6], [7], [3], [4]]);
});

test('a file that cannot be read whole is refused by name', function (string $lua, string $message): void {
    expect(fn (): array => new AttCategory('Zones', $lua)->elements())->toThrow(MalformedSourceException::class, $message);
})->with([
    'no function declared' => ["categories.Zones=h(-1,{g={q(5)}})\n", 'Zones'],
    'as many names as functions' => ["local q,r=_.CreateQuest;\nq(5)\n", 'Zones'],
    'cut before the end' => [ATT_HEADER.'h(-1,{awp=30002,g={q(5)', 'Zones'],
    'closed too often' => [ATT_HEADER.'h(-1,{g={q(5)}}))) end)', 'Zones'],
    'a patch of no released expansion' => [ATT_HEADER.'h(-1,{awp=130000,g={q(5)}}) end)', 'Zones'],
]);
