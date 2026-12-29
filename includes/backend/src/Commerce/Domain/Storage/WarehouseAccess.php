<?php
declare(strict_types=1);

namespace WebEngine\Backend\Commerce\Domain\Storage;

use WebEngine\Backend\Database\Universal\Commerce\SqlIdentifier;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\DatabaseAdapterInterface;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;

/**
 * The one owner of what a warehouse vault is, and of what may be touched in it.
 *
 * Six different things used to be one thing called "the warehouse":
 *
 *  - the physical layout, which decides how many bytes a native blob really
 *    is and nothing else;
 *  - the vault identity, which is the numbered vault a request addresses and
 *    where its bytes are stored;
 *  - the active vault, which is the one the game server shows the player;
 *  - the authorized vaults, which are the identities this account may use;
 *  - the extension, which is a second 8x15 area inside the *same* vault, is
 *    an entitlement, is optional, and is not another vault;
 *  - the accessible region, which is the slots that may be read or written
 *    right now.
 *
 * They were read from each other. A blob that was 240 slots long was
 * presented as 240 usable slots, so a deployment that had never bought the
 * extension was offered the extension's slots. A positive integer in a
 * column whose name looked like a count was read as "this account may use
 * three vaults" without anyone having established what the column means.
 * A column called "WarehouseExpansion" was treated as proof that the
 * expansion existed, and the very same name was also used for the active
 * vault selector.
 *
 * This class separates them, and it separates them by *evidence*. A column
 * is read as an entitlement, a count or a selector only when the deployment
 * says that it is one. Missing, ambiguous, failed, malformed, expired or
 * unknown evidence grants nothing at all.
 */
final class WarehouseAccess
{
    /** A normal warehouse is one 8x15 vault. */
    public const NORMAL_SLOTS = 120;

    /** A normal warehouse is eight cells wide. */
    public const NORMAL_WIDTH = 8;

    private DatabaseAdapterInterface $adapter;
    private SqlConnectionInterface $db;

    public function __construct(DatabaseAdapterInterface $adapter, SqlConnectionInterface $db)
    {
        $this->adapter = $adapter;
        $this->db = $db;
    }

    /**
     * The deployment's declaration of the multi-vault model.
     *
     * @return array<string,mixed>
     */
    public function multiWarehouse(): array
    {
        $config = $this->adapter->mapping()['multi_warehouse'] ?? [];
        return is_array($config) ? $config : [];
    }

    /**
     * The deployment's declaration of warehouse extension.
     *
     * @return array<string,mixed>
     */
    public function extension(): array
    {
        $config = $this->adapter->mapping()['warehouse_extension'] ?? [];
        return is_array($config) ? $config : [];
    }

    /**
     * The storage model this deployment uses.
     *
     * The blob-array model is only used when the deployment declares a
     * chunking contract. A blob that merely happens to be divisible by 120
     * is not two vaults: it is one blob of that length.
     */
    public function storageModel(): string
    {
        $config = $this->multiWarehouse();
        $explicit = strtolower((string)($config['model'] ?? ''));
        if (in_array($explicit, ['split_table', 'single_indexed', 'blob_array'], true)) {
            if ($explicit !== 'blob_array' || $this->chunkingContract()['enabled'] === true) {
                return $explicit;
            }
        }
        if ($this->chunkingContract()['enabled'] === true) {
            return 'blob_array';
        }
        $warehouse = $this->adapter->mapping()['mappings']['warehouse'] ?? [];
        if (!empty($warehouse['number'])) {
            return 'single_indexed';
        }
        return 'split_table';
    }

    /**
     * The explicit chunking contract for a blob that holds several vaults.
     *
     * @return array{enabled:bool,chunk_slots:int,reason:string}
     */
    public function chunkingContract(): array
    {
        $config = $this->multiWarehouse()['chunking'] ?? [];
        $config = is_array($config) ? $config : [];
        if (empty($config['enabled'])) {
            return ['enabled' => false, 'chunk_slots' => 0, 'reason' => 'No chunking contract is declared.'];
        }
        $slots = $config['chunk_slots'] ?? null;
        if (!is_int($slots) || $slots < 1) {
            return ['enabled' => false, 'chunk_slots' => 0, 'reason' => 'The chunking contract does not declare a chunk size.'];
        }
        return ['enabled' => true, 'chunk_slots' => $slots, 'reason' => 'A chunking contract is declared.'];
    }

