<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

use WebEngine\Backend\Omniversal\Items\ItemCodecInterface;
use WebEngine\Backend\Omniversal\Items\ItemCodecCatalog;
use WebEngine\Backend\Omniversal\Items\Hex10ByteCodec;
use WebEngine\Backend\Omniversal\Items\Hex25ByteCodec;
use WebEngine\Backend\Omniversal\Items\Hex16ByteCodec;
use WebEngine\Backend\Omniversal\Items\Hex32ByteCodec;

/**
 * Centralized Item-Format Codec Framework.
 *
     * Bridges the Universal Database Core and the SDK's verified binary item
 * codecs (Hex10ByteCodec, Hex16ByteCodec, Hex32ByteCodec), enforces lossless
 * decode/encode round-trip verification before allowing writes, resolves
 * inventory/equipment/warehouse slot geometry, and normalizes item domain objects.
 */
final class ItemCodecFramework
{
    public const EQUIPMENT_SLOT_NAMES_12 = [
        0 => 'Left Hand (Weapon)',
        1 => 'Right Hand (Shield / Weapon)',
        2 => 'Helm',
        3 => 'Armor',
        4 => 'Pants',
        5 => 'Gloves',
        6 => 'Boots',
        7 => 'Wings / Cape',
        8 => 'Helper / Pet / Guardian',
        9 => 'Pendant / Necklace',
        10 => 'Ring (Right)',
        11 => 'Ring (Left)',
    ];

    public const EQUIPMENT_SLOT_NAMES_22 = [
        0 => 'Left Hand (Weapon)',
        1 => 'Right Hand (Shield / Weapon)',
        2 => 'Helm',
        3 => 'Armor',
        4 => 'Pants',
        5 => 'Gloves',
        6 => 'Boots',
        7 => 'Wings / Cape',
        8 => 'Helper / Pet / Guardian',
        9 => 'Pendant / Necklace',
        10 => 'Ring (Right)',
        11 => 'Ring (Left)',
        12 => 'Pentagram',
        13 => 'Earring (Left)',
        14 => 'Earring (Right)',
        15 => 'Muun (Main)',
        16 => 'Muun (Sub)',
        17 => 'Artifact / Talisman',
        18 => 'Costume / Skin',
        19 => 'Mount / Fenrir Slot',
        20 => 'Extended Slot 20',
        21 => 'Extended Slot 21',
    ];

    private string $root;

    public function __construct(?string $root = null)
    {
        $this->root = $root !== null ? rtrim($root, '/\\') : dirname(__DIR__, 5);
    }

    /**
     * Resolve an ItemCodecInterface instance for the specified codec identifier and layout.
     *
     * @param string $codecId 'kayito97k-10' | 'muemu-16' | 'custom-32' | 'legacy_10byte' | 'extended_16byte' | 'modern_32byte'
     * @param string|null $layoutId Optional 32-byte deployment layout ID (e.g. 'muemu16-serial64-tailff-v1')
     * @param bool $strict97k
     */
    public function resolveCodec(string $codecId, ?string $layoutId = null, bool $strict97k = false): ItemCodecInterface
    {
        $normalized = self::normalizeCodecId($codecId);
        if ($normalized === 'kayito97k-10') {
            return new Hex10ByteCodec();
        }
        if ($normalized === 'muemu-16') {
            return new Hex16ByteCodec($strict97k);
        }
        if ($normalized === 'mudevs-25') {
            $layouts = $this->trustedLayouts();
            $layout = ($layoutId !== null && $layoutId !== '' && isset($layouts[$layoutId])) ? $layouts[$layoutId] : null;
            return new Hex25ByteCodec($layout);
        }
        if ($normalized === 'custom-32') {
            $layouts = $this->trustedLayouts();
            $layout = ($layoutId !== null && $layoutId !== '' && isset($layouts[$layoutId])) ? $layouts[$layoutId] : null;
            return new Hex32ByteCodec($layout);
        }
        throw new \DomainException('Unsupported binary item codec identifier: ' . $codecId);
    }

