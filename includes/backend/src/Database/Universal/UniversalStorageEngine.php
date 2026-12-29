<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Game\PublishedAuthority;
use WebEngine\Backend\Omniversal\Storage\GridMapService;

/**
 * Shared Inventory, Equipment, Warehouse, and Extended Storage Engine.
 *
 * Centralizes all item-bearing storage access for Character Inventories,
 * Equipped Items, Account Warehouses, and Extended Warehouses. Enforces:
 *  - Account ownership verification
 *  - Account/character offline verification before writes
 *  - Warehouse password lock protection
 *  - Lossless binary codec round-trip verification before writes
 *  - 2D grid occupancy and equipment slot range checks
 *  - Atomic Compare-And-Swap (CAS) binary updates inside transactions
 */
final class UniversalStorageEngine implements StorageInterface
{
    /**
     * The storage roles a reviewed draft must name to own a container.
     *
     * The storage engine names a container in roles; the draft publishes its
     * reviewed identifiers under the discovery's own constant keys. The role
     * vocabulary therefore has one translation instead of a second spelling,
     * and a domain the draft cannot name completely stays with the discovery.
     */
    private const DRAFT_OWNED_ROLES = [
        'character' => ['name', 'account_id', 'inventory', 'zen'],
    ];

    private ConnectionProvider $connections;
    private UniversalDataAccess $dataAccess;
    private ItemCodecFramework $codecs;
    private UniversalMutationGateway $mutations;

    public function __construct(
        ConnectionProvider $connections,
        UniversalDataAccess $dataAccess,
        ?ItemCodecFramework $codecs = null,
        array $mutationPolicy = []
    ) {
        $this->connections = $connections;
        $this->dataAccess = $dataAccess;
        $this->codecs = $codecs ?? new ItemCodecFramework();
        $this->mutations = new UniversalMutationGateway($connections, $dataAccess->mapping(), $mutationPolicy);
    }

    public function codecs(): ItemCodecFramework
    {
        return $this->codecs;
    }

    /** One session for a module batch; callback never receives SQL or commit authority. */
    public function gameDataTransaction(string $account, callable $operation)
    {
        return $this->mutations->storageTransaction($account,function(\dB $db)use($account,$operation){
            $tx=new GameDataTransaction(
                function(array $target,$item,?int $slot,array $dimensions,callable $resolver)use($db,$account):array{
                    $target=GameData::container($account,$target);
                    $resolver=GameData::dimensions($dimensions,$resolver);
                    return $this->insertWithinTransaction($db,$account,$target,$item,$slot,$dimensions,$resolver);
                },
                function(array $source,int $slot,string $serial)use($db,$account):array{
                    if ($serial==='') throw new \InvalidArgumentException('Expected item serial is required.');
                    return $this->removeWithinTransaction($db,$account,GameData::container($account,$source),$slot,$serial);
                },
                function(array $source,int $slot,array $target,?int $targetSlot,array $dimensions,callable $resolver)use($db,$account):array{
                    $source=GameData::container($account,$source);$target=GameData::container($account,$target);
                    $resolver=GameData::dimensions($dimensions,$resolver);
                    return $this->moveWithinTransaction($db,$account,$source,$slot,$target,$targetSlot,$dimensions,$resolver);
                }
            );
            try { $result=$operation($tx);$tx->assertSuccessful();return $result; }
            finally { $tx->close(); }
        });
    }

    /**
     * Read and decode a character's inventory (including equipment and 2D bag slots).
     *
     * @return array<string, mixed>|null
     */
    public function getCharacterInventory(string $character, ?string $account = null): ?array
    {
        $spec = $this->resolveContainerSpec([
            'type' => 'inventory',
            'character' => $character,
            'account' => $account,
        ]);
        $loaded = $this->loadRawContainer($spec);
        if ($loaded === null) {
            return null;
        }

        $parsed = $this->parseContainerBlob($loaded['binary'], $spec);
        return [
            'container_type' => 'inventory',
            'character' => $loaded['character'],
            'account_id' => $loaded['account_id'],
            'zen' => $loaded['money'],
            'inventory_hex' => strtoupper(bin2hex($loaded['binary'])),
            'item_format' => $spec['item_format'],
            'geometry' => $spec['geometry'],
            'codec' => $spec['codec'],
            'write_ready' => $parsed['write_ready'],
            'write_block_reason' => $parsed['write_block_reason'],
            'equipment_slots' => $parsed['equipment_slots'],
            'bag_items' => $parsed['bag_items'],
            'all_items' => $parsed['all_items'],
        ];
    }

    /**
     * Read and decode a character's equipped items (slots 0..offset-1) with slot descriptions.
     *
     * @return array<string, mixed>|null
     */
    public function getCharacterEquipment(string $character, ?string $account = null): ?array
    {
        $inv = $this->getCharacterInventory($character, $account);
        if ($inv === null) {
            return null;
        }

        return [
            'character' => $inv['character'],
            'account_id' => $inv['account_id'],
            'codec' => $inv['codec'],
            'item_bytes' => $inv['geometry']['item_bytes'],
            'equipment_slot_count' => $inv['geometry']['offset'],
            'write_ready' => $inv['write_ready'],
            'slots' => $inv['equipment_slots'],
        ];
    }

    /**
     * Read and decode an account's primary warehouse.
     *
     * @return array<string, mixed>|null
     */
    public function getAccountWarehouse(string $account): ?array
    {
        $spec = $this->resolveContainerSpec([
            'type' => 'warehouse',
            'account' => $account,
        ]);
        $loaded = $this->loadRawContainer($spec);
        if ($loaded === null) {
            return null;
        }

        $parsed = $this->parseContainerBlob($loaded['binary'], $spec);
        return [
            'container_type' => 'warehouse',
            'account_id' => $loaded['account_id'],
            'vault_id' => 0,
            'money' => $loaded['money'],
            'locked' => $loaded['locked'],
            'items_hex' => strtoupper(bin2hex($loaded['binary'])),
            'item_format' => $spec['item_format'],
            'geometry' => $spec['geometry'],
            'codec' => $spec['codec'],
            'write_ready' => $parsed['write_ready'] && !$loaded['locked'],
            'write_block_reason' => $loaded['locked'] ? 'Warehouse is protected by a vault lock password.' : $parsed['write_block_reason'],
            'items' => $parsed['bag_items'],
        ];
    }

    /**
     * Read and decode an account's extended warehouse vault page.
     *
     * @return array<string, mixed>|null
     */
    public function getExtendedWarehouse(string $account, int $vaultId = 1): ?array
    {
        $spec = $this->resolveContainerSpec([
            'type' => 'ext_warehouse',
            'account' => $account,
            'vault_id' => max(1, $vaultId),
        ]);
        if (!$spec['available']) {
            return null;
        }
        $loaded = $this->loadRawContainer($spec);
        if ($loaded === null) {
            return null;
        }

        $parsed = $this->parseContainerBlob($loaded['binary'], $spec);
        return [
            'container_type' => 'ext_warehouse',
            'account_id' => $loaded['account_id'],
            'vault_id' => max(1, $vaultId),
            'money' => $loaded['money'],
            'locked' => $loaded['locked'],
            'items_hex' => strtoupper(bin2hex($loaded['binary'])),
            'item_format' => $spec['item_format'],
            'geometry' => $spec['geometry'],
            'codec' => $spec['codec'],
            'write_ready' => $parsed['write_ready'],
            'write_block_reason' => $parsed['write_block_reason'],
            'items' => $parsed['bag_items'],
        ];
    }

    /**
     * Read a single slot from a storage container.
     *
     * @param array<string, mixed> $containerSpec ['type' => 'inventory'|'equipment'|'warehouse'|'ext_warehouse', 'account' => ..., 'character' => ..., 'vault_id' => ...]
     * @return array<string, mixed>|null
     */
    public function readItem(array $containerSpec, int $slotIndex): ?array
    {
        $spec = $this->resolveContainerSpec($containerSpec);
        $loaded = $this->loadRawContainer($spec);
        if ($loaded === null) {
            return null;
        }

        $byteWidth = $spec['geometry']['item_bytes'];
        $totalSlots = intdiv(strlen($loaded['binary']), $byteWidth);
        if ($slotIndex < 0 || $slotIndex >= $totalSlots) {
            throw new \OutOfBoundsException(sprintf('Slot index %d is out of range (0..%d).', $slotIndex, max(0, $totalSlots - 1)));
        }

        $rawSlot = substr($loaded['binary'], $slotIndex * $byteWidth, $byteWidth);
        $decoded = $this->codecs->decodeItem($rawSlot, $spec['codec'], $spec['layout_id']);
        if ($decoded === null) {
            return null;
        }

        $decoded['slot'] = $slotIndex;
        return $decoded;
    }

