<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

/**
 * Universal AccountCharacter Slot Adapter.
 *
 * Handles dynamic character slot detection, reading, allocation, and transferring
 * across 5-slot classic (GameID1..5), 10-slot modern (GameID1..10), and
 * Season 21 dual-identity (GameID1..10 + CharacterIndex_1..10) schemas.
 */
final class AccountSlotAdapter
{
    /**
     * Inspect column metadata of an AccountCharacter table to discover supported slots.
     *
     * @param array<string, mixed> $columns Keyed by column name (case-insensitive or exact)
     * @return array{slot_count: int, slots: array<int, string>, index_slots: array<int, string>, has_indexes: bool, has_account_index: bool, active_column: ?string}
     */
    public static function inspectSchema(array $columns): array
    {
        $normalized = [];
        foreach ($columns as $name => $meta) {
            if (is_array($meta)) {
                $colName = (string)($meta['COLUMN_NAME'] ?? $meta['column_name'] ?? $name);
            } elseif (is_numeric($name) && is_string($meta)) {
                $colName = $meta;
            } else {
                $colName = (string)$name;
            }
            $normalized[strtolower($colName)] = $colName;
        }

        $slots = [];
        $indexSlots = [];
        for ($i = 1; $i <= 50; $i++) {
            $gameIdKey = 'gameid' . $i;
            $slotUnderscore = 'slot_' . $i;
            $slotPlain = 'slot' . $i;
            if (isset($normalized[$gameIdKey])) {
                $slots[$i] = $normalized[$gameIdKey];
            } elseif (isset($normalized[$slotUnderscore])) {
                $slots[$i] = $normalized[$slotUnderscore];
            } elseif (isset($normalized[$slotPlain])) {
                $slots[$i] = $normalized[$slotPlain];
            }

            $charIdxKey = 'characterindex_' . $i;
            $charIdxPlain = 'characterindex' . $i;
            if (isset($normalized[$charIdxKey])) {
                $indexSlots[$i] = $normalized[$charIdxKey];
            } elseif (isset($normalized[$charIdxPlain])) {
                $indexSlots[$i] = $normalized[$charIdxPlain];
            }
        }

        ksort($slots, SORT_NUMERIC);
        ksort($indexSlots, SORT_NUMERIC);

        $activeCol = $normalized['gameidc'] ?? $normalized['selectedchar'] ?? $normalized['active_slot'] ?? $normalized['activechar'] ?? null;
        $hasAccountIdx = isset($normalized['accountindex']);

        return [
            'slot_count' => count($slots),
            'slots' => $slots,
            'index_slots' => $indexSlots,
            'has_indexes' => !empty($indexSlots),
            'has_account_index' => $hasAccountIdx,
            'active_column' => $activeCol,
        ];
    }

    /**
     * Parse an AccountCharacter database row according to inspected slot schema.
     *
     * @param array<string, mixed> $row Raw database row
     * @param array<string, mixed> $schema Result from inspectSchema()
     * @return array{slots: array<int, ?string>, indexes: array<int, ?string>, active: ?string, count: int, max_slots: int, empty_slots: array<int, int>}
     */
    public static function parseRow(array $row, array $schema): array
    {
        $slots = [];
        $indexes = [];
        $emptySlots = [];
        $count = 0;

        foreach ($schema['slots'] as $num => $col) {
            $val = isset($row[$col]) ? trim((string)$row[$col]) : '';
            $slots[$num] = $val !== '' ? $val : null;

            $idxVal = null;
            if (!empty($schema['index_slots'][$num]) && isset($row[$schema['index_slots'][$num]])) {
                $rawIdx = trim((string)$row[$schema['index_slots'][$num]]);
                if ($rawIdx !== '' && $rawIdx !== '0' && $rawIdx !== '-1') {
                    $idxVal = $rawIdx;
                }
            }
            $indexes[$num] = $idxVal;

            if ($slots[$num] === null && ($idxVal === null || empty($schema['has_indexes']))) {
                $emptySlots[] = $num;
            } else {
                $count++;
            }
        }

        $active = null;
        if (!empty($schema['active_column']) && isset($row[$schema['active_column']])) {
            $act = trim((string)$row[$schema['active_column']]);
            if ($act !== '') {
                $active = $act;
            }
        }

        return [
            'slots' => $slots,
            'indexes' => $indexes,
            'active' => $active,
            'count' => $count,
            'max_slots' => $schema['slot_count'],
            'empty_slots' => $emptySlots,
        ];
    }

