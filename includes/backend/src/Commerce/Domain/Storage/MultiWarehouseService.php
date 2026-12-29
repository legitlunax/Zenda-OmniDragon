<?php
declare(strict_types=1);

namespace WebEngine\Backend\Commerce\Domain\Storage;

use WebEngine\Backend\Database\Universal\Commerce\SqlIdentifier;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\DatabaseAdapterInterface;
use WebEngine\Backend\Omniversal\Items\ItemCodecInterface;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Commerce\Domain\Items\ItemCatalogService;
use WebEngine\Backend\Commerce\Domain\Market\MarketService;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Sql;

/**
 * Universal Multi-Warehouse Engine (MultiWarehouseService).
 *
 * Dynamically detects and operates across all three MU Online multi-vault storage models:
 *  - MODEL_SINGLE_INDEXED: Single `warehouse` table with an indexed identifier column (`VaultID`, `Number`, `VaultIndex`).
 *  - MODEL_SPLIT_TABLE: Primary vault (0) in `warehouse.Items` and secondary/extended vaults (1..N) in `ExtWarehouse.Items` / `T_ExtWarehouse`.
 *  - MODEL_BLOB_ARRAY: Vault indices stored in chunked arrays within extended user data blobs (`N * 120 * item_bytes`).
 *
 * Provides:
 *  - Active in-game vault state detection & switching (`AccountCharacter` / `MEMB_STAT`).
 *  - Real-time vault listing, grid occupancy, and item decoding (`GET /api/user/warehouses`).
 *  - 2D multi-item bin-packing (`simulateBinPacking`) for packages and single/custom items.
 *  - Auto-resolution of the first unlocked vault with sufficient contiguous 2D slot space.
 *  - Atomic Compare-And-Swap (CAS) binary reading, slot removal, and multi-item injection.
 */
final class MultiWarehouseService
{
    public const MODEL_SPLIT_TABLE = 'split_table';
    public const MODEL_SINGLE_INDEXED = 'single_indexed';
    public const MODEL_BLOB_ARRAY = 'blob_array';

    private SqlConnectionInterface $db;
    private DatabaseAdapterInterface $adapter;
    private ItemCodecInterface $codec;
    private ItemCatalogService $catalog;
    private string $schema;
    private ?WarehouseAccess $access = null;

    public function __construct(
        SqlConnectionInterface $db,
        DatabaseAdapterInterface $adapter,
        ItemCodecInterface $codec,
        ItemCatalogService $catalog,
        string $schema = 'dbo'
    ) {
        Sql::identifier($schema);
        $this->db = $db;
        $this->adapter = $adapter;
        $this->codec = $codec;
        $this->catalog = $catalog;
        $this->schema = $schema;
    }

    /**
     * The one owner of what a vault is and what may be touched in it.
     */
    public function access(): WarehouseAccess
    {
        return $this->access ??= new WarehouseAccess($this->adapter, $this->db);
    }

    /**
     * Dynamically resolves the active multi-warehouse storage model from runtime settings and schema mappings.
     *
     * The blob-array model is only used when the deployment declares a
     * chunking contract. A blob that is merely divisible by 120 is one blob
     * of that length, not two vaults.
     */
    public function detectStorageModel(): string
    {
        return $this->access()->storageModel();
    }

    /**
     * The physical geometry of a vault: the exact length its blob must have.
     *
     * This is a fact about the native column. It is not a statement about
     * how much of the vault a player may use: that is the accessible
     * region, and it is smaller unless the extension is established.
     *
     * @return array{item_bytes:int,slots:int,width:int,height:int,offset:int,vault_bytes:int}
     */
    public function vaultLayout(int $vaultId = 0): array
    {
        return $this->access()->physicalLayout($vaultId);
    }

    /**
     * The slots of a vault that may be read and written right now.
     *
     * @return array<string,mixed>
     */
    public function accessibleRegion(string $account, int $vaultId = 0): array
    {
        return $this->access()->accessibleRegion($account, $vaultId);
    }

    /**
     * Returns a storage GridMapService configured for warehouse layout.
     *
     * With an account, the grid covers the accessible region of that vault
     * and the cells past it are reserved: they keep their bytes and never
     * receive an item. Without one, the grid covers the whole physical
     * container, which is only appropriate for a caller that has already
     * established the region it may touch.
     */
    public function grid(int $vaultId = 0, ?string $account = null): GridMapService
    {
        $resolver = function (int $group, int $index): ?array {
            return $this->catalog->item($group, $index);
        };
        if ($account === null) {
            $layout = $this->vaultLayout($vaultId);
            return new GridMapService(
                $layout['width'],
                $layout['height'],
                $layout['offset'],
                $layout['item_bytes'],
                $this->codec,
                $resolver,
                $layout['slots']
            );
        }
        $region = $this->accessibleRegion($account, $vaultId);
        $boundary = null;
        if ((int)$region['extension_slots'] > 0) {
            $boundary = intdiv((int)$region['normal_slots'], (int)$region['width']);
        }
        return new GridMapService(
            (int)$region['width'],
            (int)$region['height'],
            (int)$region['offset'],
            (int)$region['item_bytes'],
            $this->codec,
            $resolver,
            (int)$region['physical_slots'],
            $boundary
        );
    }

