<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2) . '/includes/backend/autoload.php';
define('__PATH_TEMPLATE_IMG__', '/templates/default/img/');
define('__BASE_URL__', '/');
function csrf_field(): string { return '<input name="csrf_token" value="fixture">'; }
$source = (string)file_get_contents(dirname(__DIR__, 2) . '/templates/default/inc/webshop.php');
$esc = static function ($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
$start = strpos($source, '$cardImageResolver =');
eval(substr($source, $start, strpos($source, '?>', $start) - $start));
$start = strpos($source, '<section class="mu-market-section" id="webshop-packages">');
$end = strpos($source, '<!-- TAB 3:', $start);
$fragment = substr($source, $start, $end - $start);
$webshopApplication = new class { public function newIdempotencyKey(): string { return 'package-fixture-key'; } };
$tabUrl = static function (string $tab): string { return '/usercp/webshop/?tab=' . $tab; };
$vaults = [['vault_number'=>0], ['vault_number'=>2]];
$item = ['name'=>'Shield', 'group'=>6, 'index'=>511, 'width'=>2, 'height'=>3, 'level'=>9, 'excellent'=>1, 'image'=>'', 'tooltip_html'=>'<div class="mu-item-tooltip">Shield details</div>'];
$package = ['id'=>7, 'title'=>'Shield set', 'description'=>'A compact package', 'item_count'=>2,
    'items'=>[$item, array_replace($item, ['name'=>'Assigned shield','image'=>'/shield.png'])],
    'currency_code'=>'WCOIN', 'final_price'=>100, 'original_price'=>125, 'discount_percent'=>20];
$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$render = static function (array $packagesList, string $username, bool $isOnline) use ($fragment, $esc, $webshopApplication, $tabUrl, $vaults, $categorySvgFor, $cardImageResolver): DOMXPath {
    ob_start();
    try { eval('?>' . $fragment); $html = (string)ob_get_contents(); }
    finally { ob_end_clean(); }
    $dom = new DOMDocument();
    @$dom->loadHTML($html);
    return new DOMXPath($dom);
};
$dom = $render([$package, array_replace($package, ['id'=>8,'items'=>[$item],'item_count'=>1])], 'Tester', false);
$check($dom->query('//*[@data-ws-package]')->length === 2, 'Each package has an independent module.');
$check($dom->query('//*[@data-ws-package-slide and not(@hidden)]')->length === 2, 'Each module initially displays exactly one item.');
$check($dom->query('//*[@data-ws-package-slide and @hidden]')->length === 1, 'Other items start hidden.');
$check($dom->query('//*[@data-ws-package-counter and contains(text(),"Item 1 of 2")]')->length === 1, 'The initial counter shows the package item count.');
$check($dom->query('//button[@data-ws-package-step and @disabled]')->length === 2, 'Single-item packages disable both navigation controls.');
$check($dom->query('//img[@src="' . $cardImageResolver->resolveCategory(6) . '"]')->length === 2, 'Missing member images use matching SVGs.');
$check($dom->query('//img[@src="/shield.png"]')->length === 1, 'Assigned member artwork stays intact.');
$check($dom->query('//input[@name="package_id" and @value="7"]')->length === 1, 'Checkout retains the correct package identity.');
$check($dom->query('//input[@name="csrf_token"]')->length === 2, 'Checkout keeps CSRF protection.');
$check($dom->query('//input[@name="idempotency_key"]')->length === 2, 'Checkout keeps per-package retry keys.');
$check($dom->query('//select[@name="vault_number"]/option[@value="2"]')->length === 2, 'Delivery vault choices are preserved.');
$check($dom->query('//form[contains(@class,"ws-package-checkout")]/div[contains(@class,"ws-package-price")]')->length === 2,
    'Package prices are part of the compact checkout bar.');
$check($dom->query('//form[contains(@class,"ws-package-checkout")]/div[contains(@class,"ws-package-delivery")]/select[@aria-label="Delivery destination vault"]')->length === 2,
    'Compact vault selectors retain accessible labels within the checkout bar.');
$check($dom->query('//form[contains(@class,"ws-package-checkout")]/button[contains(@class,"ws-package-buy") and @type="submit"]')->length === 2,
    'Purchase buttons share the price and delivery checkout bar.');
$check($dom->query('//small[contains(@class,"ws-package-old-price")]')->length === 2,
    'Discounted packages retain their original price.');
$dom = $render([$package], 'Tester', true);
$check($dom->query('//button[@type="submit" and @disabled]')->length === 1, 'Online accounts cannot purchase.');
$dom = $render([$package], '', false);
$check($dom->query('//a[@href="/login"]')->length === 1, 'Visitors get the login link.');
$dom = $render([], '', false);
$check($dom->query('//h4[contains(text(),"No equipment bundles")]')->length === 1, 'The empty state is retained.');
echo 'PASS: ' . $checks . " package module rendering checks. No database or HTTP.\n";