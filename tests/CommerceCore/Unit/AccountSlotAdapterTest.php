<?php
declare(strict_types=1);

use WebEngine\Backend\Database\Universal\AccountSlotAdapter;

return static function(callable $check, callable $throws): void {
    // 1. Classical 5-slot schema (DarksTeam, Kayito97k, SPK, ssemu)
    $classicCols = [
        'Id' => ['COLUMN_NAME' => 'Id', 'DATA_TYPE' => 'varchar'],
        'GameID1' => ['COLUMN_NAME' => 'GameID1', 'DATA_TYPE' => 'varchar'],
        'GameID2' => ['COLUMN_NAME' => 'GameID2', 'DATA_TYPE' => 'varchar'],
        'GameID3' => ['COLUMN_NAME' => 'GameID3', 'DATA_TYPE' => 'varchar'],
        'GameID4' => ['COLUMN_NAME' => 'GameID4', 'DATA_TYPE' => 'varchar'],
        'GameID5' => ['COLUMN_NAME' => 'GameID5', 'DATA_TYPE' => 'varchar'],
        'GameIDC' => ['COLUMN_NAME' => 'GameIDC', 'DATA_TYPE' => 'varchar'],
    ];

    $schema5 = AccountSlotAdapter::inspectSchema($classicCols);
    $check($schema5['slot_count'] === 5, 'Classic schema discovers exactly 5 slots');
    $check(!$schema5['has_indexes'], 'Classic schema has no character index slots');
    $check(!$schema5['has_account_index'], 'Classic schema has no AccountIndex');
    $check($schema5['active_column'] === 'GameIDC', 'Classic schema identifies GameIDC active column');

    // 2. Modern 10-slot schema (MSPro, MuOnline31, MuOnline97D)
    $modernCols = [
        'Id' => 'Id',
        'GameID1' => 'GameID1', 'GameID2' => 'GameID2', 'GameID3' => 'GameID3', 'GameID4' => 'GameID4', 'GameID5' => 'GameID5',
        'GameID6' => 'GameID6', 'GameID7' => 'GameID7', 'GameID8' => 'GameID8', 'GameID9' => 'GameID9', 'GameID10' => 'GameID10',
        'GameIDC' => 'GameIDC',
    ];
    $schema10 = AccountSlotAdapter::inspectSchema($modernCols);
    $check($schema10['slot_count'] === 10, 'Modern schema discovers exactly 10 slots');
    $check(!$schema10['has_indexes'], 'Modern S6 schema has no character index slots');

    // 3. Season 21 10-slot dual-identity schema (MuDevS21)
    $s21Cols = $modernCols;
    for ($i = 1; $i <= 10; $i++) {
        $s21Cols['CharacterIndex_' . $i] = 'CharacterIndex_' . $i;
    }
    $s21Cols['AccountIndex'] = 'AccountIndex';
    $schemaS21 = AccountSlotAdapter::inspectSchema($s21Cols);
    $check($schemaS21['slot_count'] === 10, 'Season 21 schema discovers 10 slots');
    $check($schemaS21['has_indexes'] === true, 'Season 21 schema discovers CharacterIndex slots');
    $check($schemaS21['has_account_index'] === true, 'Season 21 schema discovers AccountIndex');
    $check(count($schemaS21['index_slots']) === 10, 'Season 21 schema has 10 CharacterIndex slot columns');

    // 4. Parse row data
    $row5 = [
        'Id' => 'Tester',
        'GameID1' => 'Hero',
        'GameID2' => 'Wizard',
        'GameID3' => '',
        'GameID4' => null,
        'GameID5' => 'Elf',
        'GameIDC' => 'Hero',
    ];
    $parsed5 = AccountSlotAdapter::parseRow($row5, $schema5);
    $check($parsed5['count'] === 3, 'Parsed row has 3 active characters');
    $check($parsed5['empty_slots'] === [3, 4], 'Slots 3 and 4 are detected as empty');
    $check($parsed5['active'] === 'Hero', 'Active character is Hero');

    // 5. Plan Assignment on 5-slot schema
    $planAssign = AccountSlotAdapter::planAssignment($parsed5, $schema5, 'DarkLord');
    $check($planAssign['slot'] === 3, 'Assignment plans target slot 3 (first empty)');
    $check($planAssign['updates'] === ['GameID3' => 'DarkLord'], 'Assignment updates GameID3');

    // 6. Duplicate character assignment rejected
    $throws(static function() use ($parsed5, $schema5) {
        AccountSlotAdapter::planAssignment($parsed5, $schema5, 'Hero');
    }, 'Duplicate character name on account rejected', DomainException::class);

    // 7. Full account assignment rejected
    $fullRow = [
        'GameID1' => 'C1', 'GameID2' => 'C2', 'GameID3' => 'C3', 'GameID4' => 'C4', 'GameID5' => 'C5',
    ];
    $parsedFull = AccountSlotAdapter::parseRow($fullRow, $schema5);
    $throws(static function() use ($parsedFull, $schema5) {
        AccountSlotAdapter::planAssignment($parsedFull, $schema5, 'C6');
    }, 'Assignment to full account rejected with max slot message', DomainException::class);

    // 8. Season 21 Assignment with CharacterIndex
    $rowS21 = [
        'GameID1' => 'S21Hero', 'CharacterIndex_1' => '9223372036854770001',
        'GameID2' => '', 'CharacterIndex_2' => '0',
    ];
    for ($i = 3; $i <= 10; $i++) {
        $rowS21['GameID' . $i] = '';
        $rowS21['CharacterIndex_' . $i] = '0';
    }
    $parsedS21 = AccountSlotAdapter::parseRow($rowS21, $schemaS21);
    $check($parsedS21['count'] === 1, 'Season 21 parsed row has 1 character');
    $check($parsedS21['empty_slots'][0] === 2, 'First empty slot on Season 21 is slot 2');

    $planS21 = AccountSlotAdapter::planAssignment($parsedS21, $schemaS21, 'S21New', '9223372036854770002');
    $check($planS21['slot'] === 2, 'Assigned to slot 2');
    $check($planS21['updates']['GameID2'] === 'S21New', 'GameID2 updated with character name');
    $check($planS21['updates']['CharacterIndex_2'] === '9223372036854770002', 'CharacterIndex_2 updated with stable index');

    // 9. Plan Removal
    $planRemove = AccountSlotAdapter::planRemoval($parsed5, $schema5, 'Hero');
    $check($planRemove['slot'] === 1, 'Hero found in slot 1');
    $check($planRemove['updates']['GameID1'] === null, 'GameID1 set to null');
    $check($planRemove['updates']['GameIDC'] === null, 'Active character GameIDC cleared when active character is removed');

    // 10. Non-existent character removal rejected
    $throws(static function() use ($parsed5, $schema5) {
        AccountSlotAdapter::planRemoval($parsed5, $schema5, 'NonExistent');
    }, 'Removing non-existent character throws DomainException', DomainException::class);

    // 11. Extract Character Names
    $extracted5 = AccountSlotAdapter::extractCharacterNames($row5);
    $check($extracted5 === ['Hero', 'Wizard', 'Elf'], 'extractCharacterNames correctly extracts names in slot order');

    $extractedS21 = AccountSlotAdapter::extractCharacterNames($rowS21);
    $check($extractedS21 === ['S21Hero'], 'extractCharacterNames extracts from Season 21 row');
};
