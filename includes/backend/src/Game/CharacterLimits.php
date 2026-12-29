<?php
declare(strict_types=1);
namespace WebEngine\Backend\Game;

/** Distinguish the saved gameplay ceiling from the existing allocation batch limit. */
final class CharacterLimits
{
    public const ALLOCATION_MAXIMUM = 32767;
    public const CONFIGURATION_MAXIMUM = 65535;

    public static function maximum(array $configuration): int
    {
        $value = $configuration['actions']['addstats']['max_stats'] ?? self::ALLOCATION_MAXIMUM;
        return max(1, min(self::CONFIGURATION_MAXIMUM, (int)$value));
    }

    public static function allocation(int $current, array $settings): int
    {
        return max(0, min(self::ALLOCATION_MAXIMUM, (int)($settings['max_stats'] ?? self::ALLOCATION_MAXIMUM) - $current));
    }
}