    /**
     * Compute available 2D grid coordinates for an item of width $w and height $h inside a loaded container.
     *
     * @param array<string, mixed> $container Result of getCharacterInventory(), getAccountWarehouse(), or getExtendedWarehouse()
     * @param array{w?: int, h?: int, width?: int, height?: int}|int $dimensions
     * @param callable|null $dimensionResolver Optional callback fn(array $decodedItem): array{w: int, h: int}
     * @return array<int, array{slot: int, x: int, y: int}>
     */
    public function getAvailableSlots(array $container, $dimensions = ['w' => 1, 'h' => 1], ?callable $dimensionResolver = null): array
    {
        $itemW = is_array($dimensions) ? (int)($dimensions['w'] ?? $dimensions['width'] ?? 1) : 1;
        $itemH = is_array($dimensions) ? (int)($dimensions['h'] ?? $dimensions['height'] ?? 1) : 1;
        $itemW = max(1, min(8, $itemW));
        $itemH = max(1, min(15, $itemH));

        $geometry = $container['geometry'] ?? [];
        $gridW = (int)($geometry['width'] ?? 8);
        $gridH = (int)($geometry['height'] ?? 15);
        $offset = (int)($geometry['offset'] ?? 0);

        $hex = (string)($container['inventory_hex'] ?? $container['items_hex'] ?? '');
        $binary = $hex !== '' ? (string)hex2bin($hex) : '';
        $codecObj = $this->codecs->resolveCodec((string)($container['codec'] ?? 'muemu-16'));
        $byteWidth = (int)($geometry['item_bytes'] ?? $codecObj->itemBytes());

        $resolver = $dimensionResolver ?? static function (array $decoded): array {
            return [
                'w' => max(1, (int)($decoded['width'] ?? $decoded['w'] ?? 1)),
                'h' => max(1, (int)($decoded['height'] ?? $decoded['h'] ?? 1)),
            ];
        };

        $matrix = $this->buildOccupancyMatrix($binary, $gridW, $gridH, $offset, $byteWidth, $codecObj, $resolver);
        $available = [];

        for ($y = 0; $y <= $gridH - $itemH; $y++) {
            for ($x = 0; $x <= $gridW - $itemW; $x++) {
                $fits = true;
                for ($dy = 0; $dy < $itemH; $dy++) {
                    for ($dx = 0; $dx < $itemW; $dx++) {
                        if ($matrix[$y + $dy][$x + $dx] !== null) {
                            $fits = false;
                            break 2;
                        }
                    }
                }
                if ($fits) {
                    $available[] = [
                        'slot' => $offset + ($y * $gridW) + $x,
                        'x' => $x,
                        'y' => $y,
                    ];
                }
            }
        }

        return $available;
    }

    /**
     * Decode a single item slot binary or hex payload.
     *
     * @return array<string, mixed>|null
     */
    public function decodeItem(string $raw, ?string $codecId = null, ?string $layoutId = null): ?array
    {
        $resolvedCodec = $codecId ?? $this->defaultCodecId();
        return $this->codecs->decodeItem($raw, $resolvedCodec, $layoutId);
    }

    /**
     * Encode a normalized item array into raw binary bytes.
     *
     * @param array<string, mixed> $item
     */
    public function encodeItem(array $item, ?string $codecId = null, ?string $layoutId = null): string
    {
        $resolvedCodec = $codecId ?? $this->defaultCodecId();
        return $this->codecs->encodeItem($item, $resolvedCodec, $layoutId);
    }

    /**
     * Validate a normalized item array for a given operation.
     *
     * @param array<string, mixed> $item
     * @return array{valid: bool, errors: array<int, string>}
     */
    public function validateItem(array $item, ?string $codecId = null, string $operation = 'write'): array
    {
        $resolvedCodec = $codecId ?? $this->defaultCodecId();
        return $this->codecs->validateItem($item, $resolvedCodec, $operation);
    }

    /**
     * Atomically insert an item into a target storage container.
     *
     * @param string $account Owning account ID
     * @param array<string, mixed> $targetSpec ['type' => 'warehouse'|'ext_warehouse'|'inventory'|'equipment', 'character' => ?, 'vault_id' => ?]
     * @param array<string, mixed>|string $itemOrRaw Normalized item array or raw item bytes/hex
     * @param int|null $targetSlot Explicit slot index, or null to auto-select first available 2D slot
     * @param array{w?: int, h?: int} $dimensions Item width/height for 2D grid checks
     * @param callable|null $dimensionResolver Optional callback fn(array $decoded): array{w: int, h: int}
     * @return array<string, mixed>
     */
    public function insertItem(
        string $account,
        array $targetSpec,
        $itemOrRaw,
        ?int $targetSlot = null,
        array $dimensions = ['w' => 1, 'h' => 1],
        ?callable $dimensionResolver = null
    ): array {
        return $this->mutations->storageTransaction($account, function(\dB $db) use ($account, $targetSpec, $itemOrRaw, $targetSlot, $dimensions, $dimensionResolver): array {
            return $this->insertWithinTransaction($db, $account, $targetSpec, $itemOrRaw, $targetSlot, $dimensions, $dimensionResolver);
        });
    }

    private function insertWithinTransaction(\dB $db, string $account, array $targetSpec, $itemOrRaw, ?int $targetSlot, array $dimensions, ?callable $dimensionResolver): array
    {
        $targetSpec['account'] = $account;
        $spec = $this->resolveContainerSpec($targetSpec);
        $this->assertContainerWritable($account, $spec);

        $byteWidth = $spec['geometry']['item_bytes'];
        [$itemBinary, $decodedItem] = $this->encodeItemForWrite($itemOrRaw, $spec, $byteWidth);

        $loaded = $this->loadRawContainer($spec, $db);
        if ($loaded === null) {
            throw new \DomainException('Target storage container record does not exist.');
        }
        if ($loaded['locked']) {
            throw new \DomainException('Target warehouse is locked by a password.');
        }

        $blob = $loaded['binary'];
        $roundTrip = $this->codecs->verifyRoundTrip($spec['codec'], $spec['layout_id'], $blob);
        if (!$roundTrip['write_ready']) {
            throw new \DomainException('Target storage container is read-only: ' . $roundTrip['reason']);
        }

        $resolvedSlot = $this->resolveAndValidateTargetSlot($blob, $spec, $targetSlot, $dimensions, $dimensionResolver);
        $updatedBlob = substr_replace($blob, $itemBinary, $resolvedSlot * $byteWidth, $byteWidth);

        $this->executeCasUpdate($db, $spec, $blob, $updatedBlob);

        return [
            'inserted' => true,
            'container_type' => $spec['type'],
            'slot' => $resolvedSlot,
            'item' => $decodedItem,
        ];
    }

    /**
     * Encode an item for a write and prove it round-trips.
     *
     * The item is validated, encoded and decoded again before it is allowed
     * near a container, so a payload that cannot be read back the way it was
     * written never reaches a row.
     *
     * @param array<string,mixed>|string $itemOrRaw
     * @param array<string,mixed> $spec
     * @return array{0:string,1:array<string,mixed>}
     */
    private function encodeItemForWrite($itemOrRaw, array $spec, int $byteWidth): array
    {
        if (is_array($itemOrRaw)) {
            $validation = $this->codecs->validateItem($itemOrRaw, $spec['codec'], 'write');
            if (!$validation['valid']) {
                throw new \DomainException('Cannot insert invalid item: ' . implode(' ', $validation['errors']));
            }
            $itemBinary = $this->codecs->encodeItem($itemOrRaw, $spec['codec'], $spec['layout_id']);
            $decodedItem = $this->codecs->decodeItem($itemBinary, $spec['codec'], $spec['layout_id']);
            return [$itemBinary, $decodedItem];
        }
        $rawStr = (string)$itemOrRaw;
        $decodedItem = $this->codecs->decodeItem($rawStr, $spec['codec'], $spec['layout_id']);
        if ($decodedItem === null) {
            throw new \DomainException('Cannot insert an empty item payload.');
        }
        $itemBinary = (strlen($rawStr) === $byteWidth * 2 && ctype_xdigit($rawStr))
            ? (string)hex2bin($rawStr)
            : $rawStr;
        $reEncoded = $this->codecs->encodeItem($decodedItem, $spec['codec'], $spec['layout_id']);
        if ($reEncoded !== $itemBinary) {
            throw new \DomainException('Item binary failed lossless round-trip verification; insertion blocked.');
        }
        return [$itemBinary, $decodedItem];
    }

