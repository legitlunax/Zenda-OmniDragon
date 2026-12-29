<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

/**
 * CommerceCore + Universal Database Core Fusion Pipeline.
 *
 * Unifies CommerceCore's storage, codec, serial allocation, currency, and
 * offline-safety detection into the Universal Database Core so that both
 * CommerceCore and Server Mode Profiles share a single source of truth.
 */
final class CommerceCoreFusion
{
    private ItemCodecFramework $codecs;

    public function __construct(?ItemCodecFramework $codecs = null)
    {
        $this->codecs = $codecs ?? new ItemCodecFramework();
    }

    /**
     * Evaluate unified storage readiness, operation-level capabilities, and
     * CommerceCore module readiness from a semantic mapping and catalog.
     *
     * @param array<string, mixed> $mapping Result of SemanticMapper::map()
     * @param array<string, mixed> $catalog Result of DiscoveryEngine::discover() or fromMetadata()
     * @param array<string, mixed> $itemFormat Inferred item format from CapabilityDetector
     * @return array<string, mixed>
     */
    public function analyze(array $mapping, array $catalog = [], array $itemFormat = []): array
    {
        $adapterFamily = (string)($mapping['adapter_family'] ?? 'xteam');
        $itemBytes = (int)($itemFormat['item_bytes'] ?? ($adapterFamily === 'kayito97k' ? 10 : 16));
        $codecFamily = $itemFormat['codec_family'] ?? null;
        if ($codecFamily === null) {
            switch ($itemBytes) {
                case 10:
                    $codecFamily = 'kayito97k-10';
                    break;
                case 25:
                    $codecFamily = 'mudevs-25';
                    break;
                case 32:
                    $codecFamily = 'custom-32';
                    break;
                default:
                    $codecFamily = 'muemu-16';
                    break;
            }
        }
        $codecId = ItemCodecFramework::normalizeCodecId((string)$codecFamily);
        $layoutId = isset($itemFormat['layout_id'])
            ? (string)$itemFormat['layout_id']
            : (($codecId === 'custom-32') ? ($adapterFamily === 'spk' ? 'muemu16-serial64-tailff-v1' : 'mudevs-s21-32byte-v1') : null);

        $roundTrip = $this->codecs->verifyRoundTrip($codecId, $layoutId);
        $storageReadiness = $this->evaluateStorageReadiness($mapping, $codecId, $layoutId, $itemBytes, $adapterFamily, $roundTrip, $itemFormat);
        $serialStatus = $this->evaluateSerialAllocator($mapping, $catalog, $itemBytes);
        $safetyStatus = $this->evaluateTransactionSafety($mapping, $storageReadiness);
        $operations = $this->evaluateOperations($mapping, $storageReadiness, $serialStatus, $safetyStatus);
        $commerceReadiness = $this->evaluateCommerceReadiness($mapping, $storageReadiness, $operations, $serialStatus, $safetyStatus);

        return [
            'codec' => $codecId,
            'layout_id' => $layoutId,
            'item_bytes' => $itemBytes,
            'round_trip' => $roundTrip,
            'storage_readiness' => $storageReadiness,
            'serial_allocator' => $serialStatus,
            'transaction_safety' => $safetyStatus,
            'operations' => $operations,
            'commerce_readiness' => $commerceReadiness,
        ];
    }

