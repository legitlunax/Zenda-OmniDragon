<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2) . '/includes/backend/autoload.php';
define('__PATH_TEMPLATE_IMG__', '/templates/default/img/');
$root = dirname(__DIR__, 2);
$source = (string)file_get_contents($root . '/templates/default/inc/webshop.php');
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$esc = static function ($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
// Execute the real catalog-card template and its image setup, without login,
// installed bootstrap, database calls, hover tooltips or the rest of the page.
$setupStart = strpos($source, '$cardImageResolver =');
$setupEnd = strpos($source, '?>', $setupStart);
eval(substr($source, $setupStart, $setupEnd - $setupStart));
$start = strpos($source, '<?php foreach ($catalogData[\'items\'] as $wsItem):');
$end = strpos($source, '<?php endforeach; ?>', $start) + strlen('<?php endforeach; ?>');
$fragment = substr($source, $start, $end - $start);
$catalogData = ['items' => []];
for ($group = 0; $group <= 15; ++$group) {
    $catalogData['items'][] = ['id'=>$group + 1, 'item_group'=>$group, 'item_index'=>511,
        'title'=>'Category ' . $group, 'image'=>'', 'currency_code'=>'WCOIN', 'base_price'=>100];
    $svg = $root . '/templates/default/img/itemgallery/categories/' . $group . '.svg';
    $xml = new DOMDocument();
    $check($xml->load($svg) && $xml->documentElement->localName === 'svg', 'Category SVG is valid: ' . $group);
    $check($xml->getElementsByTagName('path')->length + $xml->getElementsByTagName('polygon')->length > 0,
        'Category SVG contains designed artwork: ' . $group);
}
$catalogData['items'][] = ['id'=>20, 'item_group'=>6, 'item_index'=>1, 'title'=>'Assigned shield',
    'image'=>'/assigned-shield.png', 'currency_code'=>'WCOIN', 'base_price'=>200];
$catalogData['items'][] = ['id'=>21, 'item_group'=>8, 'item_index'=>1, 'title'=>'Placeholder armor',
    'image'=>$cardImageResolver->resolve(-1, -1), 'currency_code'=>'WCOIN', 'base_price'=>200];
ob_start();
try { eval('?>' . $fragment); $html = (string)ob_get_contents(); }
finally { ob_end_clean(); }
$dom = new DOMDocument();
@$dom->loadHTML($html);
$xpath = new DOMXPath($dom);
$images = $xpath->query('//div[contains(@class,"mu-card-visual")]/img');
$check($images->length === 18, 'Every card renders a visible image independent of its tooltip.');
for ($group = 0; $group <= 15; ++$group) {
    $check($images->item($group)->getAttribute('src') === $cardImageResolver->resolveCategory($group),
        'Missing artwork uses the correct group SVG: ' . $group);
}
$check($images->item(16)->getAttribute('src') === '/assigned-shield.png', 'Assigned artwork is preserved.');
$check($images->item(16)->getAttribute('data-commerce-category') === $cardImageResolver->resolveCategory(6), 'Broken assigned artwork has the matching fallback.');
$check($images->item(17)->getAttribute('src') === $cardImageResolver->resolve(8, 1), 'Generic placeholder is replaced through shared resolution.');
$check($xpath->query('//*[@onerror]')->length === 0, 'No inline error handlers.');
$check($xpath->query('//span[contains(@class,"mu-card-category-icon")]/img')->length === 18, 'Card category badges use SVG images rather than icon fonts.');
echo 'PASS: ' . $checks . " catalog card image and SVG checks. No database or HTTP.\n";