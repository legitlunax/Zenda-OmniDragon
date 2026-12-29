<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Pure reference-format contracts and a fake legacy database: no bootstrap, SQL or HTTP.
// The retired legacy preview class is gone; these contracts belong to the surviving
// native decoder (WebEngine\Backend\Game\InventoryFormats), which stays covered here.
require_once dirname(__DIR__, 2).'/includes/backend/src/Game/InventoryFormats.php';
use WebEngine\Backend\Game\InventoryFormats;

$checks = 0;
$check = static function (bool $ok, string $message) use (&$checks): void {
    if (!$ok) throw new RuntimeException($message);
    $checks++;
};
$reject = static function (callable $work, string $message) use ($check): void {
    try { $work(); } catch (DomainException $error) { $check(true, $message); return; }
    $check(false, $message);
};
$adapter = ['inventory_format'=>'kayito97k', 'inventory_bytes'=>760, 'item_bytes'=>10];
$layout = InventoryFormats::layout($adapter);
$check($layout['inventory_slots'] === 76 && $layout['equipment_slots'] === 12 && $layout['warehouse_slots'] === 120, 'Native equipment/bag/warehouse dimensions');
$empty = str_repeat('FF', 760);
$check(count(InventoryFormats::splitHex('0x'.strtolower($empty), $adapter)) === 76, 'Native complete blob and lowercase hexadecimal');
$check(count(InventoryFormats::splitHex(str_repeat('FF', 1200), $adapter, 'warehouse')) === 120, 'Native warehouse stride');
$check(InventoryFormats::emptyHex($empty, $adapter), 'Canonical empty inventory');
$check(InventoryFormats::emptyHex(str_repeat('FF', 1200), $adapter, 'warehouse'), 'Canonical empty warehouse');
foreach (['', substr($empty, 2), $empty.'FF', str_repeat('FF', 3776), str_repeat('FF', 759).'ZZ', ' '.$empty, str_repeat('FF', 1920), 'FEFDAB12345678FF00F0'.substr($empty, 20)] as $bad) {
    $reject(static function () use ($bad, $adapter): void { InventoryFormats::splitHex($bad, $adapter); }, 'Reject missing, short, oversized, modern or malformed inventory');
}
$reject(static function () use ($empty, $adapter): void { InventoryFormats::splitHex(str_repeat('FF', 1920), $adapter, 'warehouse'); }, 'Do not infer runtime width from oversized extended-warehouse schema capacity');
$reject(static function () use ($empty, $adapter): void { InventoryFormats::emptyHex($empty, $adapter, 'bank'); }, 'Reject unsupported storage');
foreach ([[], ['inventory_format'=>'spk']] as $testAdapter) {
    $reject(static function () use ($testAdapter): void { InventoryFormats::layout($testAdapter); }, 'Keep unverified and modern profiles out of the native decoder');
}
foreach (['inventory_bytes'=>3776, 'item_bytes'=>16] as $key=>$value) {
    $wrong = $adapter; $wrong[$key] = $value;
    $reject(static function () use ($wrong): void { InventoryFormats::layout($wrong); }, 'Reject contradictory profile dimensions');
}
foreach (['760x', null, true, 760.0] as $value) {
    $wrong = $adapter; $wrong['inventory_bytes'] = $value;
    $reject(static function () use ($wrong): void { InventoryFormats::layout($wrong); }, 'Reject coercible or untyped profile dimensions');
}

$check(InventoryFormats::decodeItemHex(str_repeat('FF', 10), $adapter) === null, 'Native empty slot');
$check(InventoryFormats::decodeItemHex('FF0000000000008000F0', $adapter) === null, 'Native empty index sentinel with unused fields cleared');
$sample = InventoryFormats::decodeItemHex('00A53201020304410000', $adapter);
$check($sample['number'] === 0 && $sample['section'] === 0 && $sample['index'] === 0, 'Golden Kris ID');
$check($sample['level'] === 4 && $sample['skill'] && $sample['luck'] && $sample['additional'] === 5, 'Golden level, skill, luck and additional option');
$check($sample['durability'] === 50 && $sample['serial'] === '01020304' && $sample['excellent'] === 1, 'Golden durability, native serial and excellent flags');
$check($sample['ancient'] === 0 && $sample['harmony'] === 0 && $sample['sockets'] === [], 'Unused classic bytes do not produce modern options');
$highest = InventoryFormats::decodeItemHex('FEFDAB12345678FF000F', $adapter);
$check($highest['number'] === 510 && $highest['section'] === 15 && $highest['index'] === 30, 'Classic 32-item section boundary');
$check($highest['serial'] === '12345678' && $highest['level'] === 15 && $highest['additional'] === 5 && $highest['excellent'] === 63, 'High mask boundary');
foreach (['', '00', str_repeat('00', 9), str_repeat('00', 11), str_repeat('00', 16), str_repeat('GG', 10), ' 00A53201020304410000', 'FEFDAB12345678FF00F0'] as $bad) {
    $reject(static function () use ($bad, $adapter): void { InventoryFormats::decodeItemHex($bad, $adapter); }, 'Reject invalid item width/hexadecimal');
}
for ($flags=0; $flags<256; $flags++) {
    $item = InventoryFormats::decodeItemHex(sprintf('00%02X3201020304400000', $flags), $adapter);
    $check($item['level'] === (($flags >> 3) & 15), 'All level combinations');
    $check($item['skill'] === (($flags & 128) !== 0) && $item['luck'] === (($flags & 4) !== 0), 'Skill and luck independence');
    $check($item['additional'] === (($flags & 3)+4), 'Additional option high bit independence');
}
for ($flags=0; $flags<64; $flags++) {
    $item = InventoryFormats::decodeItemHex(sprintf('00003201020304%02X0000', $flags), $adapter);
    $check($item['excellent'] === $flags && $item['index'] === 0 && $item['additional'] === 0, 'All excellent masks without ID/additional overlap');
}
$occupied = '00A53201020304410000'.substr($empty, 20);
$check(!InventoryFormats::emptyHex($occupied, $adapter), 'Occupied equipment is not empty');
$bag = substr_replace($empty, '00A53201020304410000', 20*12, 20);
$check(!InventoryFormats::emptyHex($bag, $adapter), 'Occupied first bag slot is not empty');
$last = substr_replace($empty, '00A53201020304410000', 20*75, 20);
$slots = InventoryFormats::splitHex($last, $adapter);
$check($slots[75] === '00A53201020304410000' && $slots[74] === str_repeat('FF', 10), 'Last bag slot remains in bounds');