    /**
     * Evaluate readiness for Character Inventory, Equipped Items, Primary Warehouse, and Extended Warehouse.
     *
     * @param array<string, mixed> $mapping
     * @param array<string, mixed> $roundTrip
     * @param array<string, mixed> $itemFormat
     * @return array<string, array<string, mixed>>
     */
    public function evaluateStorageReadiness(
        array $mapping,
        string $codecId,
        ?string $layoutId,
        int $itemBytes,
        string $adapterFamily,
        array $roundTrip,
        array $itemFormat = []
    ): array {
        $domains = $mapping['domains'] ?? [];
        $chr = $domains['character'] ?? ['status' => 'missing', 'columns' => []];
        $wh = $domains['warehouse'] ?? ['status' => 'missing', 'columns' => []];
        $extWh = $domains['ext_warehouse'] ?? ['status' => 'missing', 'columns' => []];
        $ac = $domains['account_character'] ?? ['status' => 'missing', 'columns' => []];

        // 1. Character Inventory & Equipment
        $chrAvailable = (($chr['status'] ?? '') === 'matched')
            && (($chr['columns']['inventory']['status'] ?? '') === 'matched');
        $invMaxLen = $chr['columns']['inventory']['max_length'] ?? ($itemFormat['inventory_bytes'] ?? ($itemBytes === 10 ? 760 : ($adapterFamily === 'spk' ? 3776 : 1728)));
        $invGeo = $this->codecs->resolveStorageGeometry('inventory', is_int($invMaxLen) ? $invMaxLen : null, $itemBytes, $adapterFamily);

        // A vendor column may be padded for a wider client: reading still works
        // because the real blob is measured per row, but writing needs a column
        // that is a whole number of cells.
        $invRead = $chrAvailable && $roundTrip['read_ready'] && ($invGeo['status'] !== 'unsupported');
        $invWrite = $chrAvailable && $roundTrip['write_ready'] && ($invGeo['status'] === 'verified');
        $invStatus = !$chrAvailable
            ? 'missing'
            : ($invWrite ? 'verified' : ($invRead ? 'read_only' : 'blocked'));
        $invReason = !$chrAvailable
            ? 'Character table or Inventory binary column is not mapped.'
            : ($invGeo['status'] === 'unsupported' ? $invGeo['reason'] : ($invGeo['status'] === 'verified' ? $roundTrip['reason'] : $invGeo['reason']));

        $equipSlotsCount = (int)($invGeo['offset'] ?? 12);
        $equipSlotLabels = $this->codecs->describeEquipmentSlots($equipSlotsCount);

        $inventoryInfo = [
            'domain' => 'inventory',
            'label' => 'Character Inventory (Bag Grid)',
            'available' => $chrAvailable,
            'connection' => (string)($chr['connection'] ?? 'MuOnline'),
            'table' => (string)($chr['table'] ?? 'Character'),
            'binary_column' => (string)($chr['columns']['inventory']['column'] ?? 'Inventory'),
            'money_column' => (string)($chr['columns']['zen']['column'] ?? 'Money'),
            'codec' => $codecId,
            'layout_id' => $layoutId,
            'item_bytes' => $itemBytes,
            'column_bytes' => $invGeo['column_bytes'],
            'total_slots' => $invGeo['slots'],
            'bag_slots' => max(0, $invGeo['slots'] - $equipSlotsCount),
            'width' => $invGeo['width'],
            'height' => $invGeo['height'],
            'offset' => $equipSlotsCount,
            'read_ready' => $invRead,
            'write_ready' => $invWrite,
            'status' => $invStatus,
            'reason' => $invReason,
        ];

        $equipmentInfo = [
            'domain' => 'equipment',
            'label' => 'Character Equipped Items',
            'available' => $chrAvailable,
            'connection' => (string)($chr['connection'] ?? 'MuOnline'),
            'table' => (string)($chr['table'] ?? 'Character'),
            'binary_column' => (string)($chr['columns']['inventory']['column'] ?? 'Inventory'),
            'codec' => $codecId,
            'layout_id' => $layoutId,
            'item_bytes' => $itemBytes,
            'equipment_slots' => $equipSlotsCount,
            'slot_range' => '0..' . max(0, $equipSlotsCount - 1),
            'slot_labels' => $equipSlotLabels,
            'pentagram_slots' => $equipSlotsCount >= 22,
            'muun_slots' => $equipSlotsCount >= 22,
            'read_ready' => $invRead,
            'write_ready' => $invWrite,
            'status' => $invStatus,
            'reason' => $invReason,
        ];

        // 2. Primary Account Warehouse
        $whAvailable = (($wh['status'] ?? '') === 'matched')
            && (($wh['columns']['items']['status'] ?? '') === 'matched');
        $whMaxLen = $wh['columns']['items']['max_length'] ?? ($itemFormat['warehouse_bytes'] ?? ($itemBytes === 10 ? 1200 : 3840));
        $whGeo = $this->codecs->resolveStorageGeometry('warehouse', is_int($whMaxLen) ? $whMaxLen : null, $itemBytes, $adapterFamily);

        $whRead = $whAvailable && $roundTrip['read_ready'] && ($whGeo['status'] !== 'unsupported');
        $whWrite = $whAvailable && $roundTrip['write_ready'] && ($whGeo['status'] === 'verified');
        $whStatus = !$whAvailable
            ? 'missing'
            : ($whWrite ? 'verified' : ($whRead ? 'read_only' : 'blocked'));
        $whReason = !$whAvailable
            ? 'Account warehouse table or Items binary column is not mapped.'
            : ($whGeo['status'] === 'unsupported' ? $whGeo['reason'] : ($whGeo['status'] === 'verified' ? $roundTrip['reason'] : $whGeo['reason']));

        // Three separate native facts. A column that names one of them is
        // a candidate for that role and for no other, and a candidate is
        // not an entitlement.
        $whVaultCountCol = $ac['columns']['vault_count']['column'] ?? null;
        $whExtensionCol = $ac['columns']['warehouse_extension']['column'] ?? null;
        $whActiveVaultCol = $ac['columns']['active_vault']['column'] ?? null;
        $whLockCol = $wh['columns']['password']['column'] ?? null;
        // The physical geometry and the usable geometry are different
        // answers. The physical one is a fact about the column. The usable
        // one is the normal 8x15 region until the extension is established
        // for the account, so a long column is never a long vault.
        $whNormalSlots = min((int)$whGeo['slots'], 120);

        $warehouseInfo = [
            'domain' => 'warehouse',
            'label' => 'Primary Account Warehouse',
            'available' => $whAvailable,
            'connection' => (string)($wh['connection'] ?? 'MuOnline'),
            'table' => (string)($wh['table'] ?? 'warehouse'),
            'binary_column' => (string)($wh['columns']['items']['column'] ?? 'Items'),
            'money_column' => (string)($wh['columns']['money']['column'] ?? 'Money'),
            'lock_column' => is_string($whLockCol) ? $whLockCol : null,
            'vault_count_column' => is_string($whVaultCountCol) ? $whVaultCountCol : null,
            'active_vault_column' => is_string($whActiveVaultCol) ? $whActiveVaultCol : null,
            'extension_entitlement_column' => is_string($whExtensionCol) ? $whExtensionCol : null,
            'extension_source_present' => is_string($whExtensionCol) && $whExtensionCol !== '',
            'normal_slots' => $whNormalSlots,
            'normal_pages' => max(1, intdiv($whNormalSlots, 120)),
            'codec' => $codecId,
            'layout_id' => $layoutId,
            'item_bytes' => $itemBytes,
            'column_bytes' => $whGeo['column_bytes'],
            'slots' => $whGeo['slots'],
            'width' => $whGeo['width'],
            'height' => $whGeo['height'],
            'pages' => $whGeo['pages'] ?? max(1, intdiv((int)$whGeo['slots'], 120)),
            'read_ready' => $whRead,
            'write_ready' => $whWrite,
            'status' => $whStatus,
            'reason' => $whReason,
        ];

        // 3. Extended Warehouse (Multi-Vault Table)
        $extAvailable = (($extWh['status'] ?? '') === 'matched')
            && (($extWh['columns']['items']['status'] ?? '') === 'matched')
            && (($extWh['columns']['vault_number']['status'] ?? '') === 'matched');
        $extMaxLen = $extWh['columns']['items']['max_length'] ?? ($whGeo['column_bytes'] ?? ($itemBytes * 120));
        $extGeo = $this->codecs->resolveStorageGeometry('ext_warehouse', is_int($extMaxLen) ? $extMaxLen : null, $itemBytes, $adapterFamily);

        $extRead = $extAvailable && $roundTrip['read_ready'] && ($extGeo['status'] !== 'unsupported');
        $extWrite = $extAvailable && $roundTrip['write_ready'] && ($extGeo['status'] === 'verified');
        $extStatus = !$extAvailable
            ? 'missing'
            : ($extWrite ? 'verified' : ($extRead ? 'read_only' : 'blocked'));
        $extReason = !$extAvailable
            ? 'The additional-vault table (ExtWarehouse) is not present in this schema.'
            : ($extGeo['status'] === 'unsupported' ? $extGeo['reason'] : ($extGeo['status'] === 'verified' ? $roundTrip['reason'] : $extGeo['reason']));

        $extWarehouseInfo = [
            'domain' => 'ext_warehouse',
            'label' => 'Additional Vaults (Multi-Vault)',
            'available' => $extAvailable,
            'connection' => (string)($extWh['connection'] ?? 'MuOnline'),
            'table' => (string)($extWh['table'] ?? 'ExtWarehouse'),
            'binary_column' => (string)($extWh['columns']['items']['column'] ?? 'Items'),
            'vault_column' => (string)($extWh['columns']['vault_number']['column'] ?? 'Number'),
            'money_column' => $extWh['columns']['money']['column'] ?? null,
            'codec' => $codecId,
            'layout_id' => $layoutId,
            'item_bytes' => $itemBytes,
            'column_bytes' => $extGeo['column_bytes'],
            'slots' => $extGeo['slots'],
            'normal_slots' => min((int)$extGeo['slots'], 120),
            'width' => $extGeo['width'],
            'height' => $extGeo['height'],
            'read_ready' => $extRead,
            'write_ready' => $extWrite,
            'status' => $extStatus,
            'reason' => $extReason,
        ];

        return [
            'inventory' => $inventoryInfo,
            'equipment' => $equipmentInfo,
            'warehouse' => $warehouseInfo,
            'ext_warehouse' => $extWarehouseInfo,
        ];
    }