    /**
     * Atomically replace the item in a container slot.
     *
     * The replacement is one transaction: the container is read, the new bytes
     * are written over the old ones and the container is committed once. A
     * remove followed by an insert would leave a window in which the slot is
     * empty and the item is in neither place.
     *
     * @param array<string,mixed> $targetSpec
     * @param array<string,mixed>|string $itemOrRaw
     * @param array<string,int> $dimensions
     * @return array<string,mixed>
     */
    public function replaceItem(
        string $account,
        array $targetSpec,
        int $slot,
        $itemOrRaw,
        array $dimensions = ['w' => 1, 'h' => 1],
        ?callable $dimensionResolver = null
    ): array {
        return $this->mutations->storageTransaction($account, function(\dB $db) use ($account, $targetSpec, $slot, $itemOrRaw, $dimensions, $dimensionResolver): array {
            $targetSpec['account'] = $account;
            $spec = $this->resolveContainerSpec($targetSpec);
            $this->assertContainerWritable($account, $spec);
            $byteWidth = (int)$spec['geometry']['item_bytes'];
            [$itemBinary, $decodedItem] = $this->encodeItemForWrite($itemOrRaw, $spec, $byteWidth);

            $loaded = $this->loadRawContainer($spec, $db);
            if ($loaded === null) {
                throw new \DomainException('Target storage container record does not exist.');
            }
            if ($loaded['locked']) {
                throw new \DomainException('Target warehouse is locked by a password.');
            }
            $blob = $loaded['binary'];
            $roundTrip = $this->codecs->verifyRoundTrip($spec['codec'], $spec['layout_id'], $blob);
            if (!$roundTrip['write_ready']) {
                throw new \DomainException('Target storage container is read-only: ' . $roundTrip['reason']);
            }
            $totalSlots = intdiv(strlen($blob), $byteWidth);
            if ($slot < 0 || $slot >= $totalSlots) {
                throw new \OutOfBoundsException('Invalid container slot.');
            }
            $current = $this->codecs->decodeItem(substr($blob, $slot * $byteWidth, $byteWidth), $spec['codec'], $spec['layout_id']);
            if ($current === null) {
                throw new \DomainException('The slot holds no item to replace.');
            }
            $updatedBlob = substr_replace($blob, $itemBinary, $slot * $byteWidth, $byteWidth);
            $this->executeCasUpdate($db, $spec, $blob, $updatedBlob);
            return [
                'replaced' => true,
                'container_type' => $spec['type'],
                'slot' => $slot,
                'item' => $decodedItem,
            ];
        });
    }

    /**
     * Atomically remove an item from a storage container slot.
     *
     * @param string $account Owning account ID
     * @param array<string, mixed> $sourceSpec
     * @param int $sourceSlot
     * @param string|null $expectedSerial Optional serial assertion before removal
     * @return array<string, mixed>
     */
    public function removeItem(
        string $account,
        array $sourceSpec,
        int $sourceSlot,
        ?string $expectedSerial = null
    ): array {
        return $this->mutations->storageTransaction($account, function(\dB $db) use ($account, $sourceSpec, $sourceSlot, $expectedSerial): array {
            return $this->removeWithinTransaction($db, $account, $sourceSpec, $sourceSlot, $expectedSerial);
        });
    }

    private function removeWithinTransaction(\dB $db, string $account, array $sourceSpec, int $sourceSlot, ?string $expectedSerial): array
    {
        $sourceSpec['account'] = $account;
        $spec = $this->resolveContainerSpec($sourceSpec);
        $this->assertContainerWritable($account, $spec);

        $loaded = $this->loadRawContainer($spec, $db);
        if ($loaded === null) {
            throw new \DomainException('Source storage container record does not exist.');
        }
        if ($loaded['locked']) {
            throw new \DomainException('Source warehouse is locked by a password.');
        }

        $blob = $loaded['binary'];
        $byteWidth = $spec['geometry']['item_bytes'];
        $totalSlots = intdiv(strlen($blob), $byteWidth);
        if ($sourceSlot < 0 || $sourceSlot >= $totalSlots) {
            throw new \OutOfBoundsException(sprintf('Source slot %d is out of range.', $sourceSlot));
        }

        $slotBytes = substr($blob, $sourceSlot * $byteWidth, $byteWidth);
        $decoded = $this->codecs->decodeItem($slotBytes, $spec['codec'], $spec['layout_id']);
        if ($decoded === null) {
            throw new \DomainException(sprintf('Source slot %d is already empty.', $sourceSlot));
        }

        $reEncoded = $this->codecs->encodeItem($decoded, $spec['codec'], $spec['layout_id']);
        if ($reEncoded !== $slotBytes) {
            throw new \DomainException('Source item failed lossless round-trip verification; removal blocked.');
        }

        if ($expectedSerial !== null && (string)($decoded['serial'] ?? '') !== $expectedSerial) {
            throw new \DomainException('Source item serial mismatch (concurrent modification detected).');
        }

        $emptySlot = str_repeat("\xFF", $byteWidth);
        $updatedBlob = substr_replace($blob, $emptySlot, $sourceSlot * $byteWidth, $byteWidth);

        $this->executeCasUpdate($db, $spec, $blob, $updatedBlob);

        $decoded['slot'] = $sourceSlot;
        return [
            'removed' => true,
            'container_type' => $spec['type'],
            'slot' => $sourceSlot,
            'item' => $decoded,
            'raw_binary' => $slotBytes,
        ];
    }

    /**
     * Atomically move an item within the same storage container or between two containers
     * (e.g. Warehouse <-> Character Inventory, Inventory <-> Equipment, Warehouse <-> Extended Warehouse).
     *
     * @param string $account Owning account ID
     * @param array<string, mixed> $sourceSpec
     * @param int $sourceSlot
     * @param array<string, mixed> $targetSpec
     * @param int|null $targetSlot Explicit target slot or null for automatic 2D placement
     * @param array{w?: int, h?: int} $dimensions
     * @param callable|null $dimensionResolver
     * @return array<string, mixed>
     */
    public function moveItem(
        string $account,
        array $sourceSpec,
        int $sourceSlot,
        array $targetSpec,
        ?int $targetSlot = null,
        array $dimensions = ['w' => 1, 'h' => 1],
        ?callable $dimensionResolver = null
    ): array {
        return $this->mutations->storageTransaction($account, function(\dB $db) use ($account, $sourceSpec, $sourceSlot, $targetSpec, $targetSlot, $dimensions, $dimensionResolver): array {
            return $this->moveWithinTransaction($db, $account, $sourceSpec, $sourceSlot, $targetSpec, $targetSlot, $dimensions, $dimensionResolver);
        });
    }

