<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Application\StorefrontTabs;

return static function(callable $check, callable $throws): void {
    // The unit runner promotes warnings to exceptions: compound input must
    // never be string-cast, including on a failed POST's redirect path.
    foreach ([null, [], ['sell'], new stdClass(), true, 1, 1.5, '', 'unknown', "browse\r\nLocation: /", 'https://example.test/'] as $input) {
        $check(StorefrontTabs::market($input) === 'browse', 'Invalid market tab safely falls back');
        $check(StorefrontTabs::webshop($input, [], true) === 'catalog', 'Invalid webshop tab safely falls back');
    }
    foreach (['browse', 'sell', 'my_listings'] as $tab) {
        $check(StorefrontTabs::market($tab) === $tab, 'Known market tabs remain available');
    }
    foreach (['catalog', 'packages', 'custom', 'orders'] as $tab) {
        $check(StorefrontTabs::webshop($tab, [], true) === $tab, 'Known authenticated webshop tabs remain available');
    }
    $check(StorefrontTabs::webshop('orders', [], false) === 'catalog', 'Guest selection cannot fall back to account orders');
    $settings = ['enable_catalog' => 0, 'enable_packages' => '0', 'enable_custom_maker' => false];
    foreach ([null, 'orders', 'catalog', []] as $input) {
        $check(StorefrontTabs::webshop($input, $settings, false) === null, 'All public tabs disabled yields explicit unavailable state');
        $check(StorefrontTabs::webshop($input, $settings, true) === 'orders', 'Authenticated order history remains available');
    }
    $settings['enable_packages'] = '1';
    $check(StorefrontTabs::webshop('catalog', $settings, false) === 'packages', 'First enabled public tab is selected');
    $check(StorefrontTabs::webshop('custom', $settings, true) === 'packages', 'Disabled tabs use enabled public fallback');
    $check(StorefrontTabs::webshop('orders', $settings, true) === 'orders', 'Explicit order history selection is retained');
    $check(StorefrontTabs::webshop(null, ['enable_catalog' => null], false) === 'catalog', 'Legacy unset/null switches still enable a tab');

    $root = dirname(__DIR__, 3);
    $market = (string)file_get_contents($root . '/modules/usercp/itemmarket.php');
    $webshop = (string)file_get_contents($root . '/modules/usercp/webshop.php');
    $check(strpos($market, 'StorefrontTabs::market($_POST[\'return_tab\'] ?? null)') !== false, 'Market error redirect uses validated tab');
    $check(strpos($webshop, 'StorefrontTabs::select($_POST[\'return_tab\'] ?? null') !== false, 'Webshop error redirect uses validated tab');
    $check(strpos($webshop, 'StorefrontTabs::webshop($_GET[\'tab\'] ?? null, $webshopSettings, $username !== null)') !== false, 'Page uses shared guest-aware tab selection');
    $check(strpos($webshop, "throw new \\DomainException('Unknown webshop action.');") !== false, 'Unsupported webshop actions are explicit refusals');
};