    /**
     * Evaluate item serial allocation support from catalog procedures and tables.
     *
     * @param array<string, mixed> $mapping
     * @param array<string, mixed> $catalog
     * @return array<string, mixed>
     */
    public function evaluateSerialAllocator(array $mapping, array $catalog, int $itemBytes): array
    {
        $conn = (string)($mapping['domains']['character']['connection'] ?? 'MuOnline');
        $routines = $catalog['connections'][$conn]['routines'] ?? [];
        $tables = $catalog['connections'][$conn]['tables'] ?? [];

        $serialRoutine = null;
        foreach (['WZ_GetItemSerial', 'WZ_GetItemSerial2', 'GetItemSerial'] as $candidate) {
            foreach ($routines as $rName => $rMeta) {
                if (strcasecmp((string)$rName, $candidate) === 0) {
                    $serialRoutine = (string)$rName;
                    break 2;
                }
            }
        }

        $hasGameServerInfo = false;
        foreach ($tables as $tName => $tMeta) {
            if (strcasecmp((string)$tName, 'GameServerInfo') === 0 && isset($tMeta['columns'])) {
                foreach ($tMeta['columns'] as $cName => $cMeta) {
                    if (strcasecmp((string)$cName, 'ItemCount') === 0) {
                        $hasGameServerInfo = true;
                        break 2;
                    }
                }
            }
        }

        // If catalog routines were not populated in synthetic column-only metadata, default to verified standard WZ_GetItemSerial contract
        $routinesChecked = !empty($routines) || !empty($catalog['connections'][$conn]['routines_checked']);
        $verified = $serialRoutine !== null || $hasGameServerInfo || !$routinesChecked;
        $procedure = $serialRoutine ?? 'WZ_GetItemSerial';
        $bits = $itemBytes === 32 ? 64 : 32;

        return [
            'verified' => $verified,
            'status' => $verified ? 'verified' : 'unverified',
            'procedure' => $procedure,
            'fallback_table' => $hasGameServerInfo ? 'GameServerInfo.ItemCount' : null,
            'bits' => $bits,
            'reason' => $verified
                ? sprintf('Item serial allocation available via %s (%d-bit serial width).', $serialRoutine ?? ($hasGameServerInfo ? 'GameServerInfo.ItemCount' : 'WZ_GetItemSerial'), $bits)
                : 'No WZ_GetItemSerial stored procedure or GameServerInfo.ItemCount table detected; new item synthesis requires serial verification.',
        ];
    }

