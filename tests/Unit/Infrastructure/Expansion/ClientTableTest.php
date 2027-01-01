<?php

declare(strict_types=1);

use App\Infrastructure\Expansion\ClientTable;
use App\Infrastructure\Reference\Exceptions\MalformedSourceException;
use App\Infrastructure\Reference\Exceptions\MissingColumnException;

test('the identifiers of a table are read from their column, wherever it stands', function (): void {
    expect(new ClientTable('QuestV2', "UniqueBitFlag,ID\n10,3\n11,7\n")->identifiers())->toBe([3 => true, 7 => true])
        ->and(new ClientTable('ItemModifiedAppearance', "ID,ItemID\n1,25\n2,25\n")->identifiers('ItemID'))->toBe([25 => true]);
});

test('a column is read by the identifier of its row, negative values included', function (): void {
    expect(new ClientTable('ItemSparse', "ID,ExpansionID\n17,6\n18,-3\n")->integers('ExpansionID'))->toBe([17 => 6, 18 => -3]);
});

test('a text keeps its commas and its line breaks to itself', function (): void {
    $table = new ClientTable('Achievement', "Description_lang,ID,Title_lang\n\"Two\nlines, a comma\",6,\"Level \"\"10\"\"\"\n,7,Next\n");

    expect($table->identifiers())->toBe([6 => true, 7 => true])
        ->and($table->texts('Title_lang'))->toBe([6 => 'Level "10"', 7 => 'Next']);
});

test('rows that share a key are grouped under it', function (): void {
    expect(new ClientTable('ItemModifiedAppearance', "ID,ItemID,ItemAppearanceID\n1,25,154\n2,17,153\n3,26,154\n")->groups('ItemAppearanceID', 'ItemID'))
        ->toBe([154 => [25, 26], 153 => [17]]);
});

test('a table without the column asked for is refused', function (): void {
    expect(fn (): array => new ClientTable('QuestV2', "<html>\nerror\n")->identifiers())->toThrow(MissingColumnException::class)
        ->and(fn (): array => new ClientTable('Mount', "ID\n1\n")->integers('SourceSpellID'))->toThrow(MissingColumnException::class);
});

test('a table that holds no usable value is refused', function (string $csv): void {
    expect(fn (): array => new ClientTable('Mount', $csv)->integers('SourceSpellID'))->toThrow(MalformedSourceException::class);
})->with([
    'header alone' => ["ID,SourceSpellID\n"],
    'text for an identifier' => ["ID,SourceSpellID\nabc,1\n"],
    'negative identifier' => ["ID,SourceSpellID\n-1,1\n"],
    'text for a value' => ["ID,SourceSpellID\n1,1.5\n"],
    'no value' => ["ID,SourceSpellID\n1,\n"],
    'a short line' => ["ID,SourceSpellID\n1\n"],
    'a blank line' => ["ID,SourceSpellID\n1,1\n\n2,2\n"],
]);