    private function moveWithinTransaction(\dB $db, string $account, array $sourceSpec, int $sourceSlot, array $targetSpec, ?int $targetSlot, array $dimensions, ?callable $dimensionResolver): array
    {
        $sourceSpec['account'] = $account;
        $targetSpec['account'] = $account;

        $src = $this->resolveContainerSpec($sourceSpec);
        $dst = $this->resolveContainerSpec($targetSpec);

        $this->assertContainerWritable($account, $src);
        $this->assertContainerWritable($account, $dst);

        if ($src['codec'] !== $dst['codec']) {
            throw new \DomainException(sprintf('Cannot move items across incompatible binary codecs (%s vs %s).', $src['codec'], $dst['codec']));
        }

        $byteWidth = $src['geometry']['item_bytes'];
        $srcLoaded = $this->loadRawContainer($src, $db);
        if ($srcLoaded === null) {
            throw new \DomainException('Source storage container record does not exist.');
        }
        if ($srcLoaded['locked']) {
            throw new \DomainException('Source warehouse is locked by a password.');
        }

        $srcBlob = $srcLoaded['binary'];
        $srcSlots = intdiv(strlen($srcBlob), $byteWidth);
        if ($sourceSlot < 0 || $sourceSlot >= $srcSlots) {
            throw new \OutOfBoundsException(sprintf('Source slot %d is out of range.', $sourceSlot));
        }

        $itemBytes = substr($srcBlob, $sourceSlot * $byteWidth, $byteWidth);
        $decoded = $this->codecs->decodeItem($itemBytes, $src['codec'], $src['layout_id']);
        if ($decoded === null) {
            throw new \DomainException(sprintf('Source slot %d is empty.', $sourceSlot));
        }
        if ($this->codecs->encodeItem($decoded, $src['codec'], $src['layout_id']) !== $itemBytes) {
            throw new \DomainException('Source item failed lossless round-trip verification; move blocked.');
        }

        $samePhysicalRow = ($this->storageTable($src) === $this->storageTable($dst))
            && ($src['identifier_column'] === $dst['identifier_column'])
            && ($src['identifier_value'] === $dst['identifier_value'])
            && ($src['binary_column'] === $dst['binary_column'])
            && ($src['vault_column'] === $dst['vault_column'])
            && (($src['vault_id'] ?? 0) === ($dst['vault_id'] ?? 0));

        $emptyBytes = str_repeat("\xFF", $byteWidth);

        if ($samePhysicalRow) {
            // Vacate source slot first so intra-container moves can overlap previous footprint
            $intermediateBlob = substr_replace($srcBlob, $emptyBytes, $sourceSlot * $byteWidth, $byteWidth);
            $resolvedTargetSlot = $this->resolveAndValidateTargetSlot($intermediateBlob, $dst, $targetSlot, $dimensions, $dimensionResolver);
            $finalBlob = substr_replace($intermediateBlob, $itemBytes, $resolvedTargetSlot * $byteWidth, $byteWidth);

            $this->executeCasUpdate($db, $src, $srcBlob, $finalBlob);
        } else {
            $dstLoaded = $this->loadRawContainer($dst, $db);
            if ($dstLoaded === null) {
                throw new \DomainException('Target storage container record does not exist.');
            }
            if ($dstLoaded['locked']) {
                throw new \DomainException('Target warehouse is locked by a password.');
            }

            $dstBlob = $dstLoaded['binary'];
            $dstRoundTrip = $this->codecs->verifyRoundTrip($dst['codec'], $dst['layout_id'], $dstBlob);
            if (!$dstRoundTrip['write_ready']) {
                throw new \DomainException('Target storage container is read-only: ' . $dstRoundTrip['reason']);
            }

            $resolvedTargetSlot = $this->resolveAndValidateTargetSlot($dstBlob, $dst, $targetSlot, $dimensions, $dimensionResolver);
            $updatedSrcBlob = substr_replace($srcBlob, $emptyBytes, $sourceSlot * $byteWidth, $byteWidth);
            $updatedDstBlob = substr_replace($dstBlob, $itemBytes, $resolvedTargetSlot * $byteWidth, $byteWidth);

            $this->executeCasUpdate($db, $src, $srcBlob, $updatedSrcBlob);
            $this->executeCasUpdate($db, $dst, $dstBlob, $updatedDstBlob);
        }

        return [
            'moved' => true,
            'source_type' => $src['type'],
            'source_slot' => $sourceSlot,
            'target_type' => $dst['type'],
            'target_slot' => $resolvedTargetSlot,
            'item' => $decoded,
        ];
    }

    /**
     * The published mapping of the container a reviewed draft owns.
     *
     * An activated draft is the compatibility authority, so the identifiers a
     * storage operation uses are the reviewed ones. A draft that maps a
     * container incompletely does not own it: the discovery keeps answering
     * that container exactly as it did before, and two vocabularies are never
     * mixed inside one container.
     *
     * @return array<string,mixed>|null The reviewed table, columns and connection.
     */
    private function publishedContainer(string $domain): ?array
    {
        $view = ReviewedMapping::view($domain);
        if ($view === null) {
            // The shared vocabulary cannot name this container, because the
            // container has no runtime constant. The draft names it
            // explicitly instead, and the declaration was validated with the
            // draft, so a published container is complete.
            $declared = PublishedAuthority::storageContainer($domain);
            if ($declared === null) return null;
            return ['table'=>$declared['table'], 'columns'=>$declared['columns'],
                'connection'=>$declared['connection']];
        }
        $columns = [];
        foreach (self::DRAFT_OWNED_ROLES[$domain] ?? [] as $role) {
            $column = $view['columns'][$role] ?? null;
            if ($column === null) return null;
            $columns[$role] = $column;
        }
        return [
            'table' => $view['table'],
            'columns' => $columns,
            'connection' => $view['connection'],
        ];
    }

    /**
     * The discovery measurement of a reviewed column.
     *
     * The discovery measures the database; it no longer decides which column
     * the reviewed mapping names. The evidence is therefore looked up by the
     * column name inside the measured table, because a reviewed column that
     * the inference did not match has no role entry at all, and a measurement
     * of another table says nothing about this one.
     *
     * @param array<string,mixed> $domain
     * @return array<string,mixed>|null
     */
    private function measuredColumn(array $domain, string $table, string $column): ?array
    {
        $measuredTable = $domain['table'] ?? null;
        if (!is_string($measuredTable) || strcasecmp($measuredTable, $table) !== 0) return null;
        foreach (($domain['columns'] ?? []) as $entry) {
            if (!is_array($entry)) continue;
            if (isset($entry['status']) && $entry['status'] !== 'matched') continue;
            $measured = $entry['column'] ?? null;
            if (is_string($measured) && $measured !== '' && strcasecmp($measured, $column) === 0) return $entry;
        }
        return null;
    }