    public static function normalizeCodecId(string $codecId): string
    {
        return ItemCodecCatalog::normalize($codecId);
    }

    public static function byteWidthForCodec(string $codecId): int
    {
        return ItemCodecCatalog::width($codecId);
    }

    /**
     * Load reviewed extended layouts through the SDK trust boundary.
     *
     * @return array<string, array<string, mixed>>
     */
    public function trustedLayouts(): array
    {
        return Commerce\TrustedItemContracts::layouts($this->root);
    }

    /**
     * Decode a single item slot binary (raw bytes or hex string) into a normalized item array.
     *
     * @param string $raw Raw binary bytes (10, 16, or 32 bytes) or hex string (20, 32, or 64 chars)
     * @param string $codecId
     * @param string|null $layoutId
     * @return array<string, mixed>|null Null when the slot is empty (all 0xFF)
     */
    public function decodeItem(string $raw, string $codecId = 'muemu-16', ?string $layoutId = null): ?array
    {
        $normalizedCodec = self::normalizeCodecId($codecId);
        $byteWidth = self::byteWidthForCodec($normalizedCodec);

        $binary = $raw;
        if (strlen($raw) === $byteWidth * 2 && ctype_xdigit($raw)) {
            $converted = hex2bin($raw);
            if ($converted === false) {
                throw new \DomainException('Invalid hexadecimal item payload.');
            }
            $binary = $converted;
        }

        if (strlen($binary) !== $byteWidth) {
            throw new \DomainException(sprintf('Expected %d-byte item binary for codec %s, got %d bytes.', $byteWidth, $normalizedCodec, strlen($binary)));
        }

        $codec = $this->resolveCodec($normalizedCodec, $layoutId);
        $decoded = $codec->decode($binary);
        if ($decoded === null) {
            return null;
        }

        $decoded['codec'] = $normalizedCodec;
        $decoded['item_bytes'] = $byteWidth;
        $decoded['raw_hex'] = strtoupper(bin2hex($binary));
        return $decoded;
    }

    /**
     * Encode a normalized item array into raw binary bytes using the specified codec.
     *
     * @param array<string, mixed> $item
     * @param string $codecId
     * @param string|null $layoutId
     */
    public function encodeItem(array $item, string $codecId = 'muemu-16', ?string $layoutId = null): string
    {
        $normalizedCodec = self::normalizeCodecId($codecId);
        $codec = $this->resolveCodec($normalizedCodec, $layoutId);
        unset(
            $item['codec'],
            $item['item_bytes'],
            $item['raw_hex'],
            $item['slot'],
            $item['zone'],
            $item['slot_label'],
            $item['x'],
            $item['y'],
            $item['width'],
            $item['height'],
            $item['w'],
            $item['h']
        );
        return $codec->encode($item);
    }

