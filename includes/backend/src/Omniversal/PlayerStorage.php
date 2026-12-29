<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Database\Universal\StorageInterface;

/**
 * The SDK's player storage gateway.
 *
 * Every read and every mutation is delegated to the reviewed universal storage
 * authority. This gateway owns no SQL, no codec, no geometry, no slot rule and
 * no packing rule: the published mapping, the capability registry, the codec
 * framework and the reviewed grid are the only owners of those answers.
 *
 * It adds exactly three things of its own:
 *
 *  - the vocabulary the platform speaks (container names and a container spec);
 *  - the rule that a container the authority cannot answer is absent, never
 *    empty; and
 *  - the rule that a mutation names the item it expects to find, so a slot
 *    that changed underneath the caller is refused instead of overwritten.
 */
final class PlayerStorage implements PlayerStorageInterface
{
    /** The containers the platform can open, in the order it presents them. */
    public const CONTAINERS = ['inventory', 'equipment', 'warehouse', 'ext_warehouse'];

    private StorageInterface $data;

    /** @var callable|null Resolves an item's footprint as ['w'=>int,'h'=>int]. */
    private $resolver;

    private ?CapabilityRegistry $capabilities;

    public function __construct(StorageInterface $data, ?callable $resolver = null, ?CapabilityRegistry $capabilities = null)
    {
        $this->data = $data;
        $this->resolver = $resolver;
        $this->capabilities = $capabilities;
    }

    public function containers(): array
    {
        return self::CONTAINERS;
    }

    /**
     * The authority's readiness for one container.
     *
     * @return array{status:string,reason:string,read_ready:bool,write_ready:bool,table:string}
     */
    public function readiness(string $container): array
    {
        $readiness = $this->capabilities !== null ? (array)$this->capabilities->storageReadiness($container) : [];
        $operation = $this->capabilities !== null ? (array)$this->capabilities->operationStatus($container . '.read') : [];
        $readReady = (bool)($readiness['read_ready'] ?? false);
        $writeReady = (bool)($readiness['write_ready'] ?? false);
        $status = (string)($readiness['status'] ?? $operation['status'] ?? 'unsupported');
        $reason = (string)($readiness['reason'] ?? $operation['reason'] ?? '');
        if ($reason === '' && !$readReady) {
            $reason = 'The storage authority did not answer for this container.';
        }
        return [
            'status' => $status,
            'reason' => $reason,
            'read_ready' => $readReady,
            'write_ready' => $writeReady,
            'table' => (string)($readiness['table'] ?? ''),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function read(string $container, string $account, string $character = '', int $vault = 1): ?array
    {
        switch ($container) {
            case 'inventory':
                return $character === '' ? null : $this->data->getCharacterInventory($character, $account);
            case 'equipment':
                return $character === '' ? null : $this->data->getCharacterEquipment($character, $account);
            case 'warehouse':
                return $this->data->getAccountWarehouse($account);
            case 'ext_warehouse':
                return $this->data->getExtendedWarehouse($account, $vault);
        }
        return null;
    }

    /**
     * The container specification the authority understands.
     *
     * @return array<string, mixed>
     */
    public function spec(string $container, string $account, string $character = '', int $vault = 1): array
    {
        $spec = ['type' => $container, 'account' => $account];
        if ($container === 'inventory' || $container === 'equipment') {
            $spec['character'] = $character;
        } elseif ($container === 'ext_warehouse') {
            $spec['vault_id'] = max(1, $vault);
        }
        return $spec;
    }

    /**
     * The footprint of an item, as the 2D grid needs it.
     *
     * The catalogue owns the answer. When no catalogue answers, the item is
     * treated as a single cell rather than guessed to be wider.
     *
     * @param array<string, mixed> $item
     * @return array{w:int,h:int}
     */
    public function footprint(array $item): array
    {
        if ($this->resolver === null) {
            return ['w' => 1, 'h' => 1];
        }
        $dimensions = ($this->resolver)($item);
        if (!is_array($dimensions)) {
            return ['w' => 1, 'h' => 1];
        }
        return [
            'w' => max(1, (int)($dimensions['w'] ?? $dimensions['width'] ?? 1)),
            'h' => max(1, (int)($dimensions['h'] ?? $dimensions['height'] ?? 1)),
        ];
    }

    /**
     * Insert an item.
     *
     * The authority owns the write gate, the offline proof, the lossless
     * round-trip check, the packing rule and the compare-and-set.
     *
     * @param array<string, mixed>|string $item
     * @param array<string, int>|null $dimensions
     * @return array<string, mixed>
     */
    public function insert(string $account, string $container, string $character, int $vault, $item, ?int $slot, ?array $dimensions = null): array
    {
        $footprint = $dimensions ?? (is_array($item) ? $this->footprint($item) : ['w' => 1, 'h' => 1]);
        return $this->data->insertItem(
            $account,
            $this->spec($container, $account, $character, $vault),
            $item,
            $slot,
            $footprint,
            $this->resolver
        );
    }

    /**
     * Replace the item in a slot.
     *
     * The authority owns the write gate, the offline proof, the lossless
     * round-trip check and the compare-and-set. The replacement is one
     * transaction, so the slot is never empty in between.
     *
     * @param array<string, mixed>|string $item
     * @param array<string, int>|null $dimensions
     * @return array<string, mixed>
     */
    public function replace(string $account, string $container, string $character, int $vault, int $slot, $item, ?array $dimensions = null): array
    {
        $footprint = $dimensions ?? (is_array($item) ? $this->footprint($item) : ['w' => 1, 'h' => 1]);
        return $this->data->replaceItem(
            $account,
            $this->spec($container, $account, $character, $vault),
            $slot,
            $item,
            $footprint,
            $this->resolver
        );
    }

    /**
     * Remove an item.
     *
     * @return array<string, mixed>
     */
    public function remove(string $account, string $container, string $character, int $vault, int $slot, ?string $serial): array
    {
        return $this->data->removeItem(
            $account,
            $this->spec($container, $account, $character, $vault),
            $slot,
            $serial
        );
    }

    /**
     * Move an item within a container or between two containers.
     *
     * @param array<string, int>|null $dimensions
     * @return array<string, mixed>
     */
    public function move(string $account, string $container, string $character, int $vault, int $slot, string $targetContainer, string $targetCharacter, int $targetVault, ?int $targetSlot, ?array $dimensions = null): array
    {
        $footprint = $dimensions ?? ['w' => 1, 'h' => 1];
        return $this->data->moveItem(
            $account,
            $this->spec($container, $account, $character, $vault),
            $slot,
            $this->spec($targetContainer, $account, $targetCharacter, $targetVault),
            $targetSlot,
            $footprint,
            $this->resolver
        );
    }

    /**
     * @param array<string, mixed>|null $container
     * @return array<int, array<string, mixed>>
     */
    public function items(?array $container): array
    {
        if ($container === null) {
            return [];
        }
        $items = $container['all_items'] ?? $container['items'] ?? [];
        if (!is_array($items)) {
            return [];
        }
        ksort($items, SORT_NUMERIC);
        return $items;
    }

    public function writable(?array $container): bool
    {
        return is_array($container) && ($container['write_ready'] ?? false) === true;
    }

    public function refusal(?array $container): ?string
    {
        if (!is_array($container)) {
            return 'The storage authority did not answer for this container.';
        }
        if (($container['write_ready'] ?? false) === true) {
            return null;
        }
        $reason = $container['write_block_reason'] ?? null;
        return is_string($reason) && $reason !== '' ? $reason : 'This container is read only on this deployment.';
    }
}