    /**
     * Resolves the player's active vault state and unlocked vault indices.
     *
     * An additional vault needs two independent things: a row of its own for
     * the account, and a declared count that covers it. Either one alone
     * grants nothing. A count is no longer read from a column whose name
     * looked like a count, and a positive integer in an unreviewed field is
     * never an entitlement.
     *
     * @return array{active_vault_id:int,max_unlocked_vaults:int,unlocked_vault_ids:int[],model:string,authorized_reason:string,active_reason:string}
     */
    public function getActiveVaultState(string $account): array
    {
        SqlIdentifier::account($account);
        $access = $this->access();
        $model = $access->storageModel();
        $authorized = $access->authorizedVaults($account);
        $discoveredIds = $authorized['ids'];
        $active = $access->activeVault($account, $discoveredIds);
        $activeVaultId = (int)$active['active_vault'];

        return [
            'active_vault_id' => $activeVaultId,
            'active_vault' => $activeVaultId,
            'max_unlocked_vaults' => count($discoveredIds),
            'unlocked_vault_ids' => $discoveredIds,
            'model' => $model,
            'authorized_reason' => $authorized['reason'],
            'active_reason' => $active['reason'],
        ];
    }

    /**
     * Resolves the integer active vault index for an account.
     */
    public function getActiveVaultIndex(string $account): int
    {
        return (int)($this->getActiveVaultState($account)['active_vault_id'] ?? 0);
    }

    /**
     * Switches the active in-game vault index when supported by the server schema and account is offline.
     */
    public function switchActiveVault(string $account, int $vaultId): array
    {
        SqlIdentifier::account($account);
        if ($vaultId < 0 || $vaultId > 100) {
            throw new \DomainException('Invalid vault index.');
        }
        $state = $this->getActiveVaultState($account);
        if (!in_array($vaultId, $state['unlocked_vault_ids'], true)) {
            throw new \DomainException('The selected vault index is not unlocked for this account.');
        }

        $access = $this->access();
        $mwConfig = $access->multiWarehouse();
        $stateTable = (string)($mwConfig['state_table'] ?? '');
        $activeCol = $access->activeVaultColumn();
        $keyCol = (string)($mwConfig['state_key_column'] ?? '');
        if ($stateTable === '' || $keyCol === '' || $activeCol === null) {
            // The active vault cannot be stored anywhere this deployment has
            // declared. Pretending the switch happened would leave the
            // player looking at a vault the game server never selected.
            throw new \DomainException('This deployment does not declare where the active vault is stored.');
        }
        {
            $this->adapter->online()->assertOffline($account, false);
            $dbName = $this->adapter->mapping()['game_database'] ?? 'MuOnline';
            $schemaName = $mwConfig['state_schema'] ?? 'dbo';
            $qualified = SqlIdentifier::database($dbName) . '.' . SqlIdentifier::quote($schemaName) . '.' . SqlIdentifier::quote($stateTable);
            $this->db->execute(
                'UPDATE ' . $qualified . ' SET ' . SqlIdentifier::quote($activeCol) . ' = :vid WHERE ' . SqlIdentifier::quote($keyCol) . ' = :acc',
                ['vid' => $vaultId, 'acc' => $account]
            );
        }

        $state['active_vault_id'] = $vaultId;
        $state['active_vault'] = $vaultId;
        return $state;
    }