    /**
     * Resolve container metadata and geometry from a container specification array.
     *
     * @param array<string, mixed> $containerSpec
     * @return array<string, mixed>
     */
    private function resolveContainerSpec(array $containerSpec): array
    {
        $type = strtolower((string)($containerSpec['type'] ?? 'warehouse'));
        if (!in_array($type, ['inventory', 'equipment', 'character', 'warehouse', 'ext_warehouse'], true)) {
            throw new \InvalidArgumentException('Unknown storage container type.');
        }
        $mapping = $this->dataAccess->mapping();
        $capabilities = $this->dataAccess->capabilities();
        $itemFormat = $capabilities->itemFormat();
        $itemBytes = (int)($itemFormat['item_bytes'] ?? 16);
        $codec = ItemCodecFramework::normalizeCodecId((string)($itemFormat['codec_family'] ?? 'muemu-16'));
        $layoutId = isset($itemFormat['layout_id']) ? (string)$itemFormat['layout_id'] : null;
        $adapterFamily = (string)($mapping['adapter_family'] ?? 'xteam');

        if (in_array($type, ['inventory', 'equipment', 'character'], true)) {
            $character = trim((string)($containerSpec['character'] ?? ''));
            if ($character === '') {
                throw new \InvalidArgumentException('Character name is required for inventory/equipment operations.');
            }
            $chrDomain = $mapping['domains']['character'] ?? [];
            $published = $this->publishedContainer('character');
            if ($published !== null) {
                // The reviewed draft owns the container, so its identifiers are
                // the ones a write and a read address. The discovery keeps
                // measuring the database and no longer decides the names.
                $conn = (string)($published['connection'] ?? ($chrDomain['connection'] ?? 'MuOnline'));
                $table = $published['table'];
                $nameCol = $published['columns']['name'];
                $accCol = $published['columns']['account_id'];
                $invCol = $published['columns']['inventory'];
                $zenCol = $published['columns']['zen'];
                // The column width is a measurement of the reviewed column, so
                // it is evidence only when the discovery measured that column
                // in that table. Without it the geometry stays unverified and
                // the write path stays closed.
                $evidence = $this->measuredColumn($chrDomain, $table, $invCol);
                $colBytes = $evidence !== null && isset($evidence['max_length'])
                    ? (int)$evidence['max_length']
                    : null;
            } else {
                $conn = (string)($chrDomain['connection'] ?? 'MuOnline');
                $table = (string)($chrDomain['table'] ?? (defined('_TBL_CHR_') ? constant('_TBL_CHR_') : 'Character'));
                $nameCol = (string)($chrDomain['columns']['name']['column'] ?? (defined('_CLMN_CHR_NAME_') ? constant('_CLMN_CHR_NAME_') : 'Name'));
                $accCol = (string)($chrDomain['columns']['account_id']['column'] ?? (defined('_CLMN_CHR_ACCID_') ? constant('_CLMN_CHR_ACCID_') : 'AccountID'));
                $invCol = (string)($chrDomain['columns']['inventory']['column'] ?? (defined('_CLMN_CHR_INV_') ? constant('_CLMN_CHR_INV_') : 'Inventory'));
                $zenCol = (string)($chrDomain['columns']['zen']['column'] ?? (defined('_CLMN_CHR_ZEN_') ? constant('_CLMN_CHR_ZEN_') : 'Money'));
                $colBytes = isset($chrDomain['columns']['inventory']['max_length'])
                    ? (int)$chrDomain['columns']['inventory']['max_length']
                    : (int)($itemFormat['inventory_bytes'] ?? ($itemBytes * 108));
            }

            $geometry = $this->codecs->resolveStorageGeometry($type, $colBytes, $itemBytes, $adapterFamily);
            return [
                'type' => $type,
                'available' => true,
                'authority' => $published !== null ? 'draft' : 'discovery',
                'connection' => $conn,
                'table' => $table,
                'identifier_column' => $nameCol,
                'identifier_value' => $character,
                'account_column' => $accCol,
                'account' => isset($containerSpec['account']) ? (string)$containerSpec['account'] : null,
                'character' => $character,
                'binary_column' => $invCol,
                'money_column' => $zenCol,
                'lock_column' => null,
                'vault_column' => null,
                'vault_id' => 0,
                'codec' => $codec,
                'layout_id' => $layoutId,
                'item_format' => $itemFormat,
                'geometry' => $geometry,
            ];
        }

        if ($type === 'ext_warehouse') {
            if (isset($containerSpec['vault_id']) && (!is_int($containerSpec['vault_id']) || $containerSpec['vault_id'] < 1)) {
                throw new \InvalidArgumentException('Extended warehouse number must be a positive integer.');
            }
            $account = trim((string)($containerSpec['account'] ?? ''));
            if ($account === '') {
                throw new \InvalidArgumentException('Account ID is required for extended warehouse operations.');
            }
            $extDomain = $mapping['domains']['ext_warehouse'] ?? [];
            $published = $this->publishedContainer('ext_warehouse');
            if ($published !== null) {
                // The reviewed draft owns the container, so its table, its
                // columns and its connection are the ones a read and a write
                // address. The discovery keeps measuring the database and no
                // longer decides the names.
                $available = true;
                $conn = (string)($published['connection'] ?? ($extDomain['connection'] ?? 'MuOnline'));
                $table = $published['table'];
                $accCol = (string)$published['columns']['account_id'];
                $itemsCol = (string)$published['columns']['items'];
                $vaultCol = (string)$published['columns']['vault_number'];
                $moneyCol = $published['columns']['money'] ?? null;
                // The column width is a measurement of the reviewed column, so
                // it is evidence only when the discovery measured that column
                // in that table. Without it the geometry stays unverified and
                // the write path stays closed.
                $evidence = $this->measuredColumn($extDomain, $table, $itemsCol);
                $colBytes = $evidence !== null && isset($evidence['max_length'])
                    ? (int)$evidence['max_length']
                    : null;
            } else {
                $available = (($extDomain['status'] ?? '') === 'matched') && !empty($extDomain['table']);
                $conn = (string)($extDomain['connection'] ?? 'MuOnline');
                $table = (string)($extDomain['table'] ?? 'ExtWarehouse');
                $accCol = (string)($extDomain['columns']['account_id']['column'] ?? 'AccountID');
                $itemsCol = (string)($extDomain['columns']['items']['column'] ?? 'Items');
                $vaultCol = (string)($extDomain['columns']['vault_number']['column'] ?? 'Number');
                $moneyCol = $extDomain['columns']['money']['column'] ?? null;
                $colBytes = isset($extDomain['columns']['items']['max_length'])
                    ? (int)$extDomain['columns']['items']['max_length']
                    : (int)($itemFormat['warehouse_bytes'] ?? ($itemBytes * 120));
            }

            $geometry = $this->codecs->resolveStorageGeometry('ext_warehouse', $colBytes, $itemBytes, $adapterFamily);
            return [
                'type' => 'ext_warehouse',
                'available' => $available,
                'authority' => $published !== null ? 'draft' : 'discovery',
                'connection' => $conn,
                'table' => $table,
                'identifier_column' => $accCol,
                'identifier_value' => $account,
                'account_column' => $accCol,
                'account' => $account,
                'character' => null,
                'binary_column' => $itemsCol,
                'money_column' => is_string($moneyCol) && $moneyCol !== '' ? $moneyCol : null,
                'lock_column' => $published !== null ? null : ($extDomain['columns']['password']['column'] ?? null),
                'vault_column' => $vaultCol,
                'vault_id' => max(1, (int)($containerSpec['vault_id'] ?? 1)),
                'codec' => $codec,
                'layout_id' => $layoutId,
                'item_format' => $itemFormat,
                'geometry' => $geometry,
            ];
        }

        // Default: primary account warehouse
        $account = trim((string)($containerSpec['account'] ?? ''));
        if ($account === '') {
            throw new \InvalidArgumentException('Account ID is required for warehouse operations.');
        }
        $whDomain = $mapping['domains']['warehouse'] ?? [];
        $published = $this->publishedContainer('warehouse');
        if ($published !== null) {
            // The reviewed draft owns the container, so its table, its columns
            // and its connection are the ones a read and a write address. The
            // discovery keeps measuring the database and no longer decides the
            // names.
            $conn = (string)($published['connection'] ?? ($whDomain['connection'] ?? 'MuOnline'));
            $table = $published['table'];
            $accCol = (string)$published['columns']['account_id'];
            $itemsCol = (string)$published['columns']['items'];
            $moneyCol = $published['columns']['money'] ?? null;
            $lockCol = $published['columns']['password'] ?? null;
            // The column width is a measurement of the reviewed column, so it
            // is evidence only when the discovery measured that column in that
            // table. Without it the geometry stays unverified and the write
            // path stays closed.
            $evidence = $this->measuredColumn($whDomain, $table, $itemsCol);
            $colBytes = $evidence !== null && isset($evidence['max_length'])
                ? (int)$evidence['max_length']
                : null;
        } else {
            $conn = (string)($whDomain['connection'] ?? 'MuOnline');
            $table = (string)($whDomain['table'] ?? 'warehouse');
            $accCol = (string)($whDomain['columns']['account_id']['column'] ?? 'AccountID');
            $itemsCol = (string)($whDomain['columns']['items']['column'] ?? 'Items');
            $moneyCol = $whDomain['columns']['money']['column'] ?? 'Money';
            $lockCol = $whDomain['columns']['password']['column'] ?? null;
            $colBytes = isset($whDomain['columns']['items']['max_length'])
                ? (int)$whDomain['columns']['items']['max_length']
                : (int)($itemFormat['warehouse_bytes'] ?? ($itemBytes * 120));
        }

        $geometry = $this->codecs->resolveStorageGeometry('warehouse', $colBytes, $itemBytes, $adapterFamily);
        return [
            'type' => 'warehouse',
            'available' => true,
            'authority' => $published !== null ? 'draft' : 'discovery',
            'connection' => $conn,
            'table' => $table,
            'identifier_column' => $accCol,
            'identifier_value' => $account,
            'account_column' => $accCol,
            'account' => $account,
            'character' => null,
            'binary_column' => $itemsCol,
            'money_column' => is_string($moneyCol) && $moneyCol !== '' ? $moneyCol : null,
            'lock_column' => is_string($lockCol) && $lockCol !== '' ? $lockCol : null,
            'vault_column' => null,
            'vault_id' => 0,
            'codec' => $codec,
            'layout_id' => $layoutId,
            'item_format' => $itemFormat,
            'geometry' => $geometry,
        ];
    }