$kris = InventoryFormats::itemMetadata(0, 0);
$check($kris['name'] === 'Kris' && $kris['width'] === 1 && $kris['height'] === 2 && $kris['classes'] === [1,1,1,1], 'Stock native item facts');
$break = InventoryFormats::itemMetadata(0, 17);
$check($break['name'] === 'Dark Breaker' && $break['classes'] === [0,2,0,0], 'Promotion-specific native facts');
$check(!InventoryFormats::usableByClass(16, $break) && InventoryFormats::usableByClass(17, $break), 'Base class versus promotion');
foreach ([0,1,16,17,32,33,48] as $class) $check(InventoryFormats::usableByClass($class, $kris), 'Supported classic families');
foreach ([2,3,7,18,34,49,64,80,96,112,255] as $class) $check(!InventoryFormats::usableByClass($class, $kris), 'Reject absent native classes');
$check(InventoryFormats::classRequirements($break) === [17], 'Requirement display has no unsupported tiers');
$check(InventoryFormats::itemMetadata(15, 31) === null && InventoryFormats::itemMetadata(16, 0) === null, 'Unknown/custom IDs stay structurally decodable without invented stock facts');
$check(InventoryFormats::requirements($sample, $kris) === ['level'=>0,'str'=>71,'agi'=>71,'vit'=>0,'ene'=>0], 'Native excellent stat requirement arithmetic');
$wings = InventoryFormats::decodeItemHex('8400640102030480000C', $adapter);
$wingMetadata = InventoryFormats::itemMetadata(12, 4);
$check($wingMetadata['name'] === 'Wings of Soul' && InventoryFormats::classRequirements($wingMetadata) === [1], 'Native promoted wing catalog');
$check(InventoryFormats::requirements($wings, $wingMetadata)['level'] === 215, 'Native wing level requirement');
$excellentWings = InventoryFormats::decodeItemHex('840A6401020304A0000C', $adapter);
$check(InventoryFormats::requirements($excellentWings, $wingMetadata)['level'] === 220, 'Wing flags do not apply weapon excellent requirements');
$axe = InventoryFormats::decodeItemHex('20001200000000000001', $adapter);
$check($axe['section'] === 1 && $axe['index'] === 0 && InventoryFormats::itemMetadata($axe['section'], $axe['index'])['name'] === 'Small Axe', 'Actual native default-character item encoding');
$arrows = InventoryFormats::decodeItemHex('8F00FF00000000000004', $adapter);
$check($arrows['section'] === 4 && $arrows['index'] === 15 && InventoryFormats::itemMetadata(4, 15)['name'] === 'Arrows', 'Actual native Elf starter item');
$nativeOptions = InventoryFormats::itemOptions($sample);
$check($nativeOptions[2] === ['code'=>60,'value'=>20] && $nativeOptions[3] === ['code'=>72,'value'=>10], 'Stock additional and excellent weapon options');
$shield = InventoryFormats::decodeItemHex('C0033201020304400006', $adapter);
$check(InventoryFormats::itemOptions($shield)[2] === ['code'=>62,'value'=>35], 'Shield additional defense-success rate differs from armor defense');
$regen = InventoryFormats::decodeItemHex('84096401020304E0000C', $adapter);
$check(InventoryFormats::itemOptions($regen)[2] === ['code'=>65,'value'=>5], 'Later native wing rules override base additional damage');
$catalog = json_decode((string)file_get_contents(dirname(__DIR__, 2).'/includes/backend/resources/kayito97k-items.json'), true, 64, JSON_THROW_ON_ERROR);
$check(count($catalog['items']) === 283 && count($catalog['options']) === 176 && $catalog['commit'] === '2bd0991436c5f2b654e098b466a85207564e6e7a', 'Sanitized stock catalog provenance/counts');
foreach ($catalog['items'] as $key=>$metadata) {
    $check($key === $metadata['section'].'/'.$metadata['index'] && $metadata['section'] >= 0 && $metadata['section'] <= 15 && $metadata['index'] >= 0 && $metadata['index'] <= 31
        && $metadata['width'] > 0 && $metadata['height'] > 0 && count($metadata['classes']) === 4
        && array_diff($metadata['classes'], [0,1,2]) === [], 'Every authored item fact stays within native dimensions/classes');
}
echo 'PASS: '.$checks." Kayito inventory checks; pure/fake data only.\n";
