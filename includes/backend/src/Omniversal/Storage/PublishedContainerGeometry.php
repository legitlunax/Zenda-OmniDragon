<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal\Storage;

use WebEngine\Backend\Database\Universal\CapabilityRegistry;

/**
 * The measured geometry of one container, as the authority published it.
 *
 * One table set has one geometry. The universal capability registry measures the
 * columns of the deployment and publishes what it found; this resolver turns that
 * publication into the layout a reviewed commerce contract has to carry, so the
 * contract and the SDK read the same blob the same way.
 *
 * The rule is deliberately narrow. A container the authority did not measure - a
 * missing table, a default that was never confirmed against a row, a column whose
 * capacity is not a whole number of cells - publishes no geometry at all. Absence
 * is not a default: the caller keeps whatever the deployment already used, so a
 * deployment without a measurement behaves exactly as it did before.
 *
 * A published geometry is only trusted when every part of it agrees with every
 * other part. A geometry that contradicts itself is treated as no geometry.
 */
final class PublishedContainerGeometry
{
    /**
     * The container kinds the platform can open, and the readiness domain each
     * one is measured under. The commerce contract names the character
     * inventory "character"; the authority measures it as "inventory".
     */
    private const DOMAINS = [
        'character' => 'inventory',
        'warehouse' => 'warehouse',
        'ext_warehouse' => 'ext_warehouse',
    ];

    /**
     * The measured layout of one container.
     *
     * @return array{item_bytes:int,slots:int,width:int,height:int,offset:int,normal_slots:int,column_bytes:int}|null
     *         The layout, or null when the authority published none.
     */
    public static function resolve(?CapabilityRegistry $registry, string $kind): ?array
    {
        $domain = self::DOMAINS[$kind] ?? $kind;
        if ($registry === null) {
            return null;
        }
        $readiness = $registry->storageReadiness($domain);
        if (!is_array($readiness) || $readiness === []) {
            return null;
        }
        // Only a container that was measured and confirmed against a stored row
        // publishes a geometry. Everything else is an inference.
        if (($readiness['read_ready'] ?? false) !== true) {
            return null;
        }
        $itemBytes = (int)($readiness['item_bytes'] ?? 0);
        $slots = (int)($readiness['slots'] ?? $readiness['total_slots'] ?? 0);
        $width = (int)($readiness['width'] ?? 0);
        $height = (int)($readiness['height'] ?? 0);
        $offset = (int)($readiness['offset'] ?? 0);
        $columnBytes = (int)($readiness['column_bytes'] ?? 0);
        if ($itemBytes < 1 || $slots < 1 || $width < 1 || $height < 1) {
            return null;
        }
        // The column has to hold exactly the cells the geometry claims, and the
        // grid has to fit inside the cells the column holds.
        if ($columnBytes !== $slots * $itemBytes) {
            return null;
        }
        if ($offset + $width * $height > $slots) {
            return null;
        }
        $normalSlots = (int)($readiness['normal_slots'] ?? 0);
        if ($normalSlots < 1) {
            $normalSlots = $slots;
        }
        if ($normalSlots > $slots) {
            $normalSlots = $slots;
        }
        return [
            'item_bytes' => $itemBytes,
            'slots' => $slots,
            'width' => $width,
            'height' => $height,
            'offset' => $offset,
            'normal_slots' => $normalSlots,
            'column_bytes' => $columnBytes,
        ];
    }

    /**
     * The container kinds this resolver knows.
     *
     * @return list<string>
     */
    public static function kinds(): array
    {
        return array_keys(self::DOMAINS);
    }
}