    /**
     * Load raw binary payload, money, and lock status for a container spec.
     *
     * @param array<string, mixed> $spec
     * @return array<string, mixed>|null
     */
    private function loadRawContainer(array $spec, ?\dB $writeDb = null): ?array
    {
        if ($writeDb === null) $this->assertReadMapping($spec);
        $table = $writeDb !== null ? $this->storageTable($spec) : $this->quote($spec['table']);
        $idCol = $this->quote($spec['identifier_column']);
        $accCol = $this->quote($spec['account_column']);
        $binCol = $this->quote($spec['binary_column']);

        $select = [
            $idCol . ' AS [id_val]',
            $accCol . ' AS [account_id]',
            'CONVERT(varchar(max), ' . $binCol . ', 2) AS [hex_blob]',
        ];
        if (!empty($spec['money_column'])) {
            $select[] = $this->quote((string)$spec['money_column']) . ' AS [money]';
        } else {
            $select[] = '0 AS [money]';
        }
        if (!empty($spec['lock_column'])) {
            $select[] = $this->quote((string)$spec['lock_column']) . ' AS [vault_pw]';
        } else {
            $select[] = '0 AS [vault_pw]';
        }

        $where = $idCol . ' = ?';
        $params = [$spec['identifier_value']];

        if (!empty($spec['account']) && $spec['identifier_column'] !== $spec['account_column']) {
            $where .= ' AND ' . $accCol . ' = ?';
            $params[] = $spec['account'];
        }
        if (!empty($spec['vault_column'])) {
            $where .= ' AND ' . $this->quote((string)$spec['vault_column']) . ' = ?';
            $params[] = (int)$spec['vault_id'];
        }

        $sql = 'SELECT ' . ($writeDb !== null ? 'TOP 2 ' : '') . implode(', ', $select) . ' FROM ' . $table . ($writeDb !== null ? ' WITH (UPDLOCK,HOLDLOCK,ROWLOCK)' : '') . ' WHERE ' . $where;
        if ($writeDb !== null) {
            $rows = $writeDb->fetchAllOrFail($sql, $params);
            if (count($rows) === 0 && in_array($spec['type'] ?? '', ['warehouse', 'ext_warehouse'], true)) {
                $expectedBytes = (int)$spec['geometry']['column_bytes'];
                $emptyHex = str_repeat('FF', $expectedBytes);
                $isOdbc = ($writeDb instanceof \dB && $writeDb->db instanceof \PDO && $writeDb->db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'odbc');
                if (($spec['type'] ?? '') === 'ext_warehouse' && !empty($spec['vault_column'])) {
                    $insertCols = [$accCol, $binCol, $this->quote((string)$spec['vault_column'])];
                    $insertVals = ['?', $isOdbc ? ('0x' . $emptyHex) : 'CONVERT(varbinary(max), ?, 2)', '?'];
                    $insertParams = $isOdbc ? [$spec['account'], (int)$spec['vault_id']] : [$spec['account'], $emptyHex, (int)$spec['vault_id']];
                    if (!empty($spec['money_column'])) {
                        $insertCols[] = $this->quote((string)$spec['money_column']);
                        $insertVals[] = '0';
                    }
                } else {
                    $insertCols = [$accCol, $binCol];
                    $insertVals = ['?', $isOdbc ? ('0x' . $emptyHex) : 'CONVERT(varbinary(max), ?, 2)'];
                    $insertParams = $isOdbc ? [$spec['account']] : [$spec['account'], $emptyHex];
                    if (!empty($spec['money_column'])) {
                        $insertCols[] = $this->quote((string)$spec['money_column']);
                        $insertVals[] = '0';
                    }
                }
                $insertSql = 'INSERT INTO ' . $table . ' (' . implode(', ', $insertCols) . ') VALUES (' . implode(', ', $insertVals) . ')';
                $writeDb->executeOrFail($insertSql, $insertParams);
                $rows = $writeDb->fetchAllOrFail($sql, $params);
            }
            if (count($rows) !== 1) throw new \DomainException('Storage ownership is missing or ambiguous.');
            $row = $rows[0];
        } else {
            $row = $this->connections->get($spec['connection'])->fetchOneOrFail($sql, $params);
        }
        if (!is_array($row)) {
            if ($writeDb === null && in_array($spec['type'] ?? '', ['warehouse', 'ext_warehouse'], true)) {
                $expectedBytes = (int)$spec['geometry']['column_bytes'];
                return [
                    'character' => $spec['character'] ?? '',
                    'account_id' => trim((string)($spec['account'] ?? '')),
                    'binary' => str_repeat("\xFF", $expectedBytes),
                    'money' => 0,
                    'locked' => false,
                ];
            }
            return null;
        }

        $hex = trim((string)($row['hex_blob'] ?? $row['HEX_BLOB'] ?? ''));
        if (stripos($hex, '0x') === 0) {
            $hex = substr($hex, 2);
        }
        $expectedBytes = (int)$spec['geometry']['column_bytes'];
        if ($writeDb !== null && (strlen($hex) !== $expectedBytes * 2 || !ctype_xdigit($hex))) {
            throw new \DomainException('Storage payload length or hexadecimal encoding is not verified for writes.');
        }
        if ($hex === '') {
            $binary = str_repeat("\xFF", $expectedBytes);
        } else {
            $decodedBin = hex2bin($hex);
            if ($decodedBin === false) {
                throw new \RuntimeException('Database returned corrupted non-hexadecimal storage payload.');
            }
            $binary = $decodedBin;
        }

        return [
            'character' => $spec['character'] ?? (string)($row['id_val'] ?? $row['ID_VAL'] ?? ''),
            'account_id' => trim((string)($row['account_id'] ?? $row['ACCOUNT_ID'] ?? $spec['account'] ?? '')),
            'binary' => $binary,
            'money' => (int)($row['money'] ?? $row['MONEY'] ?? 0),
            'locked' => $writeDb !== null ? !in_array($row['vault_pw'] ?? $row['VAULT_PW'] ?? null, [0, '0'], true) : ((int)($row['vault_pw'] ?? $row['VAULT_PW'] ?? 0)) !== 0,
        ];
    }

    /**
     * Parse a raw container binary blob into equipment slots and 2D bag items.
     *
     * @param array<string, mixed> $spec
     * @return array<string, mixed>
     */
    private function parseContainerBlob(string $binary, array $spec): array
    {
        $byteWidth = (int)$spec['geometry']['item_bytes'];
        $offset = (int)$spec['geometry']['offset'];
        $gridW = (int)$spec['geometry']['width'];
        $codec = (string)$spec['codec'];
        $layoutId = $spec['layout_id'];

        $roundTrip = $this->codecs->verifyRoundTrip($codec, $layoutId, $binary);
        // Writing needs a column that is a whole number of cells; a padded vendor
        // column is read-only because its active area is confirmed per row.
        $writeReady = $roundTrip['write_ready'] && ($spec['geometry']['status'] === 'verified');
        $writeBlockReason = !$roundTrip['write_ready']
            ? $roundTrip['reason']
            : ($spec['geometry']['status'] === 'unsupported' ? $spec['geometry']['reason'] : null);

        if (strlen($binary) % $byteWidth !== 0) {
            return [
                'write_ready' => false,
                'write_block_reason' => sprintf('Storage binary length (%d bytes) is not divisible by %d-byte slot size.', strlen($binary), $byteWidth),
                'equipment_slots' => [],
                'bag_items' => [],
                'all_items' => [],
            ];
        }

        $totalSlots = intdiv(strlen($binary), $byteWidth);
        $slotNames = $offset > 0 ? $this->codecs->describeEquipmentSlots($offset) : [];
        $equipmentSlots = [];
        $bagItems = [];
        $allItems = [];

        for ($slot = 0; $slot < $totalSlots; $slot++) {
            $slotBytes = substr($binary, $slot * $byteWidth, $byteWidth);
            $decoded = $this->codecs->decodeItem($slotBytes, $codec, $layoutId);

            if ($slot < $offset) {
                $equipmentSlots[$slot] = [
                    'slot' => $slot,
                    'label' => $slotNames[$slot] ?? ('Equipment Slot ' . $slot),
                    'occupied' => $decoded !== null,
                    'item' => $decoded,
                ];
                if ($decoded !== null) {
                    $decoded['slot'] = $slot;
                    $decoded['zone'] = 'equipment';
                    $decoded['slot_label'] = $slotNames[$slot] ?? ('Equipment Slot ' . $slot);
                    $allItems[$slot] = $decoded;
                }
            } else {
                if ($decoded !== null) {
                    $relSlot = $slot - $offset;
                    $decoded['slot'] = $slot;
                    $decoded['zone'] = 'grid';
                    $decoded['x'] = $gridW > 0 ? ($relSlot % $gridW) : 0;
                    $decoded['y'] = $gridW > 0 ? intdiv($relSlot, $gridW) : 0;
                    $bagItems[$slot] = $decoded;
                    $allItems[$slot] = $decoded;
                }
            }
        }

        return [
            'write_ready' => $writeReady,
            'write_block_reason' => $writeBlockReason,
            'equipment_slots' => $equipmentSlots,
            'bag_items' => $bagItems,
            'all_items' => $allItems,
        ];
    }

