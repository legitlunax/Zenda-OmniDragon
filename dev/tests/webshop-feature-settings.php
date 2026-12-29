<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use ZendaMod\CommerceCore\Config\WebshopSettings;

$checks = 0;
$check = static function (bool $condition, string $message) use (&$checks): void {
    if (!$condition) { throw new RuntimeException('FAIL: ' . $message); }
    ++$checks;
};
$path = tempnam(sys_get_temp_dir(), 'ws-features-');
if ($path === false) { throw new RuntimeException('Unable to create isolated settings fixture.'); }
try {
    file_put_contents($path, '<settings><shop_title>Existing shop</shop_title></settings>');
    $settings = WebshopSettings::read($path);
    foreach (['enable_catalog', 'enable_packages', 'enable_custom_maker'] as $key) {
        $check($settings[$key] === '1', $key . ' remains enabled for existing installations.');
        $check(in_array($key, WebshopSettings::BOOLEAN, true), $key . ' is validated as a boolean.');
        $settings[$key] = '0';
        WebshopSettings::write($path, $settings);
        $settings = WebshopSettings::read($path);
        $check($settings[$key] === '0', $key . ' persists disabled.');
        $check($settings['shop_title'] === 'Existing shop', 'Saving feature flags preserves other settings.');
        $settings[$key] = '1';
        WebshopSettings::write($path, $settings);
        $check(WebshopSettings::read($path)[$key] === '1', $key . ' can be re-enabled.');
    }
} finally {
    unlink($path);
}
echo "PASS: {$checks} Webshop feature settings checks. No installed configuration changed.\n";