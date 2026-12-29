<?php
declare(strict_types=1);

/** Isolated product-template rendering: no installed bootstrap or SQL. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2) . '/includes/backend/autoload.php';
require dirname(__DIR__, 2) . '/admincp/inc/configuration.php';
define('access', 'admincp');
function admincp_base($module = ''): string { return '/admincp/?module=' . $module; }
function csrf_field(): string { return '<input type="hidden" name="csrf_token" value="fixture">'; }

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$render = static function (array $view, string $tab = 'products'): DOMXPath {
    $featureTab = $tab;
    $featureActionKey = 'catalog_action';
    $featureUrl = static function (string $tab): string { return '/admincp/?module=commerce_core&tab=' . $tab; };
    $featureView = $view;
    ob_start();
    try {
        require dirname(__DIR__, 2) . '/admincp/modules/commerce_core/feature/products.php';
        $html = (string)ob_get_contents();
    } finally { ob_end_clean(); }
    $dom = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    try { $dom->loadHTML($html); }
    finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
    return new DOMXPath($dom);
};

$source = ['id' => 7, 'sku' => 'SOURCE', 'title' => 'Source Blade', 'item_group' => 0,
    'item_index' => 15, 'item_level' => 11, 'is_enabled' => true];
$view = ['products' => [$source], 'pagination' => [], 'filters' => [], 'groups' => [0]];
$dom = $render($view);
foreach (['product' => [$view, 'products', '7'], 'package' => [
    ['packages' => [['id' => 9, 'code' => 'BUNDLE', 'name' => 'Bundle', 'is_enabled' => true]], 'pagination' => [], 'filters' => []],
    'packages', '9',
]] as $kind => $fixture) {
    $deleteDom = $render($fixture[0], $fixture[1]);
    $form = '//form[input[@name="catalog_action" and @value="delete_' . $kind . '"]]';
    $check($deleteDom->query($form . '[@method="post" and not(@onsubmit)]')->length === 1,
        'Each ' . $kind . ' has a POST deletion form without inline executable handlers.');
    $check($deleteDom->query($form . '//input[@name="csrf_token"]')->length === 1,
        'The ' . $kind . ' deletion form includes CSRF protection.');
    $check($deleteDom->query($form . '//input[@name="' . $kind . '_id" and @value="' . $fixture[2] . '"]')->length === 1,
        'Deletion posts the correct ' . $kind . ' ID.');
    if ($kind === 'product') {
        $check($deleteDom->query($form . '//input[@name="confirm_delete"]')->length === 0,
            'Product deletion is one click without a confirmation checkbox.');
    } else {
        $check($deleteDom->query($form . '//input[@name="confirm_delete" and @type="checkbox" and @required and @value="1"]')->length === 1,
            'Package deletion retains its explicit confirmation checkbox.');
    }
    $check($deleteDom->query($form . '//button[@type="submit" and contains(@class,"btn-danger")]')->length === 1,
        'The ' . $kind . ' Delete action is styled as destructive.');
}
$check($dom->query('//a[contains(@href,"&copy=7#commerce-catalog-product-editor")]')->length === 1, 'Each product offers a copy link.');
$check($dom->query('//form[@id="commerce-catalog-product-form"]//input[@name="id" and @value=""]')->length === 1, 'A new product has no update identity.');
$check($dom->query('//input[@name="title" and not(@required)]')->length === 1, 'The product title remains optional.');
$check($dom->query('//*[@id="commerce-catalog-product-preview"]//img')->length === 1, 'The preview panel provides exactly one dedicated image.');

$profileDefaults = ['max_level' => 11, 'max_additional' => 4, 'max_exc_options' => 2,
    'allow_skill' => true, 'allow_luck' => true, 'allow_ancient' => false, 'max_sockets' => 0];
$dom = $render($view + ['product_defaults' => $profileDefaults]);
foreach (['max_level' => '11', 'max_additional' => '4', 'max_exc_options' => '2'] as $name => $value) {
    $check($dom->query('//input[@name="' . $name . '" and @value="' . $value . '"]')->length === 1,
        'A new product renders saved profile ' . $name . '.');
}
$check($dom->query('//select[@name="allow_skill"]/option[@value="1" and @selected]')->length === 1,
    'A new product inherits the saved skill switch.');
foreach (['edit', 'draft'] as $state) {
    $dom = $render($view + ['product_defaults' => $profileDefaults, $state => $source + ['max_level' => 13, 'max_exc_options' => 5]]);
    $check($dom->query('//input[@name="max_level" and @value="13"]')->length === 1
        && $dom->query('//input[@name="max_exc_options" and @value="5"]')->length === 1,
        'Saved profile does not overwrite ' . $state . ' values.');
}

$dom = $render($view + ['copy_source' => 7, 'draft' => array_replace($source,
    ['id' => '', 'sku' => 'SOURCE-COPY-12345678', 'title' => '', 'image_key' => ''])]);
$check($dom->query('//section[@id="commerce-catalog-product-editor"]//p[contains(@class,"alert-info")]')->length === 1, 'Copy instructions appear once inside the editor, not in the product table.');
$check($dom->query('//table//p[contains(@class,"alert-info")]')->length === 0, 'Copy instructions never corrupt product table markup.');
$check($dom->query('//input[@name="id" and @value=""]')->length === 1, 'A copy is posted as a new product.');
$check($dom->query('//input[@name="sku" and @value="SOURCE-COPY-12345678"]')->length === 1, 'The generated copy SKU is rendered.');
$check($dom->query('//input[@name="item_index" and @value="15"]')->length === 1
    && $dom->query('//input[@name="item_level" and @value="11"]')->length === 1, 'The copy form carries its source item index and options.');
$check($dom->query('//input[@name="title" and @value=""]')->length === 1, 'A copy can resolve the changed item name automatically.');
foreach (['webshop', 'vipstore'] as $channel) {
    $listingDom = $render(['channel' => $channel, 'listings' => [
        ['id' => 14, 'title' => 'Fixture listing', 'target_kind' => 'product', 'is_enabled' => true],
    ]], 'listings');
    $form = '//form[input[@name="catalog_action" and @value="delete_webshop_listing"]]';
    $check($listingDom->query($form)->length === ($channel === 'webshop' ? 1 : 0),
        'One-click removal is offered only for webshop listings.');
    if ($channel === 'webshop') {
        $check($listingDom->query($form . '[@method="post" and not(@onsubmit)]//input[@name="csrf_token"]')->length === 1,
            'Listing removal is a CSRF-protected POST without a confirmation handler.');
        $check($listingDom->query($form . '//input[@name="listing_id" and @value="14"]')->length === 1
            && $listingDom->query($form . '//input[@name="confirm_delete"]')->length === 0,
            'Listing removal posts its ID without confirmation.');
        $check($listingDom->query($form . '//button[@type="submit" and contains(@class,"btn-danger")]')->length === 1,
            'A single destructive Remove button submits the listing removal.');
    }
}
foreach (['products', 'packages', 'listings'] as $tab) {
    $bulkDom = $render([], $tab);
    $form = '//form[input[@name="commerce_action" and @value="bulk_clear"] and input[@name="bulk_kind" and @value="catalog"]]';
    $check($bulkDom->query($form . '[@method="post"]')->length === 1, 'Catalog reset is available once on the ' . $tab . ' tab as a POST.');
    $check($bulkDom->query($form . '//input[@name="csrf_token"]')->length === 1
        && $bulkDom->query($form . '//input[@name="bulk_module" and @value="products"]')->length === 1,
        'Catalog reset carries the CSRF token and central catalog target on ' . $tab . '.');
    $check($bulkDom->query($form . '//input[@name="confirm" and @type="checkbox" and @required and @value="1"]')->length === 1,
        'Catalog reset requires an explicit confirmation on ' . $tab . '.');
    $check($bulkDom->query($form . '//button[@type="submit" and contains(@class,"btn-danger")]')->length === 1,
        'Catalog reset is visibly destructive on ' . $tab . '.');
}
echo 'PASS: ' . $checks . " isolated product editor rendering checks. No database or HTTP.\n";