    /**
     * The physical layout of one vault: the exact length its blob must have.
     *
     * The physical length is a fact about the native column. It says nothing
     * about how many of those slots may be used.
     *
     * @return array{kind:string,item_bytes:int,slots:int,width:int,height:int,offset:int,vault_bytes:int}
     */
    public function physicalLayout(int $vaultId = 0): array
    {
        $chunking = $this->chunkingContract();
        if ($chunking['enabled'] === true) {
            // Every vault of a chunked container is one chunk of the same
            // container. The chunk size is declared; it is never derived
            // from the length of the blob.
            $primary = $this->containerLayout('warehouse');
            $chunk = $chunking['chunk_slots'];
            if ($chunk > $primary['slots']) {
                throw new \DomainException('The chunking contract is larger than the physical container.');
            }
            $primary['slots'] = $chunk;
            $primary['height'] = (int)max(1, intdiv($chunk, $primary['width']));
            $primary['vault_bytes'] = $chunk * $primary['item_bytes'];
            $primary['kind'] = 'warehouse';
            return $primary;
        }
        return $this->containerLayout($vaultId === 0 ? 'warehouse' : 'ext_warehouse');
    }

    /**
     * The physical layout of one mapped container.
     *
     * @return array{kind:string,item_bytes:int,slots:int,width:int,height:int,offset:int,vault_bytes:int}
     */
    private function containerLayout(string $kind): array
    {
        $settings = $this->adapter->mapping();
        $map = $settings['mappings'][$kind] ?? [];
        $itemBytes = (int)($settings['item_bytes'] ?? 0);
        $slots = (int)($map['slots'] ?? 0);
        $width = (int)($map['width'] ?? 0);
        $height = (int)($map['height'] ?? 0);
        $offset = (int)($map['offset'] ?? 0);
        // The mapped container is the authority for its own layout: it is
        // what the exact-length validation uses. The raw mapping is only
        // read when the container cannot be built, which happens when the
        // additional-vault table is switched off.
        try {
            $base = $this->adapter->storage($kind)->layout();
            $itemBytes = (int)($base['item_bytes'] ?? $itemBytes);
            $width = (int)($base['width'] ?? $width);
            $height = (int)($base['height'] ?? $height);
            $offset = (int)($base['offset'] ?? $offset);
            // A container that does not declare a slot count is read as the
            // grid it declares, exactly as the layout has always been read.
            $slots = (int)($base['slots'] ?? ($width * $height));
        } catch (\Throwable $error) {
            $map = $settings['mappings'][$kind] ?? [];
            $width = (int)($map['width'] ?? 0);
            $height = (int)($map['height'] ?? 0);
            $offset = (int)($map['offset'] ?? 0);
            $slots = (int)($map['slots'] ?? ($width * $height));
        }
        if ($itemBytes < 1 || $slots < 1 || $width < 1 || $height < 1) {
            throw new \DomainException('The warehouse layout is not verified for this deployment.');
        }
        return [
            'kind' => $kind,
            'item_bytes' => $itemBytes,
            'slots' => $slots,
            'width' => $width,
            'height' => $height,
            'offset' => $offset,
            'vault_bytes' => $slots * $itemBytes,
        ];
    }

    /**
     * Whether a secondary vault may share this deployment's geometry.
     *
     * The additional-vault table has its own verified mapping, and it is
     * read rather than borrowed. A deployment whose additional vaults are a
     * different shape from its primary vault is refused outright rather
     * than read with the wrong geometry.
     */
    public function assertUniformGeometry(int $vaultId): void
    {
        if ($vaultId === 0 || $this->chunkingContract()['enabled'] === true) {
            return;
        }
        $primary = $this->containerLayout('warehouse');
        $secondary = $this->containerLayout('ext_warehouse');
        if ($primary['slots'] !== $secondary['slots']
            || $primary['width'] !== $secondary['width']
            || $primary['item_bytes'] !== $secondary['item_bytes']) {
            throw new \DomainException('This deployment mixes primary and additional vault geometry, which is not supported.');
        }
    }

    /**
     * The normal region of a vault: the first 8x15 area, with no extension.
     */
    public function normalSlots(int $vaultId = 0): int
    {
        $physical = $this->physicalLayout($vaultId);
        $declared = $this->adapter->mapping()['mappings'][$physical['kind']]['normal_slots'] ?? null;
        if (is_int($declared) && $declared > 0) {
            if ($declared > $physical['slots']) {
                throw new \DomainException('The declared normal region is larger than the physical container.');
            }
            return $declared;
        }
        return (int)min($physical['slots'], self::NORMAL_SLOTS);
    }

