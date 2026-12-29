<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Domain\Catalog;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\DatabaseAdapterInterface;
use WebEngine\Backend\Omniversal\Items\ItemCodecInterface;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Commerce\Domain\Items\ItemCatalogService;
use WebEngine\Backend\Omniversal\Items\ItemFields;
use WebEngine\Backend\Commerce\Domain\Items\ItemValidator;
use WebEngine\Backend\Commerce\Domain\Storage\MultiWarehouseService;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\GlobalCatalogSchema as Schema;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Sql;

/**
 * Turns a catalog entry into items in a player's vault.
 *
 * This is the one delivery path. The webshop, the VIP store, community rewards,
 * gift codes and the lottery all call it, so a serial is generated the same way,
 * an item is encoded the same way, and 2D bin packing decides the same way no
 * matter which channel is paying out.
 *
 * The method does not charge anybody. A channel settles its own price first and
 * then asks for delivery, which keeps money and goods separable.
 */
final class ItemRewardService
{
    private SqlConnectionInterface $db;
    private DatabaseAdapterInterface $adapter;
    private ItemCodecInterface $codec;
    private ItemCatalogService $items;
    private MultiWarehouseService $warehouses;
    private GlobalItemCatalog $catalog;

    public function __construct(
        SqlConnectionInterface $db,
        DatabaseAdapterInterface $adapter,
        ItemCodecInterface $codec,
        ItemCatalogService $items,
        MultiWarehouseService $warehouses,
        GlobalItemCatalog $catalog
    ) {
        $this->db = $db;
        $this->adapter = $adapter;
        $this->codec = $codec;
        $this->items = $items;
        $this->warehouses = $warehouses;
        $this->catalog = $catalog;
    }

    /**
     * Deliver one product or package to an account.
     *
     * @param array{character?:?string,vault_id?:?int} $options
     * @return array{channel:string,kind:string,target:int,items:array<int,array<string,mixed>>,vault_id:int,serial_count:int}
     */
    public function deliver(
        string $account,
        string $targetKind,
        int $targetId,
        array $options = [],
        string $channel = 'webshop'
    ): array {
        Sql::account($account);
        $channel = Schema::channel($channel);
        $targetKind = Schema::targetKind($targetKind);
        if ($targetId < 1) throw new \DomainException('Choose an item or a package to deliver.');

        $resolved = $this->resolve($targetKind, $targetId);
        if (!$resolved['items']) throw new \DomainException('That catalog entry contains no items.');

        $character = isset($options['character']) && is_string($options['character']) && trim($options['character']) !== ''
            ? trim($options['character']) : null;
        if ($character !== null) Sql::text($character, 10, 'character');
        $preferredVault = isset($options['vault_id']) && $options['vault_id'] !== null && $options['vault_id'] !== ''
            ? (int)$options['vault_id'] : null;

        $definitions = $this->normalise($resolved['items']);

        $run = function () use ($account, $character, $preferredVault, $definitions, $channel, $targetKind, $targetId): array {
            $encoded = [];
            $delivered = [];
            foreach ($definitions as $definition) {
                $serial = $this->adapter->serials()->next();
                $definition['serial'] = $serial;
                $binary = $this->codec->encode($definition);
                $dimensions = $this->items->dimensions((int)$definition['group'], (int)$definition['index']);
                $encoded[] = [
                    'binary' => $binary,
                    'width' => (int)$dimensions['width'],
                    'height' => (int)$dimensions['height'],
                    'group' => (int)$definition['group'],
                    'index' => (int)$definition['index'],
                ];
                $delivered[] = [
                    'group' => (int)$definition['group'],
                    'index' => (int)$definition['index'],
                    'serial' => $serial,
                    'level' => (int)$definition['level'],
                    'durability' => (int)$definition['durability'],
                    'name' => (string)($definition['name'] ?? ''),
                ];
            }
            // One packing pass for the whole batch: a package is only promised if
            // every one of its items fits at the same time.
            $result = $this->warehouses->deliverItemsInTransaction($account, $encoded, $preferredVault);
            foreach ($result['slots'] as $index => $slot) {
                if (isset($delivered[$index])) {
                    $delivered[$index]['slot'] = $slot;
                    $delivered[$index]['vault_id'] = (int)$result['vault_id'];
                }
            }
            unset($character);
            return [
                'channel' => $channel,
                'kind' => $targetKind,
                'target' => $targetId,
                'items' => $delivered,
                'vault_id' => (int)$result['vault_id'],
                'serial_count' => count($delivered),
            ];
        };

        return $this->db->inTransaction() ? $run() : $this->db->transaction($run);
    }