    /**
     * Reads a specific vault (0..N) across Single-Table Indexed, Split-Table, or Binary Blob Array models.
     *
     * The whole physical blob is returned, byte for byte. The region says
 * * which of its cells the player may touch: the part past the region is
 * never decoded, never presented and never written.
     *
     * @param int[]|null $authorizedVaultIds The vault identities already established for the account.
     * @return array{binary:string,account:string,vault_id:int,money:int,locked:bool,kind:string,model:string,full_binary?:string,region:array}
     */
    public function readVault(string $account, int $vaultId = 0, bool $lock = false, ?array $authorizedVaultIds = null): array
    {
        SqlIdentifier::account($account);
        if ($vaultId < 0 || $vaultId > 1000) {
            throw new \DomainException('Invalid warehouse vault index.');
        }

        $access = $this->access();
        // The additional-vault table has its own verified mapping. A
        // deployment whose additional vaults differ in shape from its
        // primary vault is refused rather than read with borrowed geometry.
        $access->assertUniformGeometry($vaultId);
        if ($authorizedVaultIds === null) {
            $authorizedVaultIds = $access->authorizedVaults($account)['ids'];
        }
        if (!in_array($vaultId, $authorizedVaultIds, true)) {
            throw new \DomainException('Vault #' . $vaultId . ' is not authorized for this account.');
        }
        $model = $access->storageModel();
        $layout = $this->vaultLayout($vaultId);
        $vaultBytes = $layout['vault_bytes'];
        $region = $this->accessibleRegion($account, $vaultId);

        if ($model === self::MODEL_SPLIT_TABLE) {
            if ($vaultId === 0) {
                $state = $this->adapter->storage('warehouse')->read($account, null, 0, $lock);
                return [
                    'binary' => $state['binary'],
                    'account' => $account,
                    'vault_id' => 0,
                    'money' => (int)($state['money'] ?? 0),
                    'locked' => !empty($state['locked']),
                    'kind' => 'warehouse',
                    'model' => $model,
                    'region' => $region,
                ];
            }

            $state = $this->adapter->storage('ext_warehouse')->read($account, null, $vaultId, $lock);
            return [
                'binary' => $state['binary'],
                'account' => $account,
                'vault_id' => $vaultId,
                'money' => (int)($state['money'] ?? 0),
                'locked' => !empty($state['locked']),
                'kind' => 'ext_warehouse',
                'model' => $model,
                'region' => $region,
            ];
        }

        if ($model === self::MODEL_SINGLE_INDEXED) {
            $whMap = $this->adapter->mapping()['mappings']['warehouse'] ?? [];
            $numCol = (string)($whMap['number'] ?? 'VaultID');
            $binaryCol = SqlIdentifier::quote((string)$whMap['binary']);
            $moneyCol = SqlIdentifier::quote((string)($whMap['money'] ?? 'Money'));
            $pwCol = !empty($whMap['password']) ? SqlIdentifier::quote((string)$whMap['password']) : '0';
            $keyCol = SqlIdentifier::quote((string)$whMap['key']);
            $table = $this->qualifiedTable($whMap);

            $sql = 'SELECT TOP 2 CONVERT(varchar(max),' . $binaryCol . ',2) AS binary_hex, DATALENGTH(' . $binaryCol . ') AS binary_length, '
                . $moneyCol . ' AS money, ' . $pwCol . ' AS vault_password '
                . 'FROM ' . $table . ($lock ? ' WITH (UPDLOCK,HOLDLOCK,ROWLOCK)' : '')
                . ' WHERE ' . $keyCol . ' = :acc AND ' . SqlIdentifier::quote($numCol) . ' = :vnum';
            $rows = $this->db->fetchAll($sql, ['acc' => $account, 'vnum' => $vaultId]);
            if (count($rows) !== 1) {
                throw new \DomainException('Vault #' . $vaultId . ' does not exist or is ambiguous for this account.');
            }
            $row = $rows[0];
            $hex = $row['binary_hex'] ?? null;
            if (!is_string($hex) || strlen($hex) !== $vaultBytes * 2 || !ctype_xdigit($hex)) {
                throw new \DomainException('The indexed warehouse blob does not match its verified layout.');
            }
            $locked = !in_array($row['vault_password'] ?? null, [null, '', 0, '0', false], true);
            return [
                'binary' => (string)hex2bin($hex),
                'account' => $account,
                'vault_id' => $vaultId,
                'money' => SqlIdentifier::integer($row['money'] ?? 0, 2000000000),
                'locked' => $locked,
                'kind' => $vaultId === 0 ? 'warehouse' : 'ext_warehouse',
                'model' => $model,
                'region' => $region,
            ];
        }

        // MODEL_BLOB_ARRAY: Multiple vaults stored in contiguous chunks inside the primary warehouse blob
        $whMap = $this->adapter->mapping()['mappings']['warehouse'] ?? [];
        $binaryCol = SqlIdentifier::quote((string)$whMap['binary']);
        $moneyCol = SqlIdentifier::quote((string)($whMap['money'] ?? 'Money'));
        $pwCol = !empty($whMap['password']) ? SqlIdentifier::quote((string)$whMap['password']) : '0';
        $keyCol = SqlIdentifier::quote((string)$whMap['key']);
        $table = $this->qualifiedTable($whMap);

        $sql = 'SELECT TOP 2 CONVERT(varchar(max),' . $binaryCol . ',2) AS binary_hex, DATALENGTH(' . $binaryCol . ') AS binary_length, '
            . $moneyCol . ' AS money, ' . $pwCol . ' AS vault_password '
            . 'FROM ' . $table . ($lock ? ' WITH (UPDLOCK,HOLDLOCK,ROWLOCK)' : '')
            . ' WHERE ' . $keyCol . ' = :acc';
        $rows = $this->db->fetchAll($sql, ['acc' => $account]);
        if (count($rows) !== 1) {
            throw new \DomainException('The warehouse blob array owner is missing or ambiguous.');
        }
        $row = $rows[0];
        $hex = (string)($row['binary_hex'] ?? '');
        $fullBin = ctype_xdigit($hex) && (strlen($hex) % 2 === 0) ? (string)hex2bin($hex) : '';
        $offset = $vaultId * $vaultBytes;
        if (strlen($fullBin) < $offset + $vaultBytes) {
            throw new \DomainException('Vault #' . $vaultId . ' exceeds the binary blob array capacity.');
        }
        $chunk = substr($fullBin, $offset, $vaultBytes);
        $locked = !in_array($row['vault_password'] ?? null, [null, '', 0, '0', false], true);
        return [
            'binary' => $chunk,
            'full_binary' => $fullBin,
            'account' => $account,
            'vault_id' => $vaultId,
            'money' => SqlIdentifier::integer($row['money'] ?? 0, 2000000000),
            'locked' => $locked,
            'kind' => $vaultId === 0 ? 'warehouse' : 'ext_warehouse',
            'model' => $model,
            'region' => $region,
        ];
    }

