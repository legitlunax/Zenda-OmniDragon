<?php
declare(strict_types=1);
namespace WebEngine\Backend\Game;

// The published authority has one reader. This file is also required directly
// by the native decoder fixtures, so the reader is loaded explicitly instead
// of through the autoloader.
require_once __DIR__.'/PublishedAuthority.php';

/** Native, read-only item decoding. Vendor references are in dev/docs/KAYITO_INVENTORY.md. */
final class InventoryFormats
{
    private static ?array $catalog = null;

    public static function isKayito(array $adapter): bool
    {
        return ($adapter['inventory_format'] ?? '') === 'kayito97k';
    }

    public static function layout(array $adapter): array
    {
        if (!self::isKayito($adapter)
            || (array_key_exists('inventory_bytes', $adapter) && !in_array($adapter['inventory_bytes'], [760, '760'], true))
            || (array_key_exists('item_bytes', $adapter) && !in_array($adapter['item_bytes'], [10, '10'], true))) {
            throw new \DomainException('The inventory layout is not supported by this server profile.');
        }
        // An activated draft owns the binary cell width. This decoder only
        // understands ten byte cells of the native Kayito family, so a draft
        // that publishes another width cannot use it. The family choice stays
        // with the deployment; the cell width is the reviewed contract.
        if (PublishedAuthority::isDraft()) {
            $published = PublishedAuthority::itemFormat();
            if ($published !== null
                && ((int)($published['item_bytes'] ?? 0) !== 10
                    || (string)($published['codec_family'] ?? '') !== 'kayito97k-10')) {
                throw new \DomainException('The published item format does not match the native inventory decoder.');
            }
        }
        return ['format'=>'kayito97k', 'item_bytes'=>10, 'equipment_slots'=>12,
            'inventory_slots'=>76, 'inventory_bytes'=>760, 'warehouse_slots'=>120, 'warehouse_bytes'=>1200];
    }

    private static function hex(string $hex, int $bytes): string
    {
        if (strncasecmp($hex, '0x', 2) === 0) $hex = substr($hex, 2);
        if (strlen($hex) !== $bytes * 2 || !ctype_xdigit($hex)) {
            throw new \DomainException('The inventory data does not match the selected server profile.');
        }
        return strtoupper($hex);
    }

    public static function splitHex(string $hex, array $adapter, string $location = 'inventory'): array
    {
        $layout = self::layout($adapter);
        if (!in_array($location, ['inventory', 'warehouse'], true)) throw new \DomainException('Unsupported item storage.');
        $slots = str_split(self::hex($hex, $layout[$location.'_bytes']), $layout['item_bytes'] * 2);
        foreach ($slots as $slot) self::decodeItemHex($slot, $adapter);
        return $slots;
    }

    /** Class-change emptiness deliberately requires the canonical complete FF blob. */
    public static function emptyHex(string $hex, array $adapter, string $location = 'inventory'): bool
    {
        return implode('', self::splitHex($hex, $adapter, $location)) === str_repeat('FF', self::layout($adapter)[$location.'_bytes']);
    }

    public static function decodeItemHex(string $hex, array $adapter): ?array
    {
        self::layout($adapter);
        $hex = self::hex($hex, 10);
        $bytes = array_values(unpack('C*', hex2bin($hex)));
        // Kayito's native converter recognises the index sentinel independently of unused bytes.
        if ($bytes[0] === 255 && ($bytes[7] & 128) !== 0 && ($bytes[9] & 240) === 240) return null;
        $number = $bytes[0] + (($bytes[7] & 128) << 1) + (($bytes[9] & 240) << 5);
        // The native server has 16 sections of 32 items. Modern high-nibble extensions are invalid.
        if ($number >= 512) throw new \DomainException('The item identifier is not supported by this server profile.');
        return ['hex'=>$hex, 'number'=>$number, 'section'=>intdiv($number, 32), 'index'=>$number % 32,
            'level'=>($bytes[1] >> 3) & 15, 'skill'=>($bytes[1] & 128) !== 0,
            'luck'=>($bytes[1] & 4) !== 0, 'additional'=>($bytes[1] & 3) + (($bytes[7] & 64) >> 4),
            'durability'=>$bytes[2], 'serial'=>substr($hex, 6, 8), 'excellent'=>$bytes[7] & 63,
            'ancient'=>0, 'harmony'=>0, 'sockets'=>[]];
    }

