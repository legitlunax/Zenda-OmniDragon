<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Api;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\DatabaseAdapterInterface;
use WebEngine\Backend\Omniversal\Items\ItemCodecInterface;
use WebEngine\Backend\Commerce\Domain\Items\ItemCatalogService;
use WebEngine\Backend\Omniversal\Items\ItemFields;
use WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver;
use WebEngine\Backend\Commerce\Domain\Items\ItemTooltipService;
use WebEngine\Backend\Commerce\Domain\Items\ItemValidator;
use WebEngine\Backend\Commerce\Domain\Market\MarketService;

/**
 * The item lifecycle and the item presentation behind one door.
 *
 * A module describes an item, asks for its structure, its stats, its data, its
 * tooltip or its picture. It never decodes a cell, never writes a blob and
 * never rebuilds a tooltip of its own.
 */
final class ItemGateway
{
    use ApiGuard;

    private DatabaseAdapterInterface $adapter;
    private ItemCodecInterface $codec;
    private ItemCatalogService $catalog;
    private ItemTooltipService $tooltips;
    private ?ItemImageResolver $images;
    private ?InventoryGateway $inventory;

    public function __construct(
        DatabaseAdapterInterface $adapter,
        ItemCodecInterface $codec,
        ItemCatalogService $catalog,
        ItemTooltipService $tooltips,
        ?ItemImageResolver $images = null,
        ?InventoryGateway $inventory = null
    ) {
        $this->adapter = $adapter;
        $this->codec = $codec;
        $this->catalog = $catalog;
        $this->tooltips = $tooltips;
        $this->images = $images;
        $this->inventory = $inventory;
    }

    /**
     * The canonical fields of an item.
     *
     * The same shape is used everywhere, so a module never has to know which
     * emulator wrote the item.
     *
     * @return array<string,mixed>
     */
    public function structure(array $item): array
    {
        return $this->guard(function () use ($item): array {
            unset($item['raw'], $item['hex'], $item['binary']);
            $normalized = ItemFields::normalize(
                $item,
                (int)($this->adapter->capabilities()['max_item_index'] ?? 511),
                (int)($this->adapter->capabilities()['max_item_level'] ?? 15),
                (int)($this->adapter->capabilities()['serial_bytes'] ?? 4)
            );
            return $this->normalize($normalized);
        });
    }

    /**
     * The readable statistics of an item.
     *
     * @return array<string,mixed>
     */
    public function stats(array $item): array
    {
        return $this->guard(function () use ($item): array {
            $normalized = $this->structure($item);
            $definition = $this->catalog->definition((int)$normalized['group'], (int)$normalized['index']);
            $details = MarketService::formatItemDetails($normalized, $definition);
            unset($details['raw']);
            return $details;
        });
    }

    /**
     * The catalog data of an item: name, size, limits and class rules.
     *
     * @return array<string,mixed>
     */
    public function data(int $group, int $index): array
    {
        return $this->guard(function () use ($group, $index): array {
            $definition = $this->catalog->definition($group, $index);
            if (!is_array($definition)) throw new \DomainException('The item is missing from the active catalog.');
            unset($definition['raw_attributes']);
            return $definition;
        });
    }

    /**
     * Build a valid item from a description.
     *
     * The item is validated against the active catalog and the emulator
     * capabilities. Nothing is written: use the inventory gateway to place it.
     *
     * @param array<string,mixed> $spec
     * @return array<string,mixed>
     */
    public function create(array $spec): array
    {
        return $this->guard(function () use ($spec): array {
            unset($spec['raw'], $spec['hex'], $spec['binary']);
            if (!isset($spec['group'], $spec['index'])) throw new \DomainException('Define the item to create.');
            $group = (int)$spec['group'];
            $index = (int)$spec['index'];
            $definition = $this->catalog->item($group, $index);
            if (!is_array($definition)) throw new \DomainException('The item is missing from the active catalog.');
            if (isset($spec['serial']) && (string)$spec['serial'] !== '0') {
                throw new \DomainException('New item serials are allocated by the server.');
            }
            $spec['serial'] = '0';
            $item = ItemValidator::validate($spec, $this->adapter->capabilities(), $definition);
            return $this->normalize($item);
        });
    }