    /**
     * Whether the deployment declares warehouse extension at all.
     *
 * @return array{supported:bool,reason:string}
     */
    public function extensionSupport(): array
    {
        if (empty($this->extension()['supported'])) {
            return ['supported' => false, 'reason' => 'The deployment does not declare warehouse extension support.'];
        }
        return ['supported' => true, 'reason' => 'The deployment declares warehouse extension support.'];
    }

    /**
     * Whether this account may use the extension region of its vault.
     *
     * The evidence is read from the source the deployment names, and from
     * nowhere else. A positive integer is only an entitlement when the
     * deployment has recorded that this field means "enabled" natively,
     * because a positive integer in an unreviewed field is a guess.
     *
     * @return array{entitled:bool,reason:string,evidence:array<string,mixed>|null}
     */
    public function extensionEntitlement(string $account): array
    {
        SqlIdentifier::account($account);
        $support = $this->extensionSupport();
        if (!$support['supported']) {
            return ['entitled' => false, 'reason' => $support['reason'], 'evidence' => null];
        }
        $source = $this->extension()['entitlement'] ?? [];
        $source = is_array($source) ? $source : [];
        if ((string)($source['kind'] ?? '') !== 'column') {
            return ['entitled' => false, 'reason' => 'No reviewed extension entitlement source is configured.', 'evidence' => null];
        }
        if ((string)($source['value_means'] ?? '') !== 'enabled') {
            return ['entitled' => false, 'reason' => 'The extension entitlement source has no reviewed native meaning.', 'evidence' => null];
        }
        $table = (string)($source['table'] ?? '');
        $keyColumn = (string)($source['key_column'] ?? '');
        $valueColumn = (string)($source['value_column'] ?? '');
        if ($table === '' || $keyColumn === '' || $valueColumn === '') {
            return ['entitled' => false, 'reason' => 'The extension entitlement source is incomplete.', 'evidence' => null];
        }
        $schema = (string)($source['schema'] ?? 'dbo');
        $expiresColumn = (string)($source['expires_column'] ?? '');
        $settings = $this->adapter->mapping();
        $logical = (string)($source['database'] ?? 'game');
        $database = (string)($settings[$logical . '_database'] ?? $settings['game_database'] ?? 'MuOnline');
        $columns = [SqlIdentifier::quote($valueColumn) . ' AS entitlement'];
        if ($expiresColumn !== '') {
            $columns[] = SqlIdentifier::quote($expiresColumn) . ' AS entitlement_expires';
        }
        $qualified = SqlIdentifier::database($database) . '.' . SqlIdentifier::quote($schema) . '.' . SqlIdentifier::quote($table);
        try {
            $rows = $this->db->fetchAll(
                'SELECT TOP 2 ' . implode(', ', $columns) . ' FROM ' . $qualified
                . ' WHERE ' . SqlIdentifier::quote($keyColumn) . ' = :acc',
                ['acc' => $account]
            );
        } catch (\Throwable $error) {
            return ['entitled' => false, 'reason' => 'The extension entitlement could not be read.', 'evidence' => null];
        }
        if (count($rows) !== 1) {
            return [
                'entitled' => false,
                'reason' => count($rows) === 0
                    ? 'No extension entitlement record exists for this account.'
                    : 'The extension entitlement record is ambiguous.',
                'evidence' => null,
            ];
        }
        $row = $rows[0];
        $value = $row['entitlement'] ?? null;
        if (!is_numeric($value)) {
            return ['entitled' => false, 'reason' => 'The extension entitlement value is not a number.', 'evidence' => null];
        }
        if ((int)$value <= 0) {
            return ['entitled' => false, 'reason' => 'The extension entitlement is not positive.', 'evidence' => null];
        }
        $expires = null;
        if ($expiresColumn !== '') {
            $expires = $row['entitlement_expires'] ?? null;
            if ($expires === null || $expires === '') {
                return ['entitled' => false, 'reason' => 'The extension entitlement has no expiry evidence.', 'evidence' => null];
            }
            $timestamp = strtotime((string)$expires);
            if ($timestamp === false) {
                return ['entitled' => false, 'reason' => 'The extension entitlement expiry is unreadable.', 'evidence' => null];
            }
            if ($timestamp <= time()) {
                return ['entitled' => false, 'reason' => 'The extension entitlement has expired.', 'evidence' => null];
            }
        }
        return [
            'entitled' => true,
            'reason' => 'The extension entitlement is established.',
            'evidence' => ['value' => (int)$value, 'expires' => $expires],
        ];
    }