    /**
     * Atomically updates a vault's binary blob using Compare-And-Swap (CAS) semantics.
     */
    public function compareAndSwapVault(string $account, int $vaultId, string $expectedVaultBlob, string $replacementVaultBlob): void
    {
        SqlIdentifier::account($account);
        $layout = $this->vaultLayout($vaultId);
        $vaultBytes = $layout['vault_bytes'];
        if (strlen($expectedVaultBlob) !== $vaultBytes || strlen($replacementVaultBlob) !== $vaultBytes) {
            throw new \DomainException('Vault binary blob length does not match layout (' . $vaultBytes . ' bytes expected).');
        }
        // The cells past the accessible region keep their bytes. A change
        // that rewrites them is refused: the platform does not touch what
        // the account cannot reach, and it does not move it either.
        $region = $this->accessibleRegion($account, $vaultId);
        $inaccessibleFrom = ((int)$region['offset'] + (int)$region['normal_slots']) * (int)$region['item_bytes'];
        if ($inaccessibleFrom > 0 && $inaccessibleFrom < $vaultBytes
            && !hash_equals(substr($expectedVaultBlob, $inaccessibleFrom), substr($replacementVaultBlob, $inaccessibleFrom))) {
            throw new \DomainException('The change would rewrite storage the account cannot reach.');
        }

        $model = $this->detectStorageModel();
        if ($model === self::MODEL_SPLIT_TABLE) {
            if ($vaultId === 0) {
                $this->adapter->storage('warehouse')->compareAndSwap($account, $expectedVaultBlob, $replacementVaultBlob, null, 0);
                return;
            }
            $this->adapter->storage('ext_warehouse')->compareAndSwap($account, $expectedVaultBlob, $replacementVaultBlob, null, $vaultId);
            return;
        }

        $this->adapter->online()->assertOffline($account, true);
        $current = $this->readVault($account, $vaultId, true);
        if ($current['locked']) {
            throw new \DomainException('Unlock the warehouse password in-game before performing web transactions.');
        }
        if (!hash_equals($expectedVaultBlob, $current['binary'])) {
            throw new \DomainException('Warehouse Vault #' . $vaultId . ' changed concurrently; transaction aborted safely.');
        }

        $whMap = $this->adapter->mapping()['mappings']['warehouse'] ?? [];
        $binaryCol = SqlIdentifier::quote((string)$whMap['binary']);
        $keyCol = SqlIdentifier::quote((string)$whMap['key']);
        $table = $this->qualifiedTable($whMap);

        if ($model === self::MODEL_SINGLE_INDEXED) {
            $numCol = SqlIdentifier::quote((string)($whMap['number'] ?? 'VaultID'));
            $sql = 'DECLARE @changed TABLE (changed bit NOT NULL); '
                . 'UPDATE ' . $table . ' WITH (ROWLOCK) SET ' . $binaryCol . ' = CONVERT(varbinary(max), :new_hex, 2) '
                . 'OUTPUT CAST(1 AS bit) INTO @changed '
                . 'WHERE ' . $keyCol . ' = :acc AND ' . $numCol . ' = :vnum AND ' . $binaryCol . ' = CONVERT(varbinary(max), :old_hex, 2); '
                . 'SELECT COUNT(*) AS changed FROM @changed;';
            $res = $this->db->fetchOne($sql, [
                'new_hex' => bin2hex($replacementVaultBlob),
                'acc' => $account,
                'vnum' => $vaultId,
                'old_hex' => bin2hex($expectedVaultBlob),
            ]);
            if ((int)($res['changed'] ?? 0) !== 1) {
                throw new \RuntimeException('Indexed warehouse Compare-And-Swap failed for Vault #' . $vaultId . '.');
            }
            return;
        }

        // MODEL_BLOB_ARRAY
        $fullExpected = (string)($current['full_binary'] ?? '');
        $offset = $vaultId * $vaultBytes;
        $fullReplacement = substr_replace($fullExpected, $replacementVaultBlob, $offset, $vaultBytes);
        $sql = 'DECLARE @changed TABLE (changed bit NOT NULL); '
            . 'UPDATE ' . $table . ' WITH (ROWLOCK) SET ' . $binaryCol . ' = CONVERT(varbinary(max), :new_hex, 2) '
            . 'OUTPUT CAST(1 AS bit) INTO @changed '
            . 'WHERE ' . $keyCol . ' = :acc AND ' . $binaryCol . ' = CONVERT(varbinary(max), :old_hex, 2); '
            . 'SELECT COUNT(*) AS changed FROM @changed;';
        $res = $this->db->fetchOne($sql, [
            'new_hex' => bin2hex($fullReplacement),
            'acc' => $account,
            'old_hex' => bin2hex($fullExpected),
        ]);
        if ((int)($res['changed'] ?? 0) !== 1) {
            throw new \RuntimeException('Blob-array warehouse Compare-And-Swap failed for Vault #' . $vaultId . '.');
        }
    }