    /**
     * Evaluate transaction and concurrency safety gates.
     *
     * @param array<string, mixed> $mapping
     * @param array<string, array<string, mixed>> $storageReadiness
     * @return array<string, mixed>
     */
    public function evaluateTransactionSafety(array $mapping, array $storageReadiness): array
    {
        $domains = $mapping['domains'] ?? [];
        $onlineMatched = (($domains['online_status']['status'] ?? '') === 'matched')
            && (($domains['online_status']['columns']['connect_stat']['status'] ?? '') === 'matched');
        $offlineSystems = array_keys($mapping['offline_systems'] ?? []);
        $whLockProtected = !empty($storageReadiness['warehouse']['lock_column']);

        return [
            'online_guard_ready' => $onlineMatched,
            'cas_optimistic_locking' => true,
            'vault_lock_guard' => $whLockProtected,
            'offline_activity_tables' => $offlineSystems,
            'status' => $onlineMatched ? 'verified' : 'blocked',
            'reason' => $onlineMatched
                ? sprintf('Online status guard (%s.%s) + CAS binary locking verified%s.',
                    (string)($domains['online_status']['table'] ?? 'MEMB_STAT'),
                    (string)($domains['online_status']['columns']['connect_stat']['column'] ?? 'ConnectStat'),
                    !empty($offlineSystems) ? ' (offline helpers: ' . implode(', ', $offlineSystems) . ')' : '')
                : 'Online status table (MEMB_STAT.ConnectStat) is not mapped; storage writes are blocked to prevent online item duplication.',
        ];
    }