    /**
     * The slots of a vault that may be read and written right now.
     *
     * The physical blob is never truncated. The region says which of its
     * cells the player may touch; the rest of the blob stays exactly as it
     * is, byte for byte.
     *
     * @return array<string,mixed>
     */
    public function accessibleRegion(string $account, int $vaultId = 0): array
    {
        $physical = $this->physicalLayout($vaultId);
        $normal = $this->normalSlots($vaultId);
        $extensionSlots = max(0, $physical['slots'] - $normal);
        $entitlement = ['entitled' => false, 'reason' => 'This vault has no extension region.', 'evidence' => null];
        if ($extensionSlots > 0) {
            $entitlement = $this->extensionEntitlement($account);
        }
        $extension = $extensionSlots > 0 && $entitlement['entitled'];
        return $this->region($physical, $normal, $extension, $entitlement, $vaultId);
    }

    /**
     * The region of a vault when no entitlement has been established.
     *
     * This is the answer for a caller that has not established anything:
     * the normal region, and nothing else.
     *
     * @return array<string,mixed>
     */
    public function conservativeRegion(int $vaultId = 0): array
    {
        $physical = $this->physicalLayout($vaultId);
        $normal = $this->normalSlots($vaultId);
        return $this->region($physical, $normal, false, [
            'entitled' => false,
            'reason' => 'No extension entitlement was established.',
            'evidence' => null,
        ], $vaultId);
    }

    /**
     * The shape every region answer has.
     *
     * @param array<string,mixed> $physical
     * @param array<string,mixed> $entitlement
     * @return array<string,mixed>
     */
    private function region(array $physical, int $normal, bool $extension, array $entitlement, int $vaultId): array
    {
        $extensionSlots = max(0, $physical['slots'] - $normal);
        $accessible = $extension ? $physical['slots'] : $normal;
        $width = $physical['width'];
        if ($accessible % $width !== 0) {
            throw new \DomainException('The accessible warehouse region is not a whole number of rows.');
        }
        $first = $physical['offset'];
        return [
            'vault_id' => $vaultId,
            'kind' => $physical['kind'],
            'item_bytes' => $physical['item_bytes'],
            'slots' => $accessible,
            'width' => $width,
            'height' => intdiv($accessible, $width),
            'offset' => $physical['offset'],
            'first_slot' => $first,
            'last_slot' => $first + $accessible - 1,
            'normal_slots' => $normal,
            'extension_slots' => $extensionSlots,
            'extension' => $extension,
            'entitlement' => $entitlement,
            'physical_slots' => $physical['slots'],
            'physical_bytes' => $physical['vault_bytes'],
            'vault_bytes' => $accessible * $physical['item_bytes'],
            'normal_bytes' => $normal * $physical['item_bytes'],
        ];
    }

    /**
     * Whether a footprint may be placed at a slot of the accessible region.
     *
     * The normal region and the extension region are two areas. An item
     * that crosses the boundary between them is refused, because native
     * placement across that boundary is not established: an 8x30 display
     * does not prove that the game server may place an item across it.
     *
     * @param array<string,mixed> $region
     */
    public function assertPlacement(array $region, int $slot, int $width, int $height): void
    {
        $gridWidth = (int)($region['width'] ?? 0);
        $first = (int)($region['first_slot'] ?? 0);
        $last = (int)($region['last_slot'] ?? -1);
        if ($gridWidth < 1 || $last < $first) {
            throw new \DomainException('The accessible region of this vault is not established.');
        }
        if ($slot < $first || $slot > $last) {
            throw new \DomainException('Slot ' . $slot . ' is outside the accessible region of this vault.');
        }
        $col = ($slot - $first) % $gridWidth;
        $row = intdiv($slot - $first, $gridWidth);
        if ($width < 1 || $height < 1 || $col + $width > $gridWidth || $row + $height > (int)$region['height']) {
            throw new \DomainException('The item does not fit inside the accessible region of this vault.');
        }
        if ((int)($region['extension_slots'] ?? 0) > 0) {
            $boundary = intdiv((int)$region['normal_slots'], $gridWidth);
            if ($row < $boundary && $row + $height > $boundary) {
                throw new \DomainException('An item may not cross the boundary between the warehouse and its extension.');
            }
        }
    }