    /**
     * Lists all unlocked vaults for an account with grid occupancy and free space metrics.
     *
     * A list is a list of vaults. The items inside them are a separate
     * question, answered by an inspection, so a caller that only wants to know
     * which vaults an account has is not handed every item of every vault
     * with its raw binary in it. How many items a vault holds is a fact and
     * stays in the answer either way.
     *
     * @param bool $includeItems whether the items themselves are carried
     * @return array{account:string,model:string,active_vault_id:int,vaults:array<int,array>}
     */
    public function listVaults(string $account, bool $includeItems = false): array
    {
        SqlIdentifier::account($account);
        $state = $this->getActiveVaultState($account);
        $vaults = [];

        foreach ($state['unlocked_vault_ids'] as $vaultId) {
            try {
                $vaults[] = $this->vaultInspection($account, (int)$vaultId, $state['active_vault_id'] === (int)$vaultId, $includeItems);
            } catch (\Throwable $e) {
                // A vault that cannot be read is reported as unavailable.
                // The geometry shown is the one the account may use, not the
                // physical length of the column.
                $region = $this->access()->conservativeRegion((int)$vaultId);
                $vault = [
                    'vault_id' => (int)$vaultId,
                    'label' => $vaultId === 0 ? 'Primary Warehouse (Vault #0)' : 'Additional Vault (Vault #' . (int)$vaultId . ')',
                    'is_primary' => $vaultId === 0,
                    'is_active' => $state['active_vault_id'] === (int)$vaultId,
                    'is_available' => false,
                    'locked' => false,
                    'money' => 0,
                    'width' => (int)$region['width'],
                    'height' => (int)$region['height'],
                    'total_slots' => (int)$region['slots'],
                    'used_slots' => 0,
                    'free_slots' => (int)$region['slots'],
                    'item_count' => 0,
                    'extension' => false,
                    'normal_slots' => (int)$region['normal_slots'],
                    'physical_slots' => (int)$region['physical_slots'],
                    'error' => $e->getMessage(),
                ];
                if ($includeItems) {
                    $vault['items'] = [];
                }
                $vaults[] = $vault;
            }
        }

        return [
            'account' => $account,
            'model' => $state['model'],
            'active_vault_id' => $state['active_vault_id'],
            'active_vault' => $state['active_vault_id'],
            'vaults' => $vaults,
        ];
    }

    /**
     * Inspects a single vault and returns decoded items, slot dimensions, and 2D occupancy statistics.
     */
    public function inspectVault(string $account, int $vaultId = 0, bool $isActive = false): array
    {
        return $this->vaultInspection($account, $vaultId, $isActive, true);
    }

