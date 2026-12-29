<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Api;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\DatabaseAdapterInterface;
use WebEngine\Backend\Omniversal\Items\ItemCodecInterface;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Commerce\Domain\Storage\MultiWarehouseService;
use WebEngine\Backend\Commerce\Domain\Storage\StorageService;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Audit;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Sql;

/**
 * Inventories and warehouses behind one door.
 *
 * A module asks for a layout, for free space, or for an item to be placed,
 * removed, moved or transferred. It never reads a storage blob, never names a
 * cell and never opens a transaction.
 */
final class InventoryGateway
{
    use ApiGuard;

    private SqlConnectionInterface $connection;
    private DatabaseAdapterInterface $adapter;
    private ItemCodecInterface $codec;
    private StorageService $storage;
    private MultiWarehouseService $warehouses;
    private string $schema;

    public function __construct(
        SqlConnectionInterface $connection,
        DatabaseAdapterInterface $adapter,
        ItemCodecInterface $codec,
        StorageService $storage,
        MultiWarehouseService $warehouses,
        string $schema = 'dbo'
    ) {
        $this->connection = $connection;
        $this->adapter = $adapter;
        $this->codec = $codec;
        $this->storage = $storage;
        $this->warehouses = $warehouses;
        $this->schema = $schema;
    }

    /**
 * The geometry of one container.
     *
     * @return array{kind:string,width:int,height:int,offset:int,slots:int,item_bytes:int,model:string}
     */
    public function layout(string $kind): array
    {
        return $this->guard(function () use ($kind): array {
            $kind = $this->kind($kind);
            $layout = $this->adapter->storage($kind)->layout();
            return [
                'kind' => $kind,
                'width' => (int)($layout['width'] ?? 0),
                'height' => (int)($layout['height'] ?? 0),
                'offset' => (int)($layout['offset'] ?? 0),
                'slots' => (int)($layout['slots'] ?? 0),
                'item_bytes' => (int)($layout['item_bytes'] ?? 0),
                'model' => $this->warehouses->detectStorageModel(),
            ];
        });
    }

    /**
 * The items held by one container.
     *
     * @return array<int,array{slot:int,item:array<string,mixed>,width:int,height:int,x:int,y:int,equipment:bool}>
     */
    public function contents(string $account, string $kind, ?string $character = null, int $number = 0): array
    {
        return $this->guard(function () use ($account, $kind, $character, $number): array {
            $kind = $this->kind($kind);
            Sql::account($account);
            $container = $this->adapter->storage($kind);
            $snapshot = $container->read($account, $character, $number, false);
            // The grid covers the region the account may use. The cells past
            // it are neither decoded nor presented.
            $map = $this->accessibleGrid($kind, $account, $number)->inspect($snapshot['binary']);
            $items = [];
            foreach ($map['equipment'] as $slot => $item) {
                $items[] = $this->entry((int)$slot, $item, 1, 1, 0, 0, true);
            }
            foreach ($map['anchors'] as $slot => $anchor) {
                $items[] = $this->entry((int)$slot, $anchor['item'], (int)$anchor['width'], (int)$anchor['height'], (int)$anchor['x'], (int)$anchor['y'], false);
            }
            usort($items, static function (array $left, array $right): int { return $left['slot'] <=> $right['slot']; });
            return $items;
        });
    }

    /**
 * The free space of one container.
     *
     * @return array{kind:string,container:string,total:int,used:int,free:int,cells:int,occupancy:array<int,array<int,int|null>>}
     */
    public function freeSlots(string $account, string $kind, ?string $character = null, int $number = 0): array
    {
        return $this->guard(function () use ($account, $kind, $character, $number): array {
            $kind = $this->kind($kind);
            Sql::account($account);
            $container = $this->adapter->storage($kind);
            $snapshot = $container->read($account, $character, $number, false);
            $map = $this->accessibleGrid($kind, $account, $number)->inspect($snapshot['binary']);
            $used = 0;
            $cells = 0;
            foreach ($map['occupancy'] as $row) {
                foreach ($row as $cell) {
                    $cells++;
                    if ($cell !== null) $used++;
                }
            }
            // The capacity a player may use is the accessible region, not the
            // physical length of the column.
            $layout = $this->adapter->storage($kind)->layout();
            $total = $kind === 'inventory' ? (int)($layout['slots'] ?? $cells) : $cells;
            return [
                'kind' => $kind,
                'container' => StorageService::containerKey($kind, $character, $number),
                'total' => $total,
                'used' => $used,
                'free' => max(0, $total - $used),
                'cells' => $cells,
                'occupancy' => $map['occupancy'],
            ];
        });
    }