    /**
     * The vault count this account's evidence establishes.
     *
     * The count is read from the column the deployment names as the count.
     * A legacy deployment that named its count column "expansion_column"
     * keeps exactly the vaults it had before: the same column, the same
     * meaning, no more. What is gone is the guessed default column name,
     * which granted vaults nobody had established.
     *
     * @return array{count:int,declared:bool,reason:string}
     */
    public function vaultCount(string $account): array
    {
        SqlIdentifier::account($account);
        $config = $this->multiWarehouse();
        $column = $config['vault_count_column'] ?? ($config['expansion_column'] ?? null);
        if (!is_string($column) || $column === '') {
            return ['count' => 0, 'declared' => false, 'reason' => 'No vault count column is declared.'];
        }
        $state = $this->readStateRow($account, [$column => 'vault_count']);
        if (!$state['found']) {
            return ['count' => 0, 'declared' => true, 'reason' => $state['reason']];
        }
        $value = $state['values']['vault_count'] ?? null;
        if (!is_numeric($value)) {
            return ['count' => 0, 'declared' => true, 'reason' => 'The declared vault count is not a number.'];
        }
        $count = (int)$value;
        if ($count < 1) {
            return ['count' => 0, 'declared' => true, 'reason' => 'The declared vault count is not positive.'];
        }
        return ['count' => $count, 'declared' => true, 'reason' => 'The declared vault count was read.'];
    }

