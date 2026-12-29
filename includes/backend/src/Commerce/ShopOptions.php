<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce;

/** Pure legacy store options shared by the paid and community shops. */
final class ShopOptions
{
    public static function coinMaxMultiplier(array $configuration): int
    {
        $max = (int)($configuration['coins_max_multiplier'] ?? 100);
        return $max > 0 ? $max : 100;
    }

    /** Preserve legacy coercion, duplicate durations and fallback ordering. */
    public static function vipDurations(array $configuration): array
    {
        $durations = is_array($configuration['vip_durations'] ?? null)
            ? $configuration['vip_durations'] : [7, 15, 30, 60, 90, 365];
        $list = [];
        foreach ($durations as $days) {
            $days = (int)$days;
            if ($days > 0) $list[] = $days;
        }
        sort($list);
        return count($list) ? $list : [30];
    }
}