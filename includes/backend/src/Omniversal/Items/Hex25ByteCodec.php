<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal\Items;
use WebEngine\Backend\Omniversal\Items\ItemCodecInterface;

/**
 * MuDevs Season 21 25-byte storage cell.
 *
 * The S21 Create Script sizes every storage column for 25-byte cells:
 * `Character.Inventory` is VARBINARY(5975) = 239 cells, `warehouse.Items` and
 * `ExtWarehouse.Items` are VARBINARY(6000) = 240 cells, `MuunInventory.Items`
 * is VARBINARY(2575) = 103 cells and `EventInventory.Items` is VARBINARY(800) =
 * 32 cells. No other plausible cell width divides all of them.
 *
 * The first sixteen bytes carry the conventional item fields; the remaining
 * nine bytes are an opaque vendor extension that is preserved byte for byte.
 * The extension is never interpreted, so reading is lossless, and encoding stays
 * locked until a reviewed deployment layout authorises a writer.
 */
final class Hex25ByteCodec implements ItemCodecInterface
{
    /** Bytes of the conventional item inside one cell. */
    private const BASE_BYTES = 16;

    /** Opaque vendor bytes appended to the conventional item. */
    private const EXTENSION_BYTES = 9;

    private ?array $layout;

    public function __construct(?array $layout = null)
    {
        if ($layout !== null) {
            // This is an authored deployment contract, never a user-supplied JSON flag.
            $validIds = ['mudevs-s21-25byte-v1'];
            $id = (string)($layout['id'] ?? '');
            if (!in_array($id, $validIds, true)) {
                throw new \DomainException('Unknown extended item layout identifier.');
            }
            if (!is_string($layout['evidence'] ?? null) || trim($layout['evidence']) === '') {
                throw new \DomainException('An evidenced deployment layout is required for extended item encoding.');
            }
        }
        $this->layout = $layout;
    }

    public function byteSize(): int
    {
        return self::BASE_BYTES + self::EXTENSION_BYTES;
    }

    /** A writer exists only for a layout verified by the deployment. */
    public function writable(): bool
    {
        return $this->layout !== null && ($this->layout['verified_by_deployment'] ?? false) === true;
    }

    public function encode(array $item): string
    {
        if (!$this->writable()) {
            throw new \DomainException('The Season 21 vendor cell is unverified and read-only.');
        }
        $base = $item;
        $extension = '';
        if (isset($item['raw']) && is_string($item['raw']) && strlen($item['raw']) === $this->byteSize()) {
            $extension = substr($item['raw'], self::BASE_BYTES);
            $base['raw'] = substr($item['raw'], 0, self::BASE_BYTES);
        }
        unset($base['raw']);
        $encoded = (new Hex16ByteCodec())->encode($base);
        if (strlen($encoded) !== self::BASE_BYTES) {
            throw new \DomainException('The conventional item does not fit the Season 21 cell.');
        }
        return $encoded . str_pad($extension, self::EXTENSION_BYTES, "\xFF");
    }

    public function decode(string $binary): ?array
    {
        ItemFields::bytes($binary, $this->byteSize());
        if ($binary === str_repeat(chr(255), $this->byteSize())) {
            return null;
        }
        $item = (new Hex16ByteCodec())->decode(substr($binary, 0, self::BASE_BYTES));
        if ($item === null) {
            // The conventional half is empty but the vendor extension still carries data.
            return ['opaque' => true, 'raw' => $binary];
        }
        $item['raw'] = $binary;
        return $item;
    }
}