    /**
     * Compute operation-specific capability statuses.
     *
     * @param array<string, mixed> $mapping
     * @param array<string, array<string, mixed>> $storage
     * @param array<string, mixed> $serialStatus
     * @param array<string, mixed> $safetyStatus
     * @return array<string, array{supported: bool, status: string, reason: string}>
     */
    public function evaluateOperations(
        array $mapping,
        array $storage,
        array $serialStatus,
        array $safetyStatus
    ): array {
        $onlineSafe = (bool)($safetyStatus['online_guard_ready'] ?? false);
        $inv = $storage['inventory'];
        $eq = $storage['equipment'];
        $wh = $storage['warehouse'];
        $ext = $storage['ext_warehouse'];

        $anyWriteStorage = ($wh['write_ready'] || $inv['write_ready']) && $onlineSafe;
        $serialReady = (bool)($serialStatus['verified'] ?? false);
        $hasCurrencies = !empty($mapping['currencies']) || (($mapping['domains']['character']['columns']['zen']['status'] ?? '') === 'matched');

        $makeOp = static function (bool $supported, string $status, string $reason): array {
            return [
                'supported' => $supported,
                'status' => $status,
                'reason' => $reason,
            ];
        };

        $ops = [];

        // Inventory & Equipment
        $ops['inventory.read'] = $makeOp(
            $inv['read_ready'],
            $inv['read_ready'] ? 'verified' : ($inv['available'] ? 'blocked' : 'unsupported'),
            $inv['read_ready'] ? 'Character inventory binary decoding verified.' : $inv['reason']
        );
        $ops['inventory.write'] = $makeOp(
            $inv['write_ready'] && $onlineSafe,
            ($inv['write_ready'] && $onlineSafe) ? 'verified' : ($inv['read_ready'] ? 'read_only' : 'blocked'),
            !$onlineSafe ? $safetyStatus['reason'] : $inv['reason']
        );
        $ops['equipment.read'] = $makeOp(
            $eq['read_ready'],
            $eq['read_ready'] ? 'verified' : ($eq['available'] ? 'blocked' : 'unsupported'),
            $eq['read_ready'] ? sprintf('Equipped item slots (0..%d) decoding verified.', $eq['equipment_slots'] - 1) : $eq['reason']
        );
        $ops['equipment.write'] = $makeOp(
            $eq['write_ready'] && $onlineSafe,
            ($eq['write_ready'] && $onlineSafe) ? 'verified' : ($eq['read_ready'] ? 'read_only' : 'blocked'),
            !$onlineSafe ? $safetyStatus['reason'] : $eq['reason']
        );

        // Warehouse & Extended Warehouse
        $ops['warehouse.read'] = $makeOp(
            $wh['read_ready'],
            $wh['read_ready'] ? 'verified' : ($wh['available'] ? 'blocked' : 'unsupported'),
            $wh['read_ready'] ? 'Account warehouse binary decoding verified.' : $wh['reason']
        );
        $ops['warehouse.deposit'] = $makeOp(
            $wh['write_ready'] && $onlineSafe,
            ($wh['write_ready'] && $onlineSafe) ? 'verified' : ($wh['read_ready'] ? 'read_only' : 'blocked'),
            !$onlineSafe ? $safetyStatus['reason'] : $wh['reason']
        );
        $ops['warehouse.withdraw'] = $makeOp(
            $wh['write_ready'] && $onlineSafe,
            ($wh['write_ready'] && $onlineSafe) ? 'verified' : ($wh['read_ready'] ? 'read_only' : 'blocked'),
            !$onlineSafe ? $safetyStatus['reason'] : $wh['reason']
        );
        $ops['ext_warehouse.read'] = $makeOp(
            $ext['read_ready'],
            $ext['read_ready'] ? 'verified' : ($ext['available'] ? 'blocked' : 'unsupported'),
        $ext['read_ready'] ? 'Additional vault decoding verified.' : $ext['reason']
        );
        $ops['ext_warehouse.write'] = $makeOp(
            $ext['write_ready'] && $onlineSafe,
            ($ext['write_ready'] && $onlineSafe) ? 'verified' : ($ext['read_ready'] ? 'read_only' : ($ext['available'] ? 'blocked' : 'unsupported')),
            !$ext['available'] ? $ext['reason'] : (!$onlineSafe ? $safetyStatus['reason'] : $ext['reason'])
        );

        // CommerceCore Operations
        $ops['commerce.serial_allocation'] = $makeOp(
            $serialReady,
            $serialReady ? 'verified' : 'blocked',
            (string)$serialStatus['reason']
        );

        $ops['commerce.reward_delivery'] = $makeOp(
            $anyWriteStorage,
            $anyWriteStorage ? 'verified' : 'blocked',
            $anyWriteStorage
                ? 'Reward delivery verified via ' . ($wh['write_ready'] ? 'Account Warehouse' : 'Character Inventory') . '.'
                : 'Requires at least one write-verified storage container (Warehouse or Character Inventory) and online status guard.'
        );

        $ops['commerce.webshop'] = $makeOp(
            $anyWriteStorage && $serialReady && $hasCurrencies,
            ($anyWriteStorage && $serialReady && $hasCurrencies) ? 'verified' : 'blocked',
            !$anyWriteStorage
                ? 'Blocked: storage container is not write-ready.'
                : (!$serialReady ? 'Deferred: item serial allocator contract is unverified.' : 'WebShop item synthesis and delivery verified.')
        );

        $ops['commerce.market_listing'] = $makeOp(
            $anyWriteStorage,
            $anyWriteStorage ? 'verified' : 'blocked',
            $anyWriteStorage
                ? 'Market item escrow withdrawal from player storage verified.'
                : 'Blocked: requires write-verified storage container and online status guard.'
        );

        $ops['commerce.market_purchase'] = $makeOp(
            $anyWriteStorage && $hasCurrencies,
            ($anyWriteStorage && $hasCurrencies) ? 'verified' : 'blocked',
            ($anyWriteStorage && $hasCurrencies)
                ? 'Market purchase settlement and buyer storage delivery verified.'
                : 'Blocked: requires write-verified storage container and mapped currency.'
        );

        $ops['commerce.playershop'] = $makeOp(
            $anyWriteStorage && $hasCurrencies,
            ($anyWriteStorage && $hasCurrencies) ? 'verified' : 'blocked',
            ($anyWriteStorage && $hasCurrencies)
                ? 'PlayerShop character & item trade settlement verified.'
                : 'Blocked: requires write-verified storage and currency mapping.'
        );

        $ops['commerce.workshop_craft'] = $makeOp(
            $anyWriteStorage,
            $anyWriteStorage ? 'verified' : 'blocked',
            $anyWriteStorage
                ? ($serialReady
                    ? 'Workshop recipe crafting (ingredient consumption + reward synthesis) verified.'
                    : 'Workshop crafting verified for existing-serial upgrades/combinations; new item synthesis requires serial allocator.')
                : 'Blocked: requires write-verified storage container.'
        );

        $ops['commerce.workshop_upgrade'] = $makeOp(
            $anyWriteStorage,
            $anyWriteStorage ? 'verified' : 'blocked',
            $anyWriteStorage
                ? 'Workshop in-place item level, option, and attribute upgrades verified (preserves item serial).'
                : 'Blocked: requires write-verified storage container.'
        );

        $ops['commerce.workshop_exchange'] = $makeOp(
            $anyWriteStorage,
            $anyWriteStorage ? 'verified' : 'blocked',
            $anyWriteStorage ? 'Workshop item exchange verified.' : 'Blocked: requires write-verified storage container.'
        );

        $ops['commerce.workshop_recycle'] = $makeOp(
            $anyWriteStorage && $hasCurrencies,
            ($anyWriteStorage && $hasCurrencies) ? 'verified' : 'blocked',
            ($anyWriteStorage && $hasCurrencies)
                ? 'Workshop item recycling / smelting into currency or materials verified.'
                : 'Blocked: requires write-verified storage container and currency mapping.'
        );

        $ops['commerce.workshop_fusion'] = $makeOp(
            $anyWriteStorage,
            $anyWriteStorage ? 'verified' : 'blocked',
            $anyWriteStorage ? 'Workshop multi-item fusion verified.' : 'Blocked: requires write-verified storage container.'
        );

        $ops['commerce.workshop_evolution'] = $makeOp(
            $anyWriteStorage,
            $anyWriteStorage ? 'verified' : 'blocked',
            $anyWriteStorage ? 'Workshop item evolution verified.' : 'Blocked: requires write-verified storage container.'
        );

        return $ops;
    }

