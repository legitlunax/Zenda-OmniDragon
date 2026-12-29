<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal\Items;

use WebEngine\Backend\Database\Universal\CapabilityRegistry;

/**
 * The item format the authority measured, in the vocabulary the codecs use.
 *
 * A cell width and a codec identifier are one decision: a contract that names
 * a ten byte codec and a sixteen byte width would read a blob two different
 * ways. The registry measured the deployment and published what it found; this
 * resolver turns that publication into the canonical identifier and the width
 * that belong together, so a reviewed contract cannot pair them wrongly.
 *
 * A format the authority did not confirm publishes nothing. Absence is not a
 * default: the caller keeps whatever the deployment already used.
 */
final class PublishedItemFormat
{
    /**
     * The confirmed format.
     *
     * @return array{item_bytes:int,codec:string}|null The format, or null when the authority confirmed none.
     */
    public static function resolve(?CapabilityRegistry $registry): ?array
    {
        if ($registry === null) {
            return null;
        }
        $format = $registry->itemFormat();
        if (!is_array($format) || $format === []) {
            return null;
        }
        // Only a format that was confirmed against a stored item publishes a
        // width. An inference or a default does not.
        if (($format['status'] ?? '') !== 'verified') {
            return null;
        }
        $itemBytes = (int)($format['item_bytes'] ?? 0);
        $codec = (string)($format['codec'] ?? $format['codec_family'] ?? '');
        if ($itemBytes < 1 || $codec === '') {
            return null;
        }
        if (!ItemCodecCatalog::isKnown($codec)) {
            return null;
        }
        $canonical = ItemCodecCatalog::normalize($codec);
        // The width and the identifier have to agree, or the format is not one
        // format and publishes nothing.
        if (ItemCodecCatalog::width($canonical) !== $itemBytes) {
            return null;
        }
        return ['item_bytes' => $itemBytes, 'codec' => $canonical];
    }
}