    /**
     * The vault identities this account physically has.
     *
     * A row in the additional-vault table is the account's own evidence
     * that the vault exists. A number that is merely within a declared
     * count is not: a count says how many may be used, not that they are
     * there.
     *
     * @return array{ids:int[],reason:string}
     */
    public function discoverVaults(string $account): array
    {
        SqlIdentifier::account($account);
        $model = $this->storageModel();
        $settings = $this->adapter->mapping();
        if ($model === 'blob_array') {
            $contract = $this->chunkingContract();
            if ($contract['enabled'] !== true) {
                return ['ids' => [0], 'reason' => $contract['reason']];
            }
            $container = $this->containerLayout('warehouse');
            $count = (int)max(1, intdiv($container['slots'], $contract['chunk_slots']));
            return ['ids' => range(0, $count - 1), 'reason' => 'The chunking contract declares the chunk size.'];
        }
        $kind = $model === 'single_indexed' ? 'warehouse' : 'ext_warehouse';
        $map = $settings['mappings'][$kind] ?? [];
        $table = (string)($map['table'] ?? '');
        $key = (string)($map['key'] ?? '');
        $number = (string)($map['number'] ?? '');
        if ($table === '' || $key === '' || $number === '') {
            return ['ids' => [0], 'reason' => 'No additional vault table is mapped.'];
        }
        $schema = (string)($map['schema'] ?? 'dbo');
        $logical = (string)($map['database'] ?? 'game');
        $database = (string)($settings[$logical . '_database'] ?? $settings['game_database'] ?? 'MuOnline');
        $qualified = SqlIdentifier::database($database) . '.' . SqlIdentifier::quote($schema) . '.' . SqlIdentifier::quote($table);
        try {
            $rows = $this->db->fetchAll(
                'SELECT ' . SqlIdentifier::quote($number) . ' AS vault_num FROM ' . $qualified
                . ' WHERE ' . SqlIdentifier::quote($key) . ' = :acc ORDER BY ' . SqlIdentifier::quote($number) . ' ASC',
                ['acc' => $account]
            );
        } catch (\Throwable $error) {
            return ['ids' => [0], 'reason' => 'The account vault rows could not be read.'];
        }
        $ids = [0];
        foreach ($rows as $row) {
            $value = $row['vault_num'] ?? null;
            if (!is_numeric($value)) {
                continue;
            }
            $id = (int)$value;
            if ($id > 0 && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        sort($ids);
        return ['ids' => $ids, 'reason' => 'The account vault rows were read.'];
    }

    /**
     * The vault identities this account may use.
     *
     * The primary vault is always there. An additional vault needs two
     * independent things: the account must have a row for it, and the
     * account's declared count must cover it. Either one alone grants
     * nothing.
     *
     * @return array{ids:int[],reason:string,count:array<string,mixed>}
     */
    public function authorizedVaults(string $account): array
    {
        $discovered = $this->discoverVaults($account);
        $count = $this->vaultCount($account);
        $max = max(1, (int)($this->multiWarehouse()['max_vaults'] ?? 5));
        $ids = [0];
        $reason = $discovered['reason'];
        if (!$count['declared']) {
            $reason .= ' No vault count is declared, so only the vaults the account has a row for are authorized.';
        } elseif ($count['count'] < 1) {
            $reason .= ' ' . $count['reason'] . ' Only the primary vault is authorized.';
            return ['ids' => [0], 'reason' => $reason, 'count' => $count];
        } else {
            $limit = min($count['count'], $max);
            foreach ($discovered['ids'] as $id) {
                if ($id > 0 && $id < $limit && !in_array($id, $ids, true)) {
                    $ids[] = $id;
                }
            }
            sort($ids);
        }
        return ['ids' => $ids, 'reason' => $reason, 'count' => $count];
    }

    /**
     * The column that holds the active vault selector, when one is declared.
     */
    public function activeVaultColumn(): ?string
    {
        $column = $this->multiWarehouse()['active_vault_column'] ?? null;
        return is_string($column) && $column !== '' ? $column : null;
    }

    /**
     * The active vault this account has selected.
     *
     * @return array{active_vault:int,declared:bool,reason:string}
     */
    public function activeVault(string $account, array $authorized): array
    {
        $column = $this->activeVaultColumn();
        if ($column === null) {
            return ['active_vault' => 0, 'declared' => false, 'reason' => 'No active vault selector column is declared.'];
        }
        $state = $this->readStateRow($account, [$column => 'active_vault']);
        if (!$state['found']) {
            return ['active_vault' => 0, 'declared' => true, 'reason' => $state['reason']];
        }
        $value = $state['values']['active_vault'] ?? null;
        if (!is_numeric($value)) {
            return ['active_vault' => 0, 'declared' => true, 'reason' => 'The active vault selector is not a number.'];
        }
        $selected = max(0, (int)$value);
        if (!in_array($selected, $authorized, true)) {
            return [
                'active_vault' => (int)($authorized[0] ?? 0),
                'declared' => true,
                'reason' => 'The selected vault is not authorized for this account.',
            ];
        }
        return ['active_vault' => $selected, 'declared' => true, 'reason' => 'The active vault was read.'];
    }

    /**
     * Reads the account's state row from the declared state table.
     *
     * @param array<string,string> $columns column name => alias
     * @return array{found:bool,reason:string,values:array<string,mixed>}
     */
    private function readStateRow(string $account, array $columns): array
    {
        $config = $this->multiWarehouse();
        $table = (string)($config['state_table'] ?? '');
        $keyColumn = (string)($config['state_key_column'] ?? '');
        if ($table === '' || $keyColumn === '') {
            return ['found' => false, 'reason' => 'No state table is declared for the multi-vault model.', 'values' => []];
        }
        $schema = (string)($config['state_schema'] ?? 'dbo');
        $settings = $this->adapter->mapping();
        $database = (string)($settings['game_database'] ?? 'MuOnline');
        $selected = [];
        foreach ($columns as $column => $alias) {
            $selected[] = SqlIdentifier::quote($column) . ' AS ' . $alias;
        }
        $qualified = SqlIdentifier::database($database) . '.' . SqlIdentifier::quote($schema) . '.' . SqlIdentifier::quote($table);
        try {
            $rows = $this->db->fetchAll(
                'SELECT TOP 2 ' . implode(', ', $selected) . ' FROM ' . $qualified
                . ' WHERE ' . SqlIdentifier::quote($keyColumn) . ' = :acc',
                ['acc' => $account]
            );
        } catch (\Throwable $error) {
            return ['found' => false, 'reason' => 'The account state row could not be read.', 'values' => []];
        }
        if (count($rows) !== 1) {
            return [
                'found' => false,
                'reason' => count($rows) === 0
                    ? 'No account state row exists.'
                    : 'The account state row is ambiguous.',
                'values' => [],
            ];
        }
        return ['found' => true, 'reason' => 'The account state row was read.', 'values' => $rows[0]];
    }
}