    /**
     * Resolve and validate a target slot in a container blob (supporting both equipment slots and 2D grid slots).
     *
     * @param array<string, mixed> $spec
     * @param array{w?: int, h?: int} $dimensions
     */
    private function resolveAndValidateTargetSlot(
        string $blob,
        array $spec,
        ?int $targetSlot,
        array $dimensions,
        ?callable $dimensionResolver
    ): int {
        $byteWidth = (int)$spec['geometry']['item_bytes'];
        $offset = (int)$spec['geometry']['offset'];
        $gridW = (int)$spec['geometry']['width'];
        $gridH = (int)$spec['geometry']['height'];
        $totalSlots = intdiv(strlen($blob), $byteWidth);

        $itemW = max(1, (int)($dimensions['w'] ?? $dimensions['width'] ?? 1));
        $itemH = max(1, (int)($dimensions['h'] ?? $dimensions['height'] ?? 1));

        if ($targetSlot !== null && $targetSlot < $offset) {
            if ($targetSlot < 0) {
                throw new \OutOfBoundsException('Invalid negative equipment slot.');
            }
            $slotBytes = substr($blob, $targetSlot * $byteWidth, $byteWidth);
            if ($this->codecs->decodeItem($slotBytes, $spec['codec'], $spec['layout_id']) !== null) {
                throw new \DomainException(sprintf('Equipment slot %d is already occupied.', $targetSlot));
            }
            return $targetSlot;
        }

        $codecObj = $this->codecs->resolveCodec($spec['codec'], $spec['layout_id']);
        $resolver = $dimensionResolver ?? static function (array $decoded): array {
            return [
                'w' => max(1, (int)($decoded['width'] ?? $decoded['w'] ?? 1)),
                'h' => max(1, (int)($decoded['height'] ?? $decoded['h'] ?? 1)),
            ];
        };

        $matrix = $this->buildOccupancyMatrix($blob, $gridW, $gridH, $offset, $byteWidth, $codecObj, $resolver);

        if ($targetSlot === null) {
            for ($y = 0; $y <= $gridH - $itemH; $y++) {
                for ($x = 0; $x <= $gridW - $itemW; $x++) {
                    $fits = true;
                    for ($dy = 0; $dy < $itemH; $dy++) {
                        for ($dx = 0; $dx < $itemW; $dx++) {
                            if ($matrix[$y + $dy][$x + $dx] !== null) {
                                $fits = false;
                                break 2;
                            }
                        }
                    }
                    if ($fits) {
                        return $offset + ($y * $gridW) + $x;
                    }
                }
            }
            throw new \DomainException('No available space in target storage container for item dimensions ' . $itemW . 'x' . $itemH . '.');
        }

        if ($targetSlot < $offset || $targetSlot >= $totalSlots) {
            throw new \OutOfBoundsException(sprintf('Target slot %d is outside the storage grid range (%d..%d).', $targetSlot, $offset, $totalSlots - 1));
        }

        $relSlot = $targetSlot - $offset;
        $targetX = $relSlot % $gridW;
        $targetY = intdiv($relSlot, $gridW);

        if ($targetX + $itemW > $gridW || $targetY + $itemH > $gridH) {
            throw new \DomainException(sprintf('Item (%dx%d) overflows container grid boundaries at slot %d.', $itemW, $itemH, $targetSlot));
        }

        for ($dy = 0; $dy < $itemH; $dy++) {
            for ($dx = 0; $dx < $itemW; $dx++) {
                if ($matrix[$targetY + $dy][$targetX + $dx] !== null) {
                    throw new \DomainException(sprintf('Target storage region at slot %d (%d,%d) collides with an existing item.', $targetSlot, $targetX + $dx, $targetY + $dy));
                }
            }
        }

        return $targetSlot;
    }

    /**
     * Build a 2D occupancy matrix [y][x] => ?int (slot index) using GridMapService or direct slot scanning.
     *
     * @param \WebEngine\Backend\Omniversal\Items\ItemCodecInterface $codecObj
     * @return array<int, array<int, ?int>>
     */
    private function buildOccupancyMatrix(
        string $binary,
        int $gridW,
        int $gridH,
        int $offset,
        int $byteWidth,
        $codecObj,
        callable $resolver
    ): array {
        $gridW = max(1, $gridW);
        $gridH = max(1, $gridH);
        $expectedLen = ($offset + ($gridW * $gridH)) * $byteWidth;

        if (strlen($binary) === $expectedLen) {
            try {
                $grid = new GridMapService(
                    $gridW,
                    $gridH,
                    $offset,
                    $byteWidth,
                    $codecObj,
                    static function (int $group, int $index) use ($resolver): array {
                        $dims = $resolver(['group' => $group, 'index' => $index]);
                        return [
                            'width' => max(1, (int)($dims['w'] ?? $dims['width'] ?? 1)),
                            'height' => max(1, (int)($dims['h'] ?? $dims['height'] ?? 1)),
                        ];
                    }
                );
                $inspected = $grid->inspect($binary);
                if (isset($inspected['occupancy']) && is_array($inspected['occupancy'])) {
                    return $inspected['occupancy'];
                }
            } catch (\Throwable $e) {
                throw new \DomainException('Storage occupancy or item dimensions could not be verified.',0,$e);
            }
        }

        $matrix = array_fill(0, $gridH, array_fill(0, $gridW, null));
        if ($byteWidth <= 0 || $binary === '') {
            return $matrix;
        }

        $totalSlots = intdiv(strlen($binary), $byteWidth);
        $maxGridSlot = min($totalSlots, $offset + ($gridW * $gridH));

        for ($slot = $offset; $slot < $maxGridSlot; $slot++) {
            $slotBytes = substr($binary, $slot * $byteWidth, $byteWidth);
            $decoded = $codecObj->decode($slotBytes);
            if ($decoded === null) {
                continue;
            }
            $dims = $resolver($decoded);
            $w = max(1, (int)($dims['w'] ?? $dims['width'] ?? 1));
            $h = max(1, (int)($dims['h'] ?? $dims['height'] ?? 1));
            $rel = $slot - $offset;
            $x0 = $rel % $gridW;
            $y0 = intdiv($rel, $gridW);

            for ($dy = 0; $dy < $h; $dy++) {
                for ($dx = 0; $dx < $w; $dx++) {
                    if ($y0 + $dy < $gridH && $x0 + $dx < $gridW) {
                        $matrix[$y0 + $dy][$x0 + $dx] = $slot;
                    }
                }
            }
        }

        return $matrix;
    }