    /**
     * Put an item into a container.
     *
     * @return array{slot:int,item:array<string,mixed>}
     */
    public function place(string $account, string $kind, array $item, ?string $character = null, int $number = 0, ?int $slot = null): array
    {
        return $this->guard(function () use ($account, $kind, $item, $character, $number, $slot): array {
            $kind = $this->kind($kind);
            Sql::account($account);
            if (!isset($item['group'], $item['index'])) throw new \DomainException('Define the item to place.');
            unset($item['raw'], $item['hex']);
            if (!isset($item['serial']) || (string)$item['serial'] === '0') {
                throw new \DomainException('Only an item with a verified serial can be placed.');
            }
            $binary = $this->codec->encode($item);
            if ($binary === '') throw new \DomainException('The item could not be encoded.');
            $placed = $this->atomic(function () use ($account, $kind, $binary, $character, $number, $slot): int {
                return $this->storage->deliverInTransaction($account, $kind, $binary, $character, $number, $slot);
            });
            $decoded = $this->codec->decode($binary);
            return ['slot' => $placed, 'item' => $decoded === null ? [] : $this->normalize($decoded)];
        });
    }

    /**
     * Take an item out of a container into escrow.
     *
     * The reservation is the handle that puts the item back, so a failed
     * operation never destroys an item.
     *
     * @return array{reservation:int,slot:int,item:array<string,mixed>,source:string,vault_number:int}
     */
    public function remove(string $account, string $kind, int $slot, ?string $character = null, int $number = 0, string $module = 'commerce.api'): array
    {
        return $this->guard(function () use ($account, $kind, $slot, $character, $number, $module): array {
            $kind = $this->kind($kind);
            Sql::account($account);
            Sql::text($module, 30, 'owning module');
            $reservation = $this->storage->reserve($account, $kind, $slot, $module, $character, $number);
            return [
                'reservation' => (int)$reservation['id'],
                'slot' => (int)$reservation['slot'],
                'item' => $this->normalize((array)$reservation['item']),
                'source' => (string)$reservation['source'],
                'vault_number' => (int)$reservation['vault_number'],
            ];
        });
    }

    /** Put an escrowed item back into its container. */
    public function restore(int $reservation, string $account, string $module = 'commerce.api', string $actor = 'commerce.api', string $ip = '127.0.0.1'): array
    {
        return $this->guard(function () use ($reservation, $account, $module, $actor, $ip): array {
            Sql::account($account);
            Sql::text($module, 30, 'owning module');
            $result = $this->storage->restore($reservation, $account, $module, $actor, $ip);
            return ['slot' => (int)($result['slot'] ?? 0), 'reservation' => $reservation];
        });
    }

    /**
     * Move an item to another slot of the same container, or to the first free slot.
     *
     * @return array{from:int,to:int,item:array<string,mixed>}
     */
    public function move(string $account, string $kind, int $from, ?int $to = null, ?string $character = null, int $number = 0, string $module = 'commerce.api'): array
    {
        return $this->guard(function () use ($account, $kind, $from, $to, $character, $number, $module): array {
            $kind = $this->kind($kind);
            Sql::account($account);
            Sql::text($module, 30, 'owning module');
            $reservation = $this->storage->reserve($account, $kind, $from, $module, $character, $number);
            $item = (array)$reservation['item'];
            $binary = $this->codec->encode($item);
            try {
                $slot = $this->atomic(function () use ($account, $kind, $binary, $character, $number, $to): int {
                    return $this->storage->deliverInTransaction($account, $kind, $binary, $character, $number, $to);
                });
            } catch (\Throwable $error) {
                $this->storage->restore((int)$reservation['id'], $account, $module, 'commerce.api', '127.0.0.1');
                throw $error;
            }
            return ['from' => (int)$from, 'to' => $slot, 'item' => $this->normalize($item)];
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
            $fromKind = $this->kind($fromKind);
            $toKind = $this->kind($toKind);
            Sql::account($account);
            $result = $this->storage->transfer($account, $fromKind, $fromSlot, $toKind, $fromCharacter, $toCharacter, $fromNumber, $toNumber);
            return [
                'from' => StorageService::containerKey($fromKind, $fromCharacter, $fromNumber),
                'to' => StorageService::containerKey($toKind, $toCharacter, $toNumber),
                'slot' => (int)($result['slot'] ?? 0),
                'item' => $this->normalize((array)($result['item'] ?? [])),
            ];
        });
    }