    public static function itemMetadata(int $section, int $index): ?array
    {
        if ($section < 0 || $section > 15 || $index < 0 || $index > 31) return null;
        return self::catalog()['items'][$section.'/'.$index] ?? null;
    }

    private static function catalog(): array
    {
        if (self::$catalog === null) {
            $file = dirname(__DIR__, 2).'/resources/kayito97k-items.json';
            $data = json_decode((string)file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
            if (($data['format'] ?? null) !== 1 || !is_array($data['items'] ?? null) || !is_array($data['options'] ?? null)) throw new \RuntimeException('The Kayito item catalog is invalid.');
            self::$catalog = $data;
        }
        return self::$catalog;
    }

    /** Typed stock option facts; later matching rules override earlier rules as in Kayito. */
    public static function itemOptions(array $item): array
    {
        $result = [];
        foreach (self::catalog()['options'] as $rule) {
            [$group, $code, $value, $minimum, $maximum, $skill, $luck, $additional, $excellent] = $rule;
            if (($minimum !== -1 && $item['number'] < $minimum) || ($maximum !== -1 && $item['number'] > $maximum)
                || ($skill !== -1 && (int)$item['skill'] < $skill) || ($luck !== -1 && (int)$item['luck'] < $luck)
                || ($additional !== -1 && $item['additional'] < $additional)
                || ($excellent !== -1 && ($item['excellent'] & $excellent) === 0)) continue;
            $result[$group] = ['code'=>$code, 'value'=>$group === 2 ? $value * $item['additional'] : $value];
        }
        return $result;
    }

    /** Class requirement numbers are promotion ranks, not database class codes. */
    public static function usableByClass(int $class, array $metadata): bool
    {
        $classes = [0=>[0,1], 1=>[0,2], 16=>[1,1], 17=>[1,2], 32=>[2,1], 33=>[2,2], 48=>[3,1]];
        if (!isset($classes[$class])) return false;
        [$family, $rank] = $classes[$class];
        $required = $metadata['classes'][$family] ?? 0;
        return is_int($required) && $required > 0 && $required <= $rank;
    }

    public static function classRequirements(array $metadata): array
    {
        $codes = [[0,1], [16,17], [32,33], [48]];
        $result = [];
        foreach ($codes as $family=>$promotions) {
            $rank = $metadata['classes'][$family] ?? 0;
            if (is_int($rank) && $rank > 0 && isset($promotions[$rank-1])) $result[] = $promotions[$rank-1];
        }
        return $result;
    }

    /** Stock Kayito requirements; custom Item.txt changes need matching catalog edits. */
    public static function requirements(array $item, array $metadata): array
    {
        $level = (int)$item['level'];
        $exception = in_array($item['section'].'/'.$item['index'], ['0/19', '2/13', '4/18', '5/10', '13/3'], true);
        $excellent = $item['excellent'] !== 0 && $metadata['slot'] !== 7 && !$exception;
        $base = (int)$metadata['level'] + ($excellent ? 25 : 0);
        $result = ['level'=>0, 'str'=>0, 'agi'=>0, 'vit'=>0, 'ene'=>0];
        foreach (['str', 'agi', 'vit'] as $stat) {
            $value = (int)$metadata['req_'.$stat];
            if ($value !== 0) $result[$stat] = intdiv($value * (3 * $level + $base) * 3, 100) + 20;
        }
        $energy = (int)$metadata['req_ene'];
        if ($energy !== 0) {
            $offhandStaff = $item['section'] === 5 && $metadata['slot'] === 1;
            $result['ene'] = intdiv($energy * (($offhandStaff ? $level : 3 * $level) + $base) * ($offhandStaff ? 3 : 4), 100) + 20;
        }
        $requiredLevel = (int)$metadata['req_level'];
        if ($requiredLevel !== 0) {
            $fixed = $item['section'] < 12 || ($item['section'] === 12 && $item['index'] >= 7 && $item['index'] <= 19 && $item['index'] !== 15);
            $wings = $item['section'] === 12 && $item['index'] >= 3 && $item['index'] <= 6;
            $result['level'] = $requiredLevel + ($fixed ? 0 : $level * ($wings ? 5 : 4));
        }
        if ($item['section'] === 13 && $item['index'] === 10) $result['level'] = $base <= 2 ? 20 : 50;
        if ($excellent && $result['level'] > 0 && $item['section'] >= 12) $result['level'] += 20;
        if ($item['section'] === 12 && $item['index'] <= 6) $result['str'] += (int)$item['additional'] * 4;
        return $result;
    }
}