    /**
     * Expand a catalog entry into the flat list of items it delivers.
     *
     * A package member may repeat, because a member carries a quantity.
     */
    public function resolve(string $targetKind, int $targetId): array
    {
        $targetKind = Schema::targetKind($targetKind);
        if ($targetKind === 'package') {
            $package = $this->catalog->package($targetId);
            if ($package === null || !$package['is_enabled']) {
                throw new \DomainException('That package is unavailable.');
            }
            $items = [];
            foreach ($package['items'] as $member) {
                for ($copy = 0; $copy < max(1, (int)$member['quantity']); ++$copy) {
                    $items[] = $member;
                }
            }
            return ['title' => (string)$package['name'], 'items' => $items];
        }
        $product = $this->catalog->product($targetId);
        if ($product === null || !$product['is_enabled']) {
            throw new \DomainException('That item is unavailable.');
        }
        return ['title' => (string)$product['title'], 'items' => [$product]];
    }

    /**
     * Validate one catalog item against the emulator and attach its dimensions.
     *
     * Every channel delivers through here, so an option the emulator does not
     * support is refused the same way whichever channel paid for it.
     */
    private function normalise(array $items): array
    {
        $capabilities = $this->adapter->capabilities();
        $result = [];
        foreach ($items as $item) {
            $request = [
                'group' => (int)($item['group'] ?? $item['item_group'] ?? 0),
                'index' => (int)($item['index'] ?? $item['item_index'] ?? 0),
                'level' => (int)($item['level'] ?? $item['item_level'] ?? 0),
                'durability' => (int)($item['durability'] ?? $item['item_durability'] ?? 0),
                'additional' => (int)($item['additional'] ?? $item['item_additional'] ?? 0),
                'skill' => (bool)($item['skill'] ?? $item['item_skill'] ?? false),
                'luck' => (bool)($item['luck'] ?? $item['item_luck'] ?? false),
                'excellent' => (int)($item['excellent'] ?? $item['item_excellent'] ?? 0),
                'ancient' => (int)($item['ancient'] ?? $item['item_ancient'] ?? 0),
                'harmony' => (int)($item['harmony'] ?? $item['harmony'] ?? 0),
                'option380' => (bool)($item['option380'] ?? $item['item_option380'] ?? false),
                // The catalogue stores a list of socket options and the codec
                // speaks five bytes, so the list is read the same way the
                // preview reads it.
                'sockets' => ItemFields::socketBytes($item['sockets'] ?? $item['item_sockets'] ?? ''),
            ];
            $definition = $this->items->definition($request['group'], $request['index']);
            // The level limit of the item's own catalogue entry gates the item,
            // so a product may not promise a level the game would strip on the
            // next save. The rule lives in the validator, so the catalogue
            // preview and this delivery cannot disagree about it.
            $normalised = ItemValidator::validateProductItem($request, $capabilities, $definition);
            $normalised['name'] = (string)($definition['name'] ?? ('Item (' . $normalised['group'] . ',' . $normalised['index'] . ')'));
            $result[] = $normalised;
        }
        if (!$result) throw new \DomainException('That catalog entry contains no items.');
        return $result;
    }
}