    /**
     * One vault, as an inspection or as a summary.
     *
     * The two differ in what they carry. An inspection carries the items: the
     * decoded item, its presentation and its raw binary. A summary carries
     * only what can be said about the vault without building that, so a caller
     * that wants to know which vaults an account has does not pay for the
     * items it did not ask for.
     */
    private function vaultInspection(string $account, int $vaultId, bool $isActive, bool $enrich): array
    {
        $raw = $this->readVault($account, $vaultId, false);
        $region = $raw['region'];
        $width = (int)$region['width'];
        $height = (int)$region['height'];
        $slots = (int)$region['slots'];
        $offset = (int)$region['offset'];
        $itemBytes = (int)$region['item_bytes'];
        $lockedSlots = $this->lockedSlotsForVault($account, $vaultId);
        $lockedMap = array_fill_keys($lockedSlots, true);

        $items = [];
        $itemCount = 0;
        $occupiedCells = array_fill(0, $slots, false);
        foreach ($lockedSlots as $ls) {
            if ($ls >= $offset && $ls < $offset + $slots) {
                $occupiedCells[$ls - $offset] = true;
            }
        }

        for ($slot = $offset; $slot < $offset + $slots; ++$slot) {
            $slice = substr($raw['binary'], $slot * $itemBytes, $itemBytes);
            $decoded = $this->codec->decode($slice);
            if ($decoded === null) {
                continue;
            }
            $itemCount++;
            $size = $this->catalog->dimensions((int)$decoded['group'], (int)$decoded['index']);
            $def = $this->catalog->definition((int)$decoded['group'], (int)$decoded['index']);
            $w = max(1, (int)($size['width'] ?? 1));
            $h = max(1, (int)($size['height'] ?? 1));

            $body = $slot - $offset;
            $col = $body % $width;
            $row = intdiv($body, $width);
            for ($dy = 0; $dy < $h; ++$dy) {
                for ($dx = 0; $dx < $w; ++$dx) {
                    $cx = $col + $dx;
                    $cy = $row + $dy;
                    if ($cx < $width && $cy < $height) {
                        $occupiedCells[$cy * $width + $cx] = true;
                    }
                }
            }

            if (!$enrich) {
                // The counts and the occupancy are already known. The item
                // itself is not built, because nobody asked for it.
                continue;
            }

            unset($decoded['raw']);
            $details = MarketService::formatItemDetails($decoded, $def);
            $items[] = array_merge($details, [
                'slot' => $slot,
                'x' => $col,
                'y' => $row,
                'width' => $w,
                'height' => $h,
                'vault_id' => $vaultId,
                'is_escrow_locked' => isset($lockedMap[$slot]),
                'name' => (string)($def['name'] ?? ('Item (' . $decoded['group'] . ',' . $decoded['index'] . ')')),
                'image' => MarketService::resolveItemImage((int)$decoded['group'], (int)$decoded['index'], (int)($decoded['level'] ?? 0)),
                'image_asset' => \WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver::deploymentDefault()->asset((int)$decoded['group'], (int)$decoded['index']),
                'hex' => strtoupper(bin2hex($slice)),
                'item' => $decoded,
                'raw_item' => $decoded,
            ]);
        }

        $usedSlots = count(array_filter($occupiedCells));
        $vault = [
            'vault_id' => $vaultId,
            'label' => $vaultId === 0 ? 'Primary Warehouse (Vault #0)' : 'Additional Vault (Vault #' . $vaultId . ')',
            'is_primary' => $vaultId === 0,
            'is_active' => $isActive,
            'is_available' => true,
            'locked' => $raw['locked'],
            'money' => $raw['money'],
            'width' => $width,
            'height' => $height,
            'total_slots' => $slots,
            'used_slots' => $usedSlots,
            'free_slots' => max(0, $slots - $usedSlots),
            'item_count' => $itemCount,
            // The extension is a second area inside this same vault. It is
            // reported on its own so that it is never confused with another
            // vault, and so a player can see why a vault is short.
            'extension' => (bool)$region['extension'],
            'normal_slots' => (int)$region['normal_slots'],
            'physical_slots' => (int)$region['physical_slots'],
        ];
        if ($enrich) {
            $vault['items'] = $items;
        }
        return $vault;
    }