    /**
 * The vaults of an account.
     *
 * @return array<int,array<string,mixed>>
     */
    public function vaults(string $account): array
    {
        return $this->guard(function () use ($account): array {
            Sql::account($account);
            // A vault list is a list of vaults. The items live in an inspection.
            $vaults = $this->warehouses->listVaults($account, false);
            $summary = [];
            foreach ($vaults['vaults'] ?? [] as $vault) {
                $summary[] = $this->vaultEntry($vault);
            }
            return $summary;
        });
    }

    /**
     * The vault summary of an account: every vault and the active one.
     *
     * @return array{account:string,model:string,active_vault:int,vaults:array<int,array<string,mixed>>}
     */
    public function vaultSummary(string $account): array
    {
        return $this->guard(function () use ($account): array {
            Sql::account($account);
            // A vault list is a list of vaults. The items live in an inspection.
            $summary = $this->warehouses->listVaults($account, false);
            $vaults = [];
            foreach ($summary['vaults'] ?? [] as $vault) {
                $vaults[] = $this->vaultEntry($vault);
            }
            return [
                'account' => $account,
                'model' => (string)($summary['model'] ?? $this->warehouses->detectStorageModel()),
                'active_vault' => (int)($summary['active_vault'] ?? 0),
                'vaults' => $vaults,
            ];
        });
    }

    /**
 * One vault with its items.
     *
     * @return array<string,mixed>
     */
    public function inspectVault(string $account, int $vault = 0): array
    {
        return $this->guard(function () use ($account, $vault): array {
            Sql::account($account);
            $inspection = $this->warehouses->inspectVault($account, $vault);
            // The binary shadow of an item never leaves the gateway.
            foreach ($inspection['items'] ?? [] as $index => $entry) {
                if (!is_array($entry)) continue;
                unset($entry['hex'], $entry['raw_item']);
                if (isset($entry['item']) && is_array($entry['item'])) unset($entry['item']['raw']);
                $inspection['items'][$index] = $entry;
            }
            return $inspection;
        });
    }

    /** Switch the in game active vault of an account. */
    public function switchVault(string $account, int $vault): array
    {
        return $this->guard(function () use ($account, $vault): array {
            Sql::account($account);
            if ($vault < 0 || $vault > 1000) throw new \DomainException('Choose a valid warehouse vault number.');
            return $this->warehouses->switchActiveVault($account, $vault);
        });
    }

    private function grid(string $kind)
    {
        return $this->storage->grid($kind);
    }

    /**
     * The grid of a container, limited to the region the account may use.
     */
    private function accessibleGrid(string $kind, string $account, int $number = 0)
    {
        return $this->storage->accessibleGrid($kind, $account, $number);
    }

    private function kind(string $kind): string
    {
        $kind = strtolower(trim($kind));
        if (!in_array($kind, ['inventory', 'warehouse', 'ext_warehouse'], true)) {
            throw new \DomainException('Choose a valid storage container.');
        }
        return $kind;
    }

    /** @return array<string,mixed> */
    private function vaultEntry(array $vault): array
    {
        return [
            'vault_id' => (int)($vault['vault_id'] ?? 0),
            'label' => (string)($vault['label'] ?? ''),
            'is_primary' => (bool)($vault['is_primary'] ?? false),
            'is_active' => (bool)($vault['is_active'] ?? false),
            'is_available' => (bool)($vault['is_available'] ?? false),
            'locked' => (bool)($vault['locked'] ?? false),
            'money' => (int)($vault['money'] ?? 0),
            'width' => (int)($vault['width'] ?? 0),
            'height' => (int)($vault['height'] ?? 0),
            'total_slots' => (int)($vault['total_slots'] ?? 0),
            'used_slots' => (int)($vault['used_slots'] ?? 0),
            'free_slots' => (int)($vault['free_slots'] ?? 0),
            'item_count' => (int)($vault['item_count'] ?? 0),
        ];
    }

    /** @return array{slot:int,item:array<string,mixed>,width:int,height:int,x:int,y:int,equipment:bool} */
    private function entry(int $slot, array $item, int $width, int $height, int $x, int $y, bool $equipment): array
    {
        return [
            'slot' => $slot,
            'item' => $this->normalize($item),
            'width' => $width,
            'height' => $height,
            'x' => $x,
            'y' => $y,
            'equipment' => $equipment,
        ];
    }

    /** Strip the binary shadow of an item so no module ever receives raw bytes. */
    private function normalize(array $item): array
    {
        unset($item['raw'], $item['hex'], $item['binary']);
        return $item;
    }

    private function atomic(callable $operation)
    {
        if ($this->connection->inTransaction()) return $operation();
        return $this->connection->transaction($operation);
    }
}