    /**
     * Verify lossless decode/encode round-trip safety for a codec and optional sample blob.
     * Never guesses unknown binary formats: if a 32-byte codec lacks a verified layout or
     * if any sample slot fails round-trip identity, write_ready is false.
     *
     * @param string $codecId
     * @param string|null $layoutId
     * @param string|null $sampleBlob Optional raw binary inventory/warehouse blob to test non-empty slots
     * @return array<string, mixed>
     */
    public function verifyRoundTrip(string $codecId, ?string $layoutId = null, ?string $sampleBlob = null): array
    {
        $normalizedCodec = self::normalizeCodecId($codecId);
        $byteWidth = self::byteWidthForCodec($normalizedCodec);

        try {
            $codec = $this->resolveCodec($normalizedCodec, $layoutId);
        } catch (\Throwable $e) {
            return [
                'codec' => $normalizedCodec,
                'item_bytes' => $byteWidth,
                'read_ready' => false,
                'write_ready' => false,
                'status' => 'unsupported',
                'reason' => $e->getMessage(),
                'vectors_tested' => 0,
            ];
        }

        if ($normalizedCodec === 'custom-32' && $codec instanceof Hex32ByteCodec && !$codec->writable()) {
            return [
                'codec' => $normalizedCodec,
                'item_bytes' => 32,
                'read_ready' => true,
                'write_ready' => false,
                'status' => 'read_only',
                'reason' => '32-byte extended vendor layout has no verified deployment writer contract; read-only inspection only.',
                'vectors_tested' => 0,
            ];
        }

        if ($normalizedCodec === 'mudevs-25' && $codec instanceof Hex25ByteCodec && !$codec->writable()) {
            return [
                'codec' => $normalizedCodec,
                'item_bytes' => 25,
                'read_ready' => true,
                'write_ready' => false,
                'status' => 'read_only',
                'reason' => 'The Season 21 25-byte cell has no verified deployment writer contract; read-only inspection only.',
                'vectors_tested' => 0,
            ];
        }

        // Test canonical synthetic vectors
        $vectors = [
            [
                'group' => 0,
                'index' => 1,
                'level' => 7,
                'durability' => 120,
                'serial' => '100200300',
                'skill' => true,
                'luck' => true,
                'additional' => 3,
                'excellent' => 15,
                'ancient' => 0,
                'harmony' => 0,
                'option380' => false,
                'sockets' => $normalizedCodec === 'kayito97k-10' ? [] : [255, 255, 255, 255, 255],
            ],
            [
                'group' => 12,
                'index' => 15,
                'level' => 0,
                'durability' => 1,
                'serial' => '42',
                'skill' => false,
                'luck' => false,
                'additional' => 0,
                'excellent' => 0,
                'ancient' => 0,
                'harmony' => 0,
                'option380' => false,
                'sockets' => $normalizedCodec === 'kayito97k-10' ? [] : [255, 255, 255, 255, 255],
            ],
        ];

        $tested = 0;
        try {
            foreach ($vectors as $vec) {
                $encoded = $codec->encode($vec);
                $decoded = $codec->decode($encoded);
                if ($decoded === null) {
                    throw new \DomainException('Round-trip vector decoded as empty slot.');
                }
                $reEncoded = $codec->encode($decoded);
                if ($encoded !== $reEncoded) {
                    throw new \DomainException('Synthetic vector failed lossless encode/decode/encode identity.');
                }
                $tested++;
            }

            if ($sampleBlob !== null && $sampleBlob !== '') {
                if (strlen($sampleBlob) % $byteWidth !== 0) {
                    return [
                        'codec' => $normalizedCodec,
                        'item_bytes' => $byteWidth,
                        'read_ready' => false,
                        'write_ready' => false,
                        'status' => 'blocked',
                        'reason' => sprintf('Sample storage blob length (%d bytes) is not a multiple of %d-byte slot width.', strlen($sampleBlob), $byteWidth),
                        'vectors_tested' => $tested,
                    ];
                }
                $slots = intdiv(strlen($sampleBlob), $byteWidth);
                for ($i = 0; $i < $slots; $i++) {
                    $slotBytes = substr($sampleBlob, $i * $byteWidth, $byteWidth);
                    $decoded = $codec->decode($slotBytes);
                    if ($decoded === null) {
                        continue;
                    }
                    $reEncoded = $codec->encode($decoded);
                    if ($reEncoded !== $slotBytes) {
                        return [
                            'codec' => $normalizedCodec,
                            'item_bytes' => $byteWidth,
                            'read_ready' => true,
                            'write_ready' => false,
                            'status' => 'read_only',
                            'reason' => sprintf('Slot %d failed lossless round-trip re-encoding; writes are blocked to prevent item corruption.', $i),
                            'vectors_tested' => $tested,
                        ];
                    }
                    $tested++;
                }
            }
        } catch (\Throwable $e) {
            return [
                'codec' => $normalizedCodec,
                'item_bytes' => $byteWidth,
                'read_ready' => false,
                'write_ready' => false,
                'status' => 'blocked',
                'reason' => 'Codec round-trip verification failed: ' . $e->getMessage(),
                'vectors_tested' => $tested,
            ];
        }

        return [
            'codec' => $normalizedCodec,
            'item_bytes' => $byteWidth,
            'read_ready' => true,
            'write_ready' => true,
            'status' => 'verified',
            'reason' => sprintf('Lossless %d-byte codec (%s) round-trip verified across %d test vectors.', $byteWidth, $normalizedCodec, $tested),
            'vectors_tested' => $tested,
        ];
    }

