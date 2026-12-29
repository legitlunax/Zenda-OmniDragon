<?php
declare(strict_types=1);

use WebEngine\Backend\Commerce\ShopOptions;

return static function(callable $check, callable $throws): void {
    $cases = [
        [[], [7, 15, 30, 60, 90, 365], 100],
        [['vip_durations' => null, 'coins_max_multiplier' => null], [7, 15, 30, 60, 90, 365], 100],
        [['vip_durations' => '30', 'coins_max_multiplier' => 0], [7, 15, 30, 60, 90, 365], 100],
        [['vip_durations' => [], 'coins_max_multiplier' => -5], [30], 100],
        [['vip_durations' => [0, -7, 'invalid'], 'coins_max_multiplier' => 'invalid'], [30], 100],
        [['vip_durations' => [90, '7', 30, 7, 0, -1], 'coins_max_multiplier' => '12'], [7, 7, 30, 90], 12],
    ];

    // Autoload both historical names, but never construct their database services.
    foreach (['VIPShop', 'VoteShop'] as $class) {
        $reflection = new ReflectionClass($class);
        $shop = $reflection->newInstanceWithoutConstructor();
        $configuration = $reflection->getProperty('_config');
        $configuration->setAccessible(true);
        foreach ($cases as [$input, $durations, $multiplier]) {
            $configuration->setValue($shop, $input);
            $check($shop->vipDurations() === $durations, $class . ' preserves legacy durations');
            $check($shop->coinMaxMultiplier() === $multiplier, $class . ' preserves legacy multiplier');
            $check(ShopOptions::vipDurations($input) === $durations, 'Backend durations match legacy API');
            $check(ShopOptions::coinMaxMultiplier($input) === $multiplier, 'Backend multiplier matches legacy API');
        }
    }
};