    /**
     * Simulates 2D bin-packing of $N$ items (each having `width` and `height` or `group` and `index`)
     * against a warehouse binary blob to guarantee all items fit concurrently without overlapping.
     *
     * The placement is confined to the accessible region of the vault, and
     * an item may not cross the boundary between the normal region and the
     * extension region.
     *
     * @param string $blob Raw warehouse binary blob (the whole physical blob)
     * @param array<int,array{width?:int,height?:int,group?:int,index?:int}> $itemsToPlace
     * @param int[] $lockedSlots Escrow-locked slot indices
     * @param array<string,mixed>|null $region The accessible region of the vault
     * @return array<int,int>|null Map of `[inputIndex => allocatedSlotIndex]`, or `null` if all items cannot fit concurrently.
     */
    public function simulateBinPacking(string $blob, array $itemsToPlace, array $lockedSlots = [], ?array $region = null): ?array
    {
        $region = $region ?? $this->access()->conservativeRegion(0);
        $width = (int)$region['width'];
        $height = (int)$region['height'];
        $itemBytes = (int)$region['item_bytes'];
        $offset = (int)$region['offset'];
        $first = $offset;
        $accessible = (int)$region['slots'];
        $boundary = ((int)$region['extension_slots'] > 0) ? intdiv((int)$region['normal_slots'], $width) : null;
        if (strlen($blob) !== (int)$region['physical_bytes']) {
            throw new \DomainException('Invalid warehouse binary blob length for 2D bin-packing simulation.');
        }

        // Build initial 2D occupancy grid (height x width) from existing items + locked slots
        $occupancy = array_fill(0, $height, array_fill(0, $width, false));
        foreach ($lockedSlots as $ls) {
            $ls = (int)$ls;
            if ($ls >= $first && $ls < $first + $accessible) {
                $body = $ls - $offset;
                $occupancy[intdiv($body, $width)][$body % $width] = true;
            }
        }

        for ($slot = $first; $slot < $first + $accessible; ++$slot) {
            $slice = substr($blob, $slot * $itemBytes, $itemBytes);
            $decoded = $this->codec->decode($slice);
            if ($decoded === null) {
                continue;
            }
            $dims = $this->catalog->dimensions((int)$decoded['group'], (int)$decoded['index']);
            $w = max(1, (int)$dims['width']);
            $h = max(1, (int)$dims['height']);
            $body = $slot - $offset;
            $col = $body % $width;
            $row = intdiv($body, $width);
            for ($dy = 0; $dy < $h; ++$dy) {
                for ($dx = 0; $dx < $w; ++$dx) {
                    if ($row + $dy < $height && $col + $dx < $width) {
                        $occupancy[$row + $dy][$col + $dx] = true;
                    }
                }
            }
        }

        // Sort larger items (by area W*H descending) first for optimal 2D bin-packing while preserving original keys
        $indexedItems = [];
        foreach ($itemsToPlace as $idx => $spec) {
            $w = isset($spec['width']) ? (int)$spec['width'] : 0;
            $h = isset($spec['height']) ? (int)$spec['height'] : 0;
            if ($w <= 0 || $h <= 0) {
                $dims = $this->catalog->dimensions((int)($spec['group'] ?? 0), (int)($spec['index'] ?? 0));
                $w = (int)$dims['width'];
                $h = (int)$dims['height'];
            }
            if ($w > $width || $h > $height) {
                return null;
            }
            $indexedItems[] = [
                'orig_index' => $idx,
                'width' => max(1, $w),
                'height' => max(1, $h),
                'area' => max(1, $w) * max(1, $h),
            ];
        }

        usort($indexedItems, static function (array $a, array $b): int {
            if ($b['area'] !== $a['area']) {
                return $b['area'] <=> $a['area'];
            }
            return $a['orig_index'] <=> $b['orig_index'];
        });

        $allocations = [];
        foreach ($indexedItems as $entry) {
            $w = $entry['width'];
            $h = $entry['height'];
            $foundSlot = null;

            for ($y = 0; $y <= $height - $h && $foundSlot === null; ++$y) {
                for ($x = 0; $x <= $width - $w; ++$x) {
                    if ($boundary !== null && $y < $boundary && $y + $h > $boundary) {
                        continue;
                    }
                    $fitsHere = true;
                    for ($dy = 0; $dy < $h && $fitsHere; ++$dy) {
                        for ($dx = 0; $dx < $w; ++$dx) {
                            if ($occupancy[$y + $dy][$x + $dx]) {
                                $fitsHere = false;
                                break;
                            }
                        }
                    }
                    if ($fitsHere) {
                        $foundSlot = $offset + $y * $width + $x;
                        for ($dy = 0; $dy < $h; ++$dy) {
                            for ($dx = 0; $dx < $w; ++$dx) {
                                $occupancy[$y + $dy][$x + $dx] = true;
                            }
                        }
                        break;
                    }
                }
            }

            if ($foundSlot === null) {
                return null;
            }
            $allocations[$entry['orig_index']] = $foundSlot;
        }

        ksort($allocations);
        return $allocations;
    }