    /**
     * Resolve storage geometry (slots, grid width/height, equipment offset, compatibility status)
     * from column byte length and item byte width.
     *
     * @return array<string, mixed>
     */
    public function resolveStorageGeometry(string $storageKind, ?int $columnBytes, int $itemBytes, string $adapterFamily = 'xteam'): array
    {
        $kind = strtolower($storageKind);
        $isChar = in_array($kind, ['character', 'inventory', 'equipment'], true);

        if ($columnBytes === null || $columnBytes <= 0) {
            // Use known family defaults when column metadata omits length, but mark as unverified
            $defaultSlots = $isChar ? ($itemBytes === 10 ? 76 : ($adapterFamily === 'spk' ? 118 : 108)) : 120;
            $offset = $isChar ? ($defaultSlots === 118 ? 22 : 12) : 0;
            $height = max(1, intdiv($defaultSlots - $offset, 8));
            return [
                'storage' => $kind,
                'column_bytes' => $defaultSlots * $itemBytes,
                'item_bytes' => $itemBytes,
                'slots' => $defaultSlots,
                'width' => 8,
                'height' => $height,
                'offset' => $offset,
                'exact_multiple' => false,
                'status' => 'detected',
                'reason' => 'Using default slot geometry; verify actual SQL varbinary column length before enabling writes.',
            ];
        }

        if ($columnBytes % $itemBytes !== 0) {
            // A MSSQL varbinary column is never padded, so a declared size that is
            // not a whole number of cells is a vendor column sized for a wider
            // client than the server that writes it. The stored rows still hold a
            // whole number of cells, and the read path measures the real blob, so
            // reading stays available while writing stays blocked.
            return [
                'storage' => $kind,
                'column_bytes' => $columnBytes,
                'item_bytes' => $itemBytes,
                'slots' => intdiv($columnBytes, max(1, $itemBytes)),
                'width' => 8,
                'height' => 0,
                'offset' => $isChar ? 12 : 0,
                'exact_multiple' => false,
                'status' => 'detected',
                'reason' => sprintf('Binary column capacity (%d bytes) is larger than a whole number of %d-byte cells; the vendor column is sized for a wider client, so the active area is confirmed against each stored row and write access is blocked.', $columnBytes, $itemBytes),
            ];
        }

        $totalSlots = intdiv($columnBytes, $itemBytes);
        if ($isChar) {
            if ($totalSlots === 118) {
                $offset = 22;
                $height = 12;
            } elseif ($totalSlots >= 12) {
                $rem = ($totalSlots - 12) % 8;
                $offset = 12 + $rem;
                $height = max(1, intdiv($totalSlots - $offset, 8));
            } else {
                return [
                    'storage' => $kind,
                    'column_bytes' => $columnBytes,
                    'item_bytes' => $itemBytes,
                    'slots' => $totalSlots,
                    'width' => 8,
                    'height' => 0,
                    'offset' => 0,
                    'exact_multiple' => false,
                    'status' => 'unsupported',
                    'reason' => sprintf('Character inventory has fewer than 12 equipment slots (%d slots).', $totalSlots),
                ];
            }
            $exactGrid = (($offset + 8 * $height) * $itemBytes) === $columnBytes;
            return [
                'storage' => $kind,
                'column_bytes' => $columnBytes,
                'item_bytes' => $itemBytes,
                'slots' => $totalSlots,
                'width' => 8,
                'height' => $height,
                'offset' => $offset,
                'exact_multiple' => $exactGrid,
                    'status' => $exactGrid ? 'verified' : 'detected',
                'reason' => $exactGrid
                    ? sprintf('Verified %d bytes = %d total slots (%d equipment slots + 8x%d inventory grid at %dB/item).', $columnBytes, $totalSlots, $offset, $height, $itemBytes)
                        : sprintf('Column capacity %d bytes does not align to a whole 8-column inventory grid; the active area is confirmed against each stored row and write access is blocked.', $columnBytes),
            ];
        }

        // Warehouse / Extended Warehouse
        $exactWhGrid = ($totalSlots % 8 === 0) && ($totalSlots >= 64);
        $height = max(1, intdiv($totalSlots, 8));
        $pages = max(1, intdiv($totalSlots, 120));
        return [
            'storage' => $kind,
            'column_bytes' => $columnBytes,
            'item_bytes' => $itemBytes,
            'slots' => $totalSlots,
            'width' => 8,
            'height' => $height,
            'offset' => 0,
            'pages' => $pages,
            'exact_multiple' => $exactWhGrid,
            'status' => $exactWhGrid ? 'verified' : 'detected',
            'reason' => $exactWhGrid
                ? sprintf('Verified %d bytes = %d slots (8x%d warehouse grid, %d page(s) at %dB/item).', $columnBytes, $totalSlots, $height, $pages, $itemBytes)
                : sprintf('Warehouse length (%d bytes / %d slots) does not form a valid 8-column grid.', $columnBytes, $totalSlots),
        ];
    }