    /**
     * Extract non-empty character names in slot order from an AccountCharacter row.
     *
     * @param array<string, mixed> $row
     * @return array<int, string>
     */
    public static function extractCharacterNames(array $row): array
    {
        $schema = self::inspectSchema(array_keys($row));
        $parsed = self::parseRow($row, $schema);
        $names = [];
        foreach ($parsed['slots'] as $name) {
            if ($name !== null && $name !== '') {
                $names[] = $name;
            }
        }
        return $names;
    }

    /**
     * Find slot number occupied by a specific character name.
     *
     * @param array<int, ?string> $slots
     * @param string $characterName
     * @return int|null Slot number or null if not found
     */
    public static function findCharacterSlot(array $slots, string $characterName): ?int
    {
        foreach ($slots as $num => $name) {
            if ($name !== null && strcasecmp($name, $characterName) === 0) {
                return $num;
            }
        }
        return null;
    }

    /**
     * Plan updates needed to assign a character to the first available slot.
     *
     * @param array<string, mixed> $parsed Result of parseRow()
     * @param array<string, mixed> $schema Result of inspectSchema()
     * @param string $characterName
     * @param string|null $characterIndex
     * @return array{slot: int, updates: array<string, mixed>}
     * @throws \DomainException If no empty slots are available or character already occupies a slot
     */
    public static function planAssignment(array $parsed, array $schema, string $characterName, ?string $characterIndex = null): array
    {
        if (self::findCharacterSlot($parsed['slots'], $characterName) !== null) {
            throw new \DomainException('The account already contains a character with this name.');
        }

        if (empty($parsed['empty_slots'])) {
            throw new \DomainException('The account has no empty character slots (maximum ' . $parsed['max_slots'] . ').');
        }

        $targetSlot = $parsed['empty_slots'][0];
        $colName = $schema['slots'][$targetSlot];
        $updates = [$colName => $characterName];

        if ($characterIndex !== null && !empty($schema['index_slots'][$targetSlot])) {
            $updates[$schema['index_slots'][$targetSlot]] = $characterIndex;
        }

        return [
            'slot' => $targetSlot,
            'updates' => $updates,
        ];
    }

    /**
     * Plan updates needed to remove a character from its slot.
     *
     * @param array<string, mixed> $parsed Result of parseRow()
     * @param array<string, mixed> $schema Result of inspectSchema()
     * @param string $characterName
     * @param array<string, mixed> $columnDefaults Optional column defaults/nullability from INFORMATION_SCHEMA
     * @return array{slot: int, updates: array<string, mixed>}
     * @throws \DomainException If character is not found in account
     */
    public static function planRemoval(array $parsed, array $schema, string $characterName, array $columnDefaults = []): array
    {
        $slot = self::findCharacterSlot($parsed['slots'], $characterName);
        if ($slot === null) {
            throw new \DomainException('Character not found in account slots.');
        }

        $colName = $schema['slots'][$slot];
        $updates = [$colName => null]; // Set slot to NULL or empty

        if (!empty($schema['index_slots'][$slot])) {
            $idxCol = $schema['index_slots'][$slot];
            $updates[$idxCol] = 0; // Reset index to 0 or default
        }

        if (!empty($schema['active_column']) && isset($parsed['active']) && strcasecmp($parsed['active'], $characterName) === 0) {
            $updates[$schema['active_column']] = null;
        }

        return [
            'slot' => $slot,
            'updates' => $updates,
        ];
    }
}
