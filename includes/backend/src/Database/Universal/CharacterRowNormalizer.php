<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

/**
 * Shared character-row coercion.
 *
 * Every registered compatibility adapter performs exactly this coercion, so it
 * lives here once instead of being restated per adapter. It is a transport-level
 * type fix, not emulator behavior: an unmapped server family still receives it,
 * but is never attributed to another emulator's adapter.
 */
final class CharacterRowNormalizer
{
    private const NUMERIC_FIELDS = [
        'class', 'level', 'zen', 'resets', 'grand_resets', 'levelup_points',
        'strength', 'agility', 'vitality', 'energy', 'leadership',
        'pk_kills', 'pk_level', 'pk_time',
        'map_number', 'map_x', 'map_y',
        'master_level', 'master_points',
    ];

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function normalize(array $row): array
    {
        foreach (self::NUMERIC_FIELDS as $field) {
            if (isset($row[$field]) && is_numeric($row[$field])) {
                $row[$field] = (int)$row[$field];
            }
        }
        return $row;
    }
}