    /**
     * Return human-readable equipment slot labels for a given character equipment offset (12 or 22).
     *
     * @return array<int, string>
     */
    public function describeEquipmentSlots(int $offset = 12): array
    {
        if ($offset >= 22) {
            return self::EQUIPMENT_SLOT_NAMES_22;
        }
        $slots = self::EQUIPMENT_SLOT_NAMES_12;
        for ($i = 12; $i < $offset; $i++) {
            $slots[$i] = 'Extended Equipment Slot ' . $i;
        }
        return $slots;
    }

    /**
     * Validate a normalized item structure against codec capabilities and optional operation rules.
     *
     * @param array<string, mixed> $item
     * @param string $codecId
     * @param string $operation 'read' | 'write' | 'transfer' | 'market_list' | 'craft'
     * @return array{valid: bool, errors: array<int, string>}
     */
    public function validateItem(array $item, string $codecId = 'muemu-16', string $operation = 'write'): array
    {
        $errors = [];
        $normalized = self::normalizeCodecId($codecId);
        $maxIndex = $normalized === 'kayito97k-10' ? 31 : 511;
        $maxLevel = $normalized === 'kayito97k-10' ? 11 : 15;

        if (!empty($item['opaque'])) {
            if ($operation !== 'read') {
                $errors[] = 'Opaque unverified 32-byte items cannot be modified, listed, or crafted.';
            }
            return ['valid' => empty($errors), 'errors' => $errors];
        }

        $group = $item['group'] ?? null;
        $index = $item['index'] ?? null;
        $level = $item['level'] ?? 0;
        $durability = $item['durability'] ?? 0;

        if (!is_int($group) || $group < 0 || $group > 15) {
            $errors[] = 'Item group must be an integer between 0 and 15.';
        }
        if (!is_int($index) || $index < 0 || $index > $maxIndex) {
            $errors[] = sprintf('Item index must be between 0 and %d for codec %s.', $maxIndex, $normalized);
        }
        if (!is_int($level) || $level < 0 || $level > $maxLevel) {
            $errors[] = sprintf('Item level must be between 0 and +%d for codec %s.', $maxLevel, $normalized);
        }
        if (!is_int($durability) || $durability < 0 || $durability > 255) {
            $errors[] = 'Item durability must be between 0 and 255.';
        }
        if ($normalized === 'kayito97k-10') {
            if (!empty($item['ancient']) || !empty($item['harmony']) || !empty($item['option380']) || !empty($item['sockets'])) {
                $errors[] = 'Classic 10-byte codec does not support Ancient, Harmony, 380, or Socket options.';
            }
        }
        if (in_array($operation, ['market_list', 'craft'], true)) {
            $serial = (string)($item['serial'] ?? '0');
            if ($serial === '' || $serial === '0') {
                $errors[] = 'Items without a non-zero serial number cannot enter market escrow or workshop crafting.';
            }
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors,
        ];
    }
}
