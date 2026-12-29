<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Application;

/** Pure navigation rules shared by the storefront pages and error redirects. */
final class StorefrontTabs
{
    public static function select($requested, array $allowed, string $fallback): string
    {
        return is_string($requested) && in_array($requested, $allowed, true) ? $requested : $fallback;
    }

    public static function market($requested): string
    {
        return self::select($requested, ['browse', 'sell', 'my_listings'], 'browse');
    }

    /** No public tab means a visitor must see an unavailable state, not orders. */
    public static function webshop($requested, array $settings, bool $authenticated): ?string
    {
        $public = [];
        foreach (['catalog' => 'enable_catalog', 'packages' => 'enable_packages', 'custom' => 'enable_custom_maker'] as $tab => $setting) {
            if (!isset($settings[$setting]) || !empty($settings[$setting])) {
                $public[] = $tab;
            }
        }
        $allowed = $authenticated ? array_merge(['orders'], $public) : $public;
        $fallback = $public[0] ?? ($authenticated ? 'orders' : null);
        return $fallback === null ? null : self::select($requested, $allowed, $fallback);
    }
}