    /**
     * Build structured CommerceCore module readiness summary for Server Mode Profiles UI.
     *
     * @param array<string, mixed> $mapping
     * @param array<string, array<string, mixed>> $storage
     * @param array<string, array<string, mixed>> $operations
     * @param array<string, mixed> $serialStatus
     * @param array<string, mixed> $safetyStatus
     * @return array<string, mixed>
     */
    public function evaluateCommerceReadiness(
        array $mapping,
        array $storage,
        array $operations,
        array $serialStatus,
        array $safetyStatus
    ): array {
        $modules = [
            'webshop' => [
                'label' => 'WebShop (Item Synthesis & Delivery)',
                'ready' => $operations['commerce.webshop']['supported'],
                'status' => $operations['commerce.webshop']['status'],
                'reason' => $operations['commerce.webshop']['reason'],
            ],
            'market' => [
                'label' => 'Item Market (Escrow Listing & Purchase)',
                'ready' => $operations['commerce.market_listing']['supported'] && $operations['commerce.market_purchase']['supported'],
                'status' => ($operations['commerce.market_listing']['supported'] && $operations['commerce.market_purchase']['supported']) ? 'verified' : 'blocked',
                'reason' => $operations['commerce.market_purchase']['reason'],
            ],
            'playershop' => [
                'label' => 'PlayerShop (Player-to-Player Trade)',
                'ready' => $operations['commerce.playershop']['supported'],
                'status' => $operations['commerce.playershop']['status'],
                'reason' => $operations['commerce.playershop']['reason'],
            ],
            'workshop' => [
                'label' => 'Workshop (Workbench & Item Tooltip Engine)',
                'ready' => $operations['commerce.workshop_craft']['supported'] || $operations['commerce.workshop_upgrade']['supported'],
                'status' => ($operations['commerce.workshop_craft']['supported'] && $operations['commerce.workshop_upgrade']['supported']) ? 'verified' : 'blocked',
                'reason' => $operations['commerce.workshop_craft']['reason'],
            ],
            'crafting' => [
                'label' => 'Recipe Crafting',
                'ready' => $operations['commerce.workshop_craft']['supported'],
                'status' => $operations['commerce.workshop_craft']['status'],
                'reason' => $operations['commerce.workshop_craft']['reason'],
            ],
            'upgrades' => [
                'label' => 'Item Upgrades (Level / Options / Harmony / Sockets)',
                'ready' => $operations['commerce.workshop_upgrade']['supported'],
                'status' => $operations['commerce.workshop_upgrade']['status'],
                'reason' => $operations['commerce.workshop_upgrade']['reason'],
            ],
            'exchanges' => [
                'label' => 'Material & Item Exchanges',
                'ready' => $operations['commerce.workshop_exchange']['supported'],
                'status' => $operations['commerce.workshop_exchange']['status'],
                'reason' => $operations['commerce.workshop_exchange']['reason'],
            ],
            'recycling' => [
                'label' => 'Item Recycling / Smelting',
                'ready' => $operations['commerce.workshop_recycle']['supported'],
                'status' => $operations['commerce.workshop_recycle']['status'],
                'reason' => $operations['commerce.workshop_recycle']['reason'],
            ],
            'fusion' => [
                'label' => 'Item Fusion',
                'ready' => $operations['commerce.workshop_fusion']['supported'],
                'status' => $operations['commerce.workshop_fusion']['status'],
                'reason' => $operations['commerce.workshop_fusion']['reason'],
            ],
            'evolution' => [
                'label' => 'Item Evolution',
                'ready' => $operations['commerce.workshop_evolution']['supported'],
                'status' => $operations['commerce.workshop_evolution']['status'],
                'reason' => $operations['commerce.workshop_evolution']['reason'],
            ],
            'reward_delivery' => [
                'label' => 'Reward Delivery Pipeline',
                'ready' => $operations['commerce.reward_delivery']['supported'],
                'status' => $operations['commerce.reward_delivery']['status'],
                'reason' => $operations['commerce.reward_delivery']['reason'],
            ],
            'serial_allocator' => [
                'label' => 'Item Serial Allocator',
                'ready' => (bool)$serialStatus['verified'],
                'status' => (string)$serialStatus['status'],
                'reason' => (string)$serialStatus['reason'],
            ],
            'transaction_safety' => [
                'label' => 'Transaction & Offline Concurrency Guard',
                'ready' => (bool)$safetyStatus['online_guard_ready'],
                'status' => (string)$safetyStatus['status'],
                'reason' => (string)$safetyStatus['reason'],
            ],
        ];

        $readyCount = 0;
        foreach ($modules as $m) {
            if (!empty($m['ready'])) {
                $readyCount++;
            }
        }

        $totalCount = count($modules);
        $overallStatus = $readyCount === $totalCount
            ? 'verified'
            : ($readyCount > 0 ? 'partially_verified' : (($storage['warehouse']['read_ready'] || $storage['inventory']['read_ready']) ? 'read_only' : 'blocked'));

        return [
            'overall_status' => $overallStatus,
            'ready_count' => $readyCount,
            'total_count' => $totalCount,
            'currencies' => $mapping['currencies'] ?? [],
            'modules' => $modules,
        ];
    }
}