    /**
     * The standardized tooltip payload of an item.
     *
     * @param array<string,mixed> $item
     * @param array<string,mixed>|null $characterStats Optional character statistics for the requirement lines.
     * @return array<string,mixed>
     */
    public function tooltip(array $item, ?array $characterStats = null): array
    {
        return $this->guard(function () use ($item, $characterStats): array {
            $normalized = $this->structure($item);
            $payload = $this->tooltips->buildTooltipPayload($normalized, $characterStats);
            return is_array($payload) ? $payload : [];
        });
    }

    /**
     * The standardized tooltip markup of an item.
     *
     * @param array<string,mixed> $item
     * @param array<string,mixed>|null $characterStats
     */
    public function tooltipHtml(array $item, ?array $characterStats = null): string
    {
        return $this->guard(function () use ($item, $characterStats): string {
            $normalized = $this->structure($item);
            return $this->tooltips->renderHtml($normalized, $characterStats);
        });
    }

    /**
     * The standardized picture of an item.
     */
    public function image(int $group, int $index, int $level = 0): string
    {
        return $this->guard(function () use ($group, $index, $level): string {
            if ($this->images !== null) return $this->images->resolve($group, $index);
            return MarketService::resolveItemImage($group, $index, $level);
        });
    }

    /** Asset representation only; use data()/catalog validation for support. */
    public function imageAsset(int $group, int $index): array
    {
        return $this->guard(function () use ($group, $index): array {
            return ($this->images ?? ItemImageResolver::deploymentDefault())->asset($group, $index);
        });
    }

    /**
     * Remove an item from a container into escrow.
     *
     * @return array{reservation:int,slot:int,item:array<string,mixed>,source:string,vault_number:int}
     */
    public function delete(string $account, string $kind, int $slot, ?string $character = null, int $number = 0, string $module = 'commerce.api'): array
    {
        return $this->guard(function () use ($account, $kind, $slot, $character, $number, $module): array {
            if ($this->inventory === null) throw new \DomainException('The commerce inventory is unavailable.');
            return $this->inventory->remove($account, $kind, $slot, $character, $number, $module);
        });
    }

    /**
     * Move an item from one container to another.
     *
     * @return array{from:string,to:string,slot:int,item:array<string,mixed>}
     */
    public function transfer(
        string $account,
        string $fromKind,
        int $fromSlot,
        string $toKind,
        ?string $fromCharacter = null,
        ?string $toCharacter = null,
        int $fromNumber = 0,
        int $toNumber = 0
    ): array {
        return $this->guard(function () use ($account, $fromKind, $fromSlot, $toKind, $fromCharacter, $toCharacter, $fromNumber, $toNumber): array {
            if ($this->inventory === null) throw new \DomainException('The commerce inventory is unavailable.');
            return $this->inventory->transfer($account, $fromKind, $fromSlot, $toKind, $fromCharacter, $toCharacter, $fromNumber, $toNumber);
        });
    }

    /**
     * The catalog dimensions of an item, ready for a grid.
     *
     * @return array{width:int,height:int}
     */
    public function dimensions(int $group, int $index): array
    {
        return $this->guard(function () use ($group, $index): array {
            return $this->catalog->dimensions($group, $index);
        });
    }

    /** The number of bytes one item occupies in this deployment. */
    public function cellSize(): int
    {
        return $this->guard(function (): int {
            return $this->codec->byteSize();
        });
    }

    /** Strip the binary shadow of an item. */
    private function normalize(array $item): array
    {
        unset($item['raw'], $item['hex'], $item['binary']);
        return $item;
    }
}