    /**
     * Verify container write-readiness, ownership, and offline state before performing any mutation.
     *
     * @param array<string, mixed> $spec
     */
    private function assertContainerWritable(string $account, array $spec): void
    {
        if (!$spec['available']) {
            throw new \DomainException(sprintf('Storage container "%s" is not available in the active database schema.', $spec['type']));
        }
        if (($spec['geometry']['status'] ?? '') !== 'verified') {
            throw new \DomainException('Storage container geometry is unsupported for writes: ' . ($spec['geometry']['reason'] ?? ''));
        }

        $opName = $this->writeOperationKeyForType((string)$spec['type']);
        $capabilities = $this->dataAccess->capabilities();
        if ($capabilities->hasOperation($opName) && !$capabilities->supportsOperation($opName)) {
            $opInfo = $capabilities->operationStatus($opName);
            throw new \DomainException('Operation "' . $opName . '" is disabled: ' . ($opInfo['reason'] ?? 'not verified'));
        }

        $domainName = !empty($spec['character']) ? 'character' : ($spec['type'] === 'ext_warehouse' ? 'ext_warehouse' : 'warehouse');
        $domain = $this->dataAccess->mapping()['domains'][$domainName] ?? [];
        $published = ($spec['authority'] ?? '') === 'draft' ? $this->publishedContainer($domainName) : null;
        // A reviewed draft owns the container it maps, so the discovery
        // verdict for that domain is evidence about another source. A draft
        // that does not own it keeps the discovery verdict.
        if ($published === null && ($domain['status'] ?? '') !== 'matched') throw new \DomainException('Storage domain is not mapped for safe writes.');
        $required = ['account_id' => 'account_column', !empty($spec['character']) ? 'inventory' : 'items' => 'binary_column'];
        if (!empty($spec['character'])) $required['name'] = 'identifier_column';
        if ($domainName === 'ext_warehouse') $required['vault_number'] = 'vault_column';
        if ($published !== null) {
            // The reviewed identifiers are the owner; the discovery only
            // measures them. A reviewed column that was never measured has no
            // evidence, and the write path stays closed.
            foreach ($required as $role => $field) {
                if (($published['columns'][$role] ?? null) !== $spec[$field]) throw new \DomainException('Storage ownership or payload mapping is unverified.');
                $evidence = $this->measuredColumn($domain, $published['table'], (string)$spec[$field]);
                if ($evidence === null) throw new \DomainException('Storage ownership or payload mapping is unverified.');
                if (in_array($role, ['name', 'account_id'], true) && isset($evidence['data_type']) && !in_array(strtolower((string)$evidence['data_type']), ['char', 'varchar', 'nchar', 'nvarchar'], true)) throw new \DomainException('Numeric storage ownership requires a reviewed identity adapter.');
            }
        } else {
            foreach ($required as $role => $field) {
                $column = $domain['columns'][$role] ?? [];
                if (($column['status'] ?? '') !== 'matched' || ($column['column'] ?? null) !== $spec[$field]) throw new \DomainException('Storage ownership or payload mapping is unverified.');
                if (in_array($role, ['name', 'account_id'], true) && isset($column['data_type']) && !in_array(strtolower((string)$column['data_type']), ['char', 'varchar', 'nchar', 'nvarchar'], true)) throw new \DomainException('Numeric storage ownership requires a reviewed identity adapter.');
            }
            foreach (['password', 'money', 'zen'] as $optional) {
                if (isset($domain['columns'][$optional]) && !in_array($domain['columns'][$optional]['status'] ?? '', ['matched', 'missing'], true)) throw new \DomainException('Optional storage safety mapping is ambiguous.');
            }
        }
        if ($spec['account'] !== $account) throw new \DomainException('Storage owner does not match the requested account.');
        $this->storageTable($spec);
    }

    private function storageTable(array $spec): string
    {
        $name = !empty($spec['character']) ? 'character' : ($spec['type'] === 'ext_warehouse' ? 'ext_warehouse' : 'warehouse');
        $domain = $this->dataAccess->mapping()['domains'][$name] ?? [];
        // A reviewed draft names a table without a schema, so a drafted
        // container is read in the default schema of its connection.
        $schema = ($spec['authority'] ?? '') === 'draft' ? 'dbo' : (string)($domain['schema'] ?? 'dbo');
        return $this->connections->qualifiedTable($spec['connection'], $spec['table'], $schema);
    }

    private function assertReadMapping(array $spec): void
    {
        $mapping=$this->dataAccess->mapping();
        if ($mapping===[]) return; // Explicit legacy path only; no fallback from discovery evidence.
        $name=!empty($spec['character'])?'character':($spec['type']==='ext_warehouse'?'ext_warehouse':'warehouse');
        $domain=$mapping['domains'][$name]??[];
        $required=['account_id'=>'account_column',!empty($spec['character'])?'inventory':'items'=>'binary_column'];
        if (!empty($spec['character'])) $required['name']='identifier_column';
        if ($name==='ext_warehouse') $required['vault_number']='vault_column';
        $published = ($spec['authority'] ?? '') === 'draft' ? $this->publishedContainer($name) : null;
        if ($published !== null) {
            // The reviewed mapping owns the read; the discovery verdict for
            // that domain describes another source.
            $connection = $published['connection'] ?? ($domain['connection'] ?? null);
            if (!in_array($connection,['MuOnline','Me_MuOnline','ZendaWeb','WebEngine'],true)) throw new \DomainException('Storage read connection is not mapped.');
            foreach($required as $role=>$field){
                if (($published['columns'][$role] ?? null) !== $spec[$field]) throw new \DomainException('Storage read ownership or payload mapping is unverified.');
            }
            return;
        }
        if (($domain['status']??'')!=='matched') throw new \DomainException('Storage read domain is not mapped.');
        if (!in_array($domain['connection']??null,['MuOnline','Me_MuOnline','ZendaWeb','WebEngine'],true)) throw new \DomainException('Storage read connection is not mapped.');
        foreach($required as $role=>$field){
            $column=$domain['columns'][$role]??[];
            if (($column['status']??'')!=='matched'||($column['column']??null)!==$spec[$field]) throw new \DomainException('Storage read ownership or payload mapping is unverified.');
        }
    }

    /**
     * Execute Compare-And-Swap binary update using CONVERT(varbinary(max), ?, 2).
     *
     * @param array<string, mixed> $spec
     */
    private function executeCasUpdate(\dB $db, array $spec, string $expectedOldBinary, string $newBinary): void
    {
        $table = $this->storageTable($spec);
        $idCol = $this->quote($spec['identifier_column']);
        $accCol = $this->quote($spec['account_column']);
        $binCol = $this->quote($spec['binary_column']);

        $newHex = strtoupper(bin2hex($newBinary));
        $oldHex = strtoupper(bin2hex($expectedOldBinary));
        $isOdbc = ($db instanceof \dB && $db->db instanceof \PDO && $db->db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'odbc');

        if ($isOdbc) {
            $where = $idCol . ' = ?';
            $params = [$spec['identifier_value']];

            if (!empty($spec['account']) && $spec['identifier_column'] !== $spec['account_column']) {
                $where .= ' AND ' . $accCol . ' = ?';
                $params[] = $spec['account'];
            }
            if (!empty($spec['vault_column'])) {
                $where .= ' AND ' . $this->quote((string)$spec['vault_column']) . ' = ?';
                $params[] = (int)$spec['vault_id'];
            }

            $where .= ' AND ' . $binCol . ' = 0x' . $oldHex;
            if (!empty($spec['lock_column'])) $where .= ' AND ' . $this->quote($spec['lock_column']) . ' = 0';

            $sql = 'UPDATE ' . $table . ' SET ' . $binCol . ' = 0x' . $newHex . ' WHERE ' . $where;
        } else {
            $where = $idCol . ' = ?';
            $params = [$newHex, $spec['identifier_value']];

            if (!empty($spec['account']) && $spec['identifier_column'] !== $spec['account_column']) {
                $where .= ' AND ' . $accCol . ' = ?';
                $params[] = $spec['account'];
            }
            if (!empty($spec['vault_column'])) {
                $where .= ' AND ' . $this->quote((string)$spec['vault_column']) . ' = ?';
                $params[] = (int)$spec['vault_id'];
            }

            $where .= ' AND ' . $binCol . ' = CONVERT(varbinary(max), ?, 2)';
            $params[] = $oldHex;
            if (!empty($spec['lock_column'])) $where .= ' AND ' . $this->quote($spec['lock_column']) . ' = 0';

            $sql = 'UPDATE ' . $table . ' SET ' . $binCol . ' = CONVERT(varbinary(max), ?, 2) WHERE ' . $where;
        }

        $affected = $db->executeOrFail($sql, $params);
        if ($affected !== 1) {
            throw new \RuntimeException('Concurrent storage modification detected (CAS mismatch); transaction rolled back.');
        }
    }

    private function writeOperationKeyForType(string $type): string
    {
        if ($type === 'equipment') {
            return 'equipment.write';
        }
        if ($type === 'inventory' || $type === 'character') {
            return 'inventory.write';
        }
        if ($type === 'ext_warehouse') {
            return 'ext_warehouse.write';
        }
        return 'warehouse.deposit';
    }

    private function defaultCodecId(): string
    {
        $fmt = $this->dataAccess->capabilities()->itemFormat();
        return ItemCodecFramework::normalizeCodecId((string)($fmt['codec_family'] ?? 'muemu-16'));
    }

    private function quote(string $identifier): string
    {
        if (strpos($identifier, '.') !== false) {
            $parts = explode('.', $identifier);
            $quoted = [];
            foreach ($parts as $p) {
                $p = trim($p);
                if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $p)) {
                    throw new \DomainException('Invalid SQL identifier in UniversalStorageEngine: ' . $identifier);
                }
                $quoted[] = '[' . $p . ']';
            }
            return implode('.', $quoted);
        }
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $identifier)) {
            throw new \DomainException('Invalid SQL identifier in UniversalStorageEngine: ' . $identifier);
        }
        return '[' . $identifier . ']';
    }
}