    /**
     * Resolves a target vault that can hold all `$itemsToPlace` concurrently.
     * - If `$preferredVaultId !== null`, validates that exact vault.
     * - If `$preferredVaultId === null`, searches all unlocked vaults in order and selects the first vault with sufficient 2D space.
     *
     * @return array{vault_id:int,allocations:array<int,int>,vault_state:array}
     */
    public function resolveTargetVault(string $account, array $itemsToPlace, ?int $preferredVaultId = null, bool $lock = false): array
    {
        SqlIdentifier::account($account);
        $state = $this->getActiveVaultState($account);
        $authorized = $state['unlocked_vault_ids'];

        if ($preferredVaultId !== null) {
            if (!in_array($preferredVaultId, $authorized, true)) {
                throw new \DomainException('Vault #' . $preferredVaultId . ' is not unlocked for this account.');
            }
            $vaultState = $this->readVault($account, $preferredVaultId, $lock, $authorized);
            if ($vaultState['locked']) {
                throw new \DomainException('Vault #' . $preferredVaultId . ' is protected by an in-game lock password.');
            }
            $lockedSlots = $this->lockedSlotsForVault($account, $preferredVaultId);
            $allocations = $this->simulateBinPacking($vaultState['binary'], $itemsToPlace, $lockedSlots, $vaultState['region']);
            if ($allocations === null) {
                throw new \DomainException('Insufficient contiguous free space in Warehouse Vault #' . $preferredVaultId . ' for the requested item(s).');
            }
            return [
                'vault_id' => $preferredVaultId,
                'vault_number' => $preferredVaultId,
                'slots' => array_values($allocations),
                'allocations' => $allocations,
                'vault_state' => $vaultState,
            ];
        }

        // Auto-resolve first unlocked vault with sufficient contiguous 2D space
        foreach ($authorized as $candidateVaultId) {
            try {
                $vaultState = $this->readVault($account, (int)$candidateVaultId, $lock, $authorized);
                if ($vaultState['locked']) {
                    continue;
                }
                $lockedSlots = $this->lockedSlotsForVault($account, (int)$candidateVaultId);
                $allocations = $this->simulateBinPacking($vaultState['binary'], $itemsToPlace, $lockedSlots, $vaultState['region']);
                if ($allocations !== null) {
                    return [
                        'vault_id' => (int)$candidateVaultId,
                        'vault_number' => (int)$candidateVaultId,
                        'slots' => array_values($allocations),
                        'allocations' => $allocations,
                        'vault_state' => $vaultState,
                    ];
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        throw new \DomainException('No unlocked warehouse vault has sufficient contiguous free slot space for the requested item(s).');
    }

    /**
     * Alias for resolveTargetVault supporting both naming conventions.
     */
    public function resolveAvailableVault(string $account, array $itemsToPlace, ?int $preferredVaultId = null, bool $lock = false): array
    {
        return $this->resolveTargetVault($account, $itemsToPlace, $preferredVaultId, $lock);
    }

    /**
     * Atomically injects one or more encoded item binaries into the target (or auto-resolved) vault inside an active SQL transaction.
     *
     * @param array<int,array{binary:string,width:int,height:int}> $encodedItems
     * @return array{vault_id:int,slots:array<int,int>,before_hex:string,after_hex:string}
     */
    public function deliverItemsInTransaction(string $account, array $encodedItems, ?int $preferredVaultId = null): array
    {
        if (!$this->db->inTransaction()) {
            throw new \DomainException('Multi-warehouse item injection must execute inside an active SQL transaction.');
        }
        if ($encodedItems === []) {
            throw new \DomainException('At least one item is required for warehouse delivery.');
        }

        $this->adapter->online()->assertOffline($account, true);
        $resolved = $this->resolveTargetVault($account, $encodedItems, $preferredVaultId, true);
        $vaultId = $resolved['vault_id'];
        $allocations = $resolved['allocations'];
        $expectedBlob = $resolved['vault_state']['binary'];
        $region = $resolved['vault_state']['region'];
        $itemBytes = (int)$region['item_bytes'];

        // The entitlement and the vault authorization are read again here,
        // inside the owning transaction, after the vault row is locked. A
        // grant that was withdrawn between the preflight and the write is
        // caught before anything is written.
        $revalidated = $this->access()->accessibleRegion($account, $vaultId);
        if ((int)$revalidated['slots'] !== (int)$region['slots']) {
            throw new \DomainException('The warehouse access changed while the delivery was being prepared.');
        }
        if (!in_array($vaultId, $this->access()->authorizedVaults($account)['ids'], true)) {
            throw new \DomainException('The vault is no longer authorized for this account.');
        }

        $updatedBlob = $expectedBlob;
        foreach ($encodedItems as $idx => $itemSpec) {
            $slot = $allocations[$idx] ?? null;
            if ($slot === null) {
                throw new \DomainException('Failed to allocate slot for item index ' . $idx . '.');
            }
            $itemBin = (string)$itemSpec['binary'];
            if (strlen($itemBin) !== $itemBytes) {
                throw new \DomainException('Encoded item binary size mismatch.');
            }
            // The slot comes from the accessible region, and the boundary
            // rule is enforced there, so a footprint never reaches into a
            // cell the account may not use.
            $this->access()->assertPlacement($region, (int)$slot, (int)($itemSpec['width'] ?? 1), (int)($itemSpec['height'] ?? 1));
            $updatedBlob = substr_replace($updatedBlob, $itemBin, $slot * $itemBytes, $itemBytes);
        }

        $this->compareAndSwapVault($account, $vaultId, $expectedBlob, $updatedBlob);

        return [
            'vault_id' => $vaultId,
            'slots' => $allocations,
            'before_hex' => strtoupper(bin2hex($expectedBlob)),
            'after_hex' => strtoupper(bin2hex($updatedBlob)),
        ];
    }

    /**
     * Returns active escrow-locked slot indices for a given account and vault index.
     *
     * @return int[]
     */
    public function lockedSlotsForVault(string $account, int $vaultId): array
    {
        $sourceType = $vaultId === 0 ? 'WAREHOUSE' : 'EXT_WAREHOUSE';
        $containerKey = $vaultId === 0 ? 'warehouse' : ('vault:' . $vaultId);
        try {
            $rows = $this->db->fetchAll(
                'SELECT slot_index FROM ' . Sql::table($this->schema, 'ZendaWeb_item_locks')
                . ' WHERE account_id = :acc AND source_type = :src AND container_key = :ckey',
                ['acc' => $account, 'src' => $sourceType, 'ckey' => $containerKey]
            );
            return array_map(static fn(array $r): int => (int)$r['slot_index'], $rows);
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function qualifiedTable(array $map): string
    {
        $settings = $this->adapter->mapping();
        $dbLogical = ($map['database'] ?? 'game') === 'account' ? 'account_database' : 'game_database';
        $dbName = (string)($settings[$dbLogical] ?? 'MuOnline');
        $schemaName = (string)($map['schema'] ?? 'dbo');
        $tableName = (string)$map['table'];
        return SqlIdentifier::database($dbName) . '.' . SqlIdentifier::quote($schemaName) . '.' . SqlIdentifier::quote($tableName);
    }
}

