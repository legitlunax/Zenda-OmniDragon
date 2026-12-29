<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce\Diagnostics;

use WebEngine\Backend\Database\Universal\Commerce\Presets;
use WebEngine\Backend\Database\Universal\Commerce\SqlIdentifier;
use WebEngine\Backend\Commerce\Config\Settings;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;

/**
 * Inspects live MSSQL catalog metadata and active CMS Server Mode hints to
 * automatically detect the emulator profile, binary item format, slot dimensions,
 * native table/column mappings, serial procedure, offline activity tables, and currencies.
 */
final class SchemaAutoDetector
{
    private SqlConnectionInterface $connection;
    private array $serialContracts;
    private array $mappingHints = [];

    public function __construct(SqlConnectionInterface $connection, array $serialContracts = [])
    {
        $this->connection = $connection;
        $this->serialContracts = $serialContracts;
    }

    public function discoverDatabases(): array
    {
        $dbs = [];
        try {
            $rows = $this->connection->fetchAll("SELECT name FROM sys.databases WHERE name NOT IN ('master','tempdb','model','msdb') ORDER BY name ASC");
            foreach ($rows as $row) {
                if (!empty($row['name']) && is_string($row['name'])) {
                    $name = trim($row['name']);
                    if ($name !== '' && !in_array(strtolower($name), ['master','tempdb','model','msdb'], true)) {
                        $dbs[] = $name;
                    }
                }
            }
        } catch (\Throwable $e) {}

        if (empty($dbs)) {
            $dbs = ['MuOnline'];
        }
        return array_values(array_unique($dbs));
    }

    /**
     * Run non-destructive schema auto-detection and return a complete candidate
     * settings payload alongside a human-readable discovery summary and compatibility report.
     */
    public function detect(array $currentSettings = [], array $cmsLegacyConfig = []): array
    {
        $current = array_replace(Settings::defaults(), $currentSettings);
        $this->mappingHints = $current['mappings'];
        $gameDb = (string)($currentSettings['game_database'] ?? $cmsLegacyConfig['SQL_DB_NAME'] ?? '');
        if ($gameDb === '' || $gameDb === 'MuOnline') {
            try {
                $sess = $this->connection->fetchOne('SELECT DB_NAME() AS current_db');
                $sessDb = (string)($sess['current_db'] ?? '');
                if ($sessDb !== '' && !in_array(strtolower($sessDb), ['master','tempdb','model','msdb'], true)) {
                    $gameDb = $sessDb;
                }
            } catch (\Throwable $ignored) {}
        }
        if ($gameDb === '') {
            $gameDb = 'MuOnline';
        }
        $accountDb = !empty($cmsLegacyConfig['SQL_USE_2_DB'])
            ? (string)($cmsLegacyConfig['SQL_DB_2_NAME'] ?? $gameDb)
            : (string)($currentSettings['account_database'] ?? $gameDb);
        $serverFiles = strtolower(trim((string)($cmsLegacyConfig['server_files'] ?? '')));

        $facts = $this->collectCatalogFacts($gameDb, $accountDb);
        if ($gameDb === 'MuOnline' && empty($facts['game']['columns'])) {
            foreach ($this->discoverDatabases() as $candidateDb) {
                if (strcasecmp($candidateDb, 'MuOnline') === 0) continue;
                $candidateFacts = $this->collectCatalogFacts($candidateDb, $candidateDb);
                if (!empty($candidateFacts['game']['columns'])) {
                    $gameDb = $candidateDb;
                    if ($accountDb === 'MuOnline') {
                        $accountDb = $candidateDb;
                    }
                    $facts = $candidateFacts;
                    break;
                }
            }
        }
        $summary = [];
        $summary[] = sprintf('Inspected game database: [%s], account database: [%s].', $gameDb, $accountDb);

        $universalReport = $this->runUniversalSemantics($facts);
        $uDomains = $universalReport['mapping']['domains'] ?? [];

        // 1. Locate Character and Warehouse tables first so binary column widths inform profile detection
        $charTableCandidates = $this->definedOr('character_table', ['Character']);
        if (!empty($uDomains['character']['table'])) {
            $charTableCandidates[] = (string)$uDomains['character']['table'];
        }
        $whTableCandidates = ['warehouse', 'Warehouse', 'T_Warehouse'];
        if (!empty($uDomains['warehouse']['table'])) {
            $whTableCandidates[] = (string)$uDomains['warehouse']['table'];
        }
        $charTableInfo = $this->findMappedTable($facts, 'character', ['game'], array_values(array_unique($charTableCandidates)));
        $whTableInfo = $this->findMappedTable($facts, 'warehouse', ['game'], array_values(array_unique($whTableCandidates)));

        $charBinaryCol = $charTableInfo
            ? $this->findColumn($charTableInfo['columns'], $this->columnCandidates('character', 'binary', $this->definedOr('character_inv', ['Inventory', 'Items'])))
            : null;
        $whBinaryCol = $whTableInfo
            ? $this->findColumn($whTableInfo['columns'], $this->columnCandidates('warehouse', 'binary', ['Items', 'WarehouseItems', 'Inventory']))
            : null;

        // The declared column size is a capacity; a MSSQL varbinary never pads. The
        // stored length is the truth about the active item area, so it is sampled
        // when the table holds rows. Only the length is read, never blob content.
        $invCapacity = (int)($charBinaryCol['max_length'] ?? 0);
        $whCapacity = (int)($whBinaryCol['max_length'] ?? 0);
        $invBytes = $this->sampleStoredLength($gameDb, $charTableInfo, $charBinaryCol) ?: $invCapacity;
        $whBytes = $this->sampleStoredLength($gameDb, $whTableInfo, $whBinaryCol) ?: $whCapacity;
        if ($invBytes !== $invCapacity) {
            $summary[] = sprintf('Character storage column capacity is %d bytes; stored rows use %d bytes.', $invCapacity, $invBytes);
        }
        if ($whBytes !== $whCapacity) {
            $summary[] = sprintf('Warehouse storage column capacity is %d bytes; stored rows use %d bytes.', $whCapacity, $whBytes);
        }

        // 2. Detect Profile, Item Byte Width, and Codec
        $sampled = $invBytes !== $invCapacity || $whBytes !== $whCapacity;
        [$profile, $itemBytes, $codec] = $this->detectFormat($invBytes, $whBytes, $serverFiles, (string)($current['profile'] ?? 'kayito97k'), $facts, $gameDb, $sampled);
        // An explicit custom format is a deployment hint, not something blob size can disprove.
        if ($current['profile'] === 'custom') {
            $profile = 'custom';
            $itemBytes = $current['item_bytes'];
            $codec = $current['codec'];
        }
        $preset = Presets::defaults($profile);
        $summary[] = sprintf(
            'Detected %s profile (%d-byte item format, codec %s).',
            Presets::profiles()[$profile] ?? $profile,
            $itemBytes,
            $codec
        );

        // 3. Build Table & Column Mappings
        $mappings = $preset['mappings'];

        // 3a. Account table (MEMB_INFO)
        $accCandidates = $this->definedOr('account_table', ['MEMB_INFO', 'Account']);
        if (!empty($uDomains['account']['table'])) {
            $accCandidates[] = (string)$uDomains['account']['table'];
        }
        $accTableInfo = $this->findMappedTable($facts, 'account', ['account', 'game'], array_values(array_unique($accCandidates)));
        if ($accTableInfo) {
            $cols = $accTableInfo['columns'];
            $mappings['account']['database'] = $accTableInfo['logical'];
            $mappings['account']['schema'] = $accTableInfo['schema'];
            $mappings['account']['table'] = $accTableInfo['table'];
            $mappings['account']['key'] = $this->findColumnName($cols, $this->definedOr('account_key', ['memb___id', 'AccountID', 'account']), $mappings['account']['key']);
            $mappings['account']['blocked'] = $this->findColumnName($cols, $this->definedOr('account_blocked', ['bloc_code', 'Blocked', 'ctl1_code']), $mappings['account']['blocked']);
            $mappings['account']['personal_id'] = $this->findOptionalColumnName($cols, $this->definedOr('account_personal_id', ['sno__numb', 'PersonalCode', 'pers_id']));
            $summary[] = sprintf(
                'Account table mapped to %s.%s (%s, block flag: %s).',
                $mappings['account']['schema'],
                $mappings['account']['table'],
                $mappings['account']['key'],
                $mappings['account']['blocked']
            );
        }

        // 3b. Online status table (MEMB_STAT)
        $statCandidates = $this->definedOr('status_table', ['MEMB_STAT', 'MEMB_STATISTIC', 'memb_stat']);
        if (!empty($uDomains['online_status']['table'])) {
            $statCandidates[] = (string)$uDomains['online_status']['table'];
        }
        $statTableInfo = $this->findMappedTable($facts, 'status', ['account', 'game'], array_values(array_unique($statCandidates)));
        if ($statTableInfo) {
            $cols = $statTableInfo['columns'];
            $mappings['status']['database'] = $statTableInfo['logical'];
            $mappings['status']['schema'] = $statTableInfo['schema'];
            $mappings['status']['table'] = $statTableInfo['table'];
            $mappings['status']['key'] = $this->findColumnName($cols, $this->definedOr('status_key', ['memb___id', 'AccountID', 'Account', 'memb_guid']), $mappings['status']['key']);
            $mappings['status']['online'] = $this->findColumnName($cols, $this->definedOr('status_online', ['ConnectStat', 'Online', 'Status']), $mappings['status']['online']);
            $mappings['status']['disconnected_at'] = $this->findColumnName($cols, ['DisConnectTM', 'DisconnectTM', 'DisconnectDate', 'LogOutTM'], $mappings['status']['disconnected_at']);
            $summary[] = sprintf(
                'Online status mapped to %s.%s (%s, timestamp: %s).',
                $mappings['status']['schema'],
                $mappings['status']['table'],
                $mappings['status']['online'],
                $mappings['status']['disconnected_at']
            );
        }

        // 3c. Character table (Character)
        if ($charTableInfo) {
            $cols = $charTableInfo['columns'];
            $mappings['character']['database'] = $charTableInfo['logical'];
            $mappings['character']['schema'] = $charTableInfo['schema'];
            $mappings['character']['table'] = $charTableInfo['table'];
            $mappings['character']['key'] = $this->findColumnName($cols, $this->definedOr('character_key', ['Name']), $mappings['character']['key']);
            $mappings['character']['owner'] = $this->findColumnName($cols, $this->definedOr('character_owner', ['AccountID']), $mappings['character']['owner']);
            $mappings['character']['class'] = $this->findColumnName($cols, $this->definedOr('character_class', ['Class']), $mappings['character']['class']);
            $mappings['character']['level'] = $this->findColumnName($cols, $this->definedOr('character_level', ['cLevel', 'Level']), $mappings['character']['level']);
            $mappings['character']['reset'] = $this->findOptionalColumnName($cols, $this->definedOr('character_reset', ['ResetCount', 'Resets', 'Reset']));
            $mappings['character']['grand_reset'] = $this->findOptionalColumnName($cols, $this->definedOr('character_grand_reset', ['GrandResetCount', 'MasterResetCount', 'GrandResets', 'MasterResets', 'mLevel']));
            $mappings['character']['binary'] = $charBinaryCol ? $charBinaryCol['column_name'] : $mappings['character']['binary'];
            $mappings['character']['money'] = $this->findColumnName($cols, $this->definedOr('character_money', ['Money', 'Zen']), $mappings['character']['money']);
            $mappings['character']['blocked'] = $this->findColumnName($cols, $this->definedOr('character_blocked', ['CtlCode', 'Blocked']), $mappings['character']['blocked']);

            if ($invBytes > 0 && $invBytes % $itemBytes === 0) {
                $charSlots = intdiv($invBytes, $itemBytes);
                if ($charSlots === 118) {
                    $mappings['character']['slots'] = 118;
                    $mappings['character']['width'] = 8;
                    $mappings['character']['offset'] = 22;
                    $mappings['character']['height'] = 12;
                } elseif ($charSlots >= 12) {
                    // Twelve equipment cells precede the 8-wide bag grid. A vendor
                    // container may keep trailing reserved cells (the Season 21
                    // inventory keeps three), and those are preserved untouched.
                    $offset = 12;
                    $height = max(1, intdiv($charSlots - $offset, 8));
                    $mappings['character']['slots'] = $charSlots;
                    $mappings['character']['width'] = 8;
                    $mappings['character']['offset'] = $offset;
                    $mappings['character']['height'] = $height;
                }
            }
            $reserved = (int)$mappings['character']['slots'] - ((int)$mappings['character']['offset'] + (int)$mappings['character']['width'] * (int)$mappings['character']['height']);
            $summary[] = sprintf(
                'Character storage mapped to %s.%s.%s (%d bytes = %d slots, 8x%d grid + %d equip%s).',
                $mappings['character']['schema'],
                $mappings['character']['table'],
                $mappings['character']['binary'],
                $invBytes ?: ($mappings['character']['slots'] * $itemBytes),
                $mappings['character']['slots'],
                $mappings['character']['height'],
                $mappings['character']['offset'],
                $reserved > 0 ? sprintf(' + %d reserved', $reserved) : ''
            );
        }

        // 3d. Warehouse table (warehouse)
        if ($whTableInfo) {
            $cols = $whTableInfo['columns'];
            $mappings['warehouse']['database'] = $whTableInfo['logical'];
            $mappings['warehouse']['schema'] = $whTableInfo['schema'];
            $mappings['warehouse']['table'] = $whTableInfo['table'];
            $mappings['warehouse']['key'] = $this->findColumnName($cols, ['AccountID', 'memb___id'], $mappings['warehouse']['key']);
            $mappings['warehouse']['binary'] = $whBinaryCol ? $whBinaryCol['column_name'] : $mappings['warehouse']['binary'];
            $mappings['warehouse']['money'] = $this->findColumnName($cols, ['Money', 'Zen'], $mappings['warehouse']['money']);
            $mappings['warehouse']['password'] = $this->findOptionalColumnName($cols, ['pw', 'Pass', 'Password']);

            if ($whBytes > 0 && $whBytes % ($itemBytes * 8) === 0) {
                $whSlots = intdiv($whBytes, $itemBytes);
                $mappings['warehouse']['slots'] = $whSlots;
                $mappings['warehouse']['width'] = 8;
                $mappings['warehouse']['offset'] = 0;
                $mappings['warehouse']['height'] = max(1, intdiv($whSlots, 8));
                // The physical length of the column is a fact. The normal
                // region is how much of it a vault has without the
                // extension: one 8x15 area. A longer column is a container
                // that could hold the extension, not a vault that may use
                // it.
                $mappings['warehouse']['normal_slots'] = min($whSlots, 120);
            }
            $summary[] = sprintf(
                'Warehouse storage mapped to %s.%s.%s (%d bytes = %d slots, 8x%d grid).',
                $mappings['warehouse']['schema'],
                $mappings['warehouse']['table'],
                $mappings['warehouse']['binary'],
                $whBytes ?: ($mappings['warehouse']['slots'] * $itemBytes),
                $mappings['warehouse']['slots'],
                $mappings['warehouse']['height']
            );
        }

        // 3e. Extended Warehouse table (ExtWarehouse)
        $extTableInfo = $this->findMappedTable($facts, 'ext_warehouse', ['game'], ['ExtWarehouse', 'ExtendedWarehouse', 'warehouse_ex']);
        if ($extTableInfo) {
            $cols = $extTableInfo['columns'];
            $extBinary = $this->findColumn($cols, ['Items', 'WarehouseItems', 'Inventory']);
            $extCapacity = (int)($extBinary['max_length'] ?? 0);
            $extBytes = $this->sampleStoredLength($gameDb, $extTableInfo, $extBinary) ?: $extCapacity;
            $extKey = $this->findColumnName($cols, ['AccountID', 'memb___id'], 'AccountID');
            $extNum = $this->findColumnName($cols, ['Number', 'VaultNumber', 'VaultID'], 'Number');
            $extUnique = self::hasKey($extTableInfo['indexes'], [$extKey, $extNum]);

            $mappings['ext_warehouse']['database'] = $extTableInfo['logical'];
            $mappings['ext_warehouse']['schema'] = $extTableInfo['schema'];
            $mappings['ext_warehouse']['table'] = $extTableInfo['table'];
            $mappings['ext_warehouse']['key'] = $extKey;
            $mappings['ext_warehouse']['binary'] = $extBinary ? $extBinary['column_name'] : 'Items';
            $mappings['ext_warehouse']['money'] = $this->findColumnName($cols, ['Money', 'Zen'], 'Money');
            $mappings['ext_warehouse']['password'] = $this->findOptionalColumnName($cols, ['pw', 'Pass', 'Password']);
            $mappings['ext_warehouse']['number'] = $extNum;

            // The additional-vault table. Its geometry is a fact about the
            // column and is recorded as such. The feature itself stays
            // disabled: a byte count does not establish that a deployment
            // uses additional vaults, and detection never activates one.
            // This table is not the extension either: it holds separate
            // vault identities, each with its own blob.
            $extSlots = ($extBytes > 0 && $extBytes % $itemBytes === 0) ? intdiv($extBytes, $itemBytes) : 0;
            if ($extUnique && $extSlots > 0) {
                $mappings['ext_warehouse']['slots'] = $extSlots;
                $mappings['ext_warehouse']['width'] = 8;
                $mappings['ext_warehouse']['height'] = intdiv($extSlots, 8);
                $mappings['ext_warehouse']['offset'] = 0;
                $mappings['ext_warehouse']['normal_slots'] = min($extSlots, 120);
                $summary[] = sprintf('Additional vault table (%s.%s) mapped (%d slots per vault); the feature stays disabled until it is enabled.', $extTableInfo['schema'], $extTableInfo['table'], $extSlots);
            } else {
                $summary[] = sprintf('Additional vault table (%s.%s) kept unmapped (no composite unique key or mismatched byte width: %d bytes).', $extTableInfo['schema'], $extTableInfo['table'], $extBytes);
            }
            $mappings['ext_warehouse']['enabled'] = false;
        } else {
            $mappings['ext_warehouse']['enabled'] = false;
        }

        // 4. Serial Allocator & Disconnect Procedure Detection
        $serial = array_replace($preset['serial'], $current['serial']);
        $serial['bits'] = $itemBytes === 32 ? 64 : 32;
        $serialProcs = array_unique([$serial['schema'] . '.' . $serial['procedure'], 'dbo.WZ_GetItemSerial', 'dbo.WZ_GetItemSerial2', 'dbo.GetItemSerial']);
        $foundProc = $this->findProcedure($facts['game']['procedures'] ?? [], $serialProcs);
        if ($foundProc) {
            $serial['schema'] = $foundProc['schema_name'];
            $serial['procedure'] = $foundProc['procedure_name'];
            $def = (string)($foundProc['definition'] ?? '');
            if ($def !== '') {
                if (preg_match('/SELECT\s+@\w+\s+AS\s+\[?([A-Za-z_][A-Za-z0-9_]*)\]?/i', $def, $m)) {
                    $serial['column'] = $m[1];
                } elseif (preg_match('/SELECT\s+\[?([A-Za-z_][A-Za-z0-9_]*)\]?\s+FROM\s+\[?GameServerInfo\]?/i', $def, $m)) {
                    $serial['column'] = $m[1];
                }
                $summary[] = 'Serial procedure discovery does not authorize allocation; an exact reviewed deployment contract is required.';
            }
            $summary[] = sprintf('Serial allocator mapped to %s.%s (result column: %s, %d-bit).', $serial['schema'], $serial['procedure'], $serial['column'], $serial['bits']);
        }

        $disconnectProc = array_replace($preset['disconnect_procedure'], $current['disconnect_procedure']);
        foreach (['account', 'game'] as $logical) {
            $foundDisc = $this->findProcedure($facts[$logical]['procedures'] ?? [], [$disconnectProc['schema'] . '.' . $disconnectProc['procedure']]);
            if ($foundDisc) {
                $disconnectProc['schema'] = $foundDisc['schema_name'];
                $disconnectProc['procedure'] = $foundDisc['procedure_name'];
                break;
            }
            if (!$current['disconnect_procedure']) {
                $foundDefault = $this->findProcedure($facts[$logical]['procedures'] ?? [], ['dbo.WZ_DISCONNECT_MEMB']);
                if ($foundDefault) {
                    $disconnectProc = ['schema' => $foundDefault['schema_name'], 'procedure' => $foundDefault['procedure_name']];
                    break;
                }
            }
        }

        // 5. Offline Activity Tables Detection
        $offlineActivity = $current['offline_activity'];
        $candidateTables = ['CustomAttackOffline', 'CustomStoreOffline', 'CustomAttack', 'CustomStore', 'RestoreOffline', 'OffLevel', 'OffTrade', 'IGC_OffTrade', 'XTR_JewelStore'];
        foreach ($facts['game']['columns'] ?? [] as $qualified => $cols) {
            [$s, $tbl] = explode('.', $qualified, 2);
            if (preg_match('/^(?:customattack|customstore|restoreoffline|offlevel|offtrade|xtr_jewelstore)/i', $tbl) || (preg_match('/(?:attack|store|offline)/i', $tbl) && !preg_match('/(?:killlog|log|cashshop|webengine|zendaweb|reconnect)/i', $tbl))) {
                if (!in_array($tbl, $candidateTables, true)) {
                    $candidateTables[] = $tbl;
                }
            }
        }
        foreach ($candidateTables as $offTable) {
            $offInfo = $this->findTable($facts, ['game', 'account'], [$offTable]);
            if ($offInfo) {
                $cols = $offInfo['columns'];
                $keyCol = $this->findColumnName($cols, ['Name', 'AccountID', 'CharacterName', 'Account', 'memb___id'], '');
                if ($keyCol === '') {
                    continue;
                }
                $isAccount = in_array(strtolower($keyCol), ['accountid', 'account', 'memb___id'], true);
                $activeCol = $this->findOptionalColumnName($cols, ['Active', 'Status', 'OffPvP', 'AutoSave', 'State', 'Type']);
                if ($activeCol === null && !preg_match('/(?:offline|offtrade|offlevel)/i', $offInfo['table'])) {
                    continue;
                }
                $entry = [
                    'owner' => $isAccount ? 'account' : 'character',
                    'schema' => $offInfo['schema'],
                    'table' => $offInfo['table'],
                    'key' => $keyCol,
                ];
                if ($activeCol !== null) {
                    $entry['active_column'] = $activeCol;
                }
                $offlineActivity[] = $entry;
                $summary[] = sprintf('Offline activity table mapped: %s.%s (%s%s).', $offInfo['schema'], $offInfo['table'], $keyCol, $activeCol ? ', active: ' . $activeCol : '');
            }
        }

        // Explicit mappings always win, including missing columns: diagnostics must
        // report them rather than silently redirect an owner's configuration.
        foreach ($current['mappings'] as $kind => $mapping) {
            if (!isset($mappings[$kind]) || !is_array($mapping)) {
                continue;
            }
            // Preserve detected table and schema casing when names match case-insensitively
            if (isset($mapping['table'], $mappings[$kind]['table']) && strcasecmp($mapping['table'], $mappings[$kind]['table']) === 0) {
                $mapping['table'] = $mappings[$kind]['table'];
            }
            if (isset($mapping['schema'], $mappings[$kind]['schema']) && strcasecmp($mapping['schema'], $mappings[$kind]['schema']) === 0) {
                $mapping['schema'] = $mappings[$kind]['schema'];
            }
            // For column names, preserve detected column case if they match case-insensitively
            foreach ($mapping as $colKey => $colVal) {
                if (is_string($colVal) && isset($mappings[$kind][$colKey]) && is_string($mappings[$kind][$colKey]) && strcasecmp($colVal, $mappings[$kind][$colKey]) === 0) {
                    $mapping[$colKey] = $mappings[$kind][$colKey];
                }
            }
            // If the configured slot count does not match the actual binary column size detected in the database,
            // the old slot/grid dimensions are obsolete; keep the auto-detected dimensions.
            $actualBytes = $kind === 'character' ? $invBytes : ($kind === 'warehouse' ? $whBytes : ($kind === 'ext_warehouse' ? ($extBytes ?? 0) : 0));
            if ($actualBytes > 0 && isset($mapping['slots']) && ($mapping['slots'] * $itemBytes) !== $actualBytes) {
                unset($mapping['slots'], $mapping['width'], $mapping['height'], $mapping['offset'], $mapping['normal_slots']);
            }
            $mappings[$kind] = array_replace($mappings[$kind], $mapping);
        }
        $uniqueActivity = [];
        foreach ($offlineActivity as $mapping) {
            $key = strtolower(($mapping['schema'] ?? 'dbo') . '.' . ($mapping['table'] ?? ''));
            if (!isset($uniqueActivity[$key])) $uniqueActivity[$key] = $mapping;
        }
        $offlineActivity = array_values($uniqueActivity);

        // 6. Auto-Detect Compatible Currencies
        $currencies = $this->detectCurrencies($facts, $mappings, $current['currencies'] ?? [], $summary);

        // 7. Assemble a disabled candidate requiring fresh deployment verification.
        $candidate = [
            'profile' => $profile,
            'enabled' => false,
            // Discovery proposes mappings; it cannot certify a GameServer writer.
            'format_verified' => false,
            'format_evidence' => '',
            'item_bytes' => $itemBytes,
            'codec' => $codec,
            'disconnect_grace_seconds' => (int)($current['disconnect_grace_seconds'] ?? 60),
            'mappings' => $mappings,
            'currencies' => $currencies,
            'serial' => $serial,
            'disconnect_procedure' => $disconnectProc,
            'offline_activity' => $offlineActivity,
            'subsystems' => Settings::defaults()['subsystems'],
            'codec_layout' => $codec !== 'custom-32' ? [] : ($profile === 'mudevs'
                ? ['id' => 'mudevs-s21-32byte-v1']
                : ($profile === 'spkmobile' ? ['id' => 'muemu16-serial64-tailff-v1'] : ($current['codec_layout'] ?? []))),
            'game_database' => $gameDb,
            'account_database' => $accountDb,
        ];

        $validated = Settings::validate($candidate);
        $adapterSettings = $validated;
        $adapterSettings['game_database'] = $gameDb;
        $adapterSettings['account_database'] = $accountDb;

        $validator = new DatabaseCompatibilityValidator($this->connection, $this->serialContracts);
        $validation = $validator->validate($adapterSettings);

        return [
            'ok' => (bool)($validation['compatible'] ?? false),
            'draft' => true,
            'profile' => $profile,
            'profile_label' => Presets::profiles()[$profile] ?? $profile,
            'item_bytes' => $itemBytes,
            'codec' => $codec,
            'summary' => $summary,
            'currencies_count' => count($currencies),
            'game_database' => $gameDb,
            'account_database' => $accountDb,
            'settings' => $validated,
            'validation' => $validation,
            'universal_fingerprint' => $universalReport['fingerprint'] ?? '',
            'universal_capabilities' => $universalReport['capabilities'] ?? [],
        ];
    }

    /**
     * Bridge CommerceCore catalog facts into the Universal Database Discovery & Semantic Mapping Engine.
     *
     * @param array<string, mixed> $facts
     * @return array<string, mixed>
     */
    private function runUniversalSemantics(array $facts): array
    {
        try {
            $meta = ['MuOnline' => [], 'Me_MuOnline' => []];
            foreach (['game' => 'MuOnline', 'account' => 'Me_MuOnline'] as $logical => $connName) {
                foreach ($facts[$logical]['columns'] ?? [] as $qualified => $cols) {
                    $parts = explode('.', (string)$qualified, 2);
                    $tbl = $parts[1] ?? $parts[0];
                    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $tbl)) {
                        continue;
                    }
                    foreach ($cols as $colName => $info) {
                        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', (string)$colName)) {
                            continue;
                        }
                        $type = strtolower((string)($info['data_type'] ?? ''));
                        $maxLen = isset($info['max_length']) ? (int)$info['max_length'] : null;
                        if (in_array($type, ['nchar', 'nvarchar'], true) && $maxLen !== null && $maxLen > 0) {
                            $maxLen = intdiv($maxLen, 2);
                        }
                        $meta[$connName][] = [
                            'table_name' => $tbl,
                            'column_name' => (string)$colName,
                            'data_type' => $type,
                            'max_length' => $maxLen,
                            'is_nullable' => !empty($info['is_nullable']) ? 1 : 0,
                        ];
                    }
                }
            }
            $discovery = new \WebEngine\Backend\Database\Universal\DiscoveryEngine();
            $mapper = new \WebEngine\Backend\Database\Universal\SemanticMapper();
            $detector = new \WebEngine\Backend\Database\Universal\CapabilityDetector();
            $catalog = $discovery->fromMetadata($meta);
            foreach (['game' => 'MuOnline', 'account' => 'Me_MuOnline'] as $logical => $connName) {
                foreach ($facts[$logical]['procedures'] ?? [] as $proc) {
                    $pName = (string)($proc['procedure_name'] ?? '');
                    if ($pName !== '') {
                        $catalog['connections'][$connName]['routines'][$pName] = [
                            'type' => 'SQL_STORED_PROCEDURE',
                            'schema' => (string)($proc['schema_name'] ?? 'dbo'),
                        ];
                    }
                }
            }
            $mapping = $mapper->map($catalog);
            $capabilities = $detector->detect($mapping, $catalog);
            return [
                'fingerprint' => $catalog['fingerprint'] ?? '',
                'mapping' => $mapping,
                'capabilities' => $capabilities,
            ];
        } catch (\Throwable $ignored) {
            return ['fingerprint' => '', 'mapping' => [], 'capabilities' => []];
        }
    }

    private function collectCatalogFacts(string $gameDb, string $accountDb): array
    {
        $facts = [
            'game' => ['columns' => [], 'indexes' => [], 'procedures' => [], 'credits_config' => []],
            'account' => ['columns' => [], 'indexes' => [], 'procedures' => [], 'credits_config' => []],
        ];
        try {
            $databases = ['game' => $gameDb, 'account' => $accountDb];
            $cache = [];
            foreach ($databases as $logical => $dbName) {
                $key = strtolower($dbName);
                if (isset($cache[$key])) {
                    $facts[$logical] = $cache[$key];
                    continue;
                }
                $prefix = SqlIdentifier::database($dbName) . '.sys.';
                $columns = $this->connection->fetchAll(
                    'SELECT s.name AS schema_name, t.name AS table_name, c.name AS column_name, ty.name AS data_type, c.max_length, c.is_nullable, c.is_identity, c.is_computed, c.precision, c.scale
                     FROM ' . $prefix . 'tables t
                     JOIN ' . $prefix . 'schemas s ON s.schema_id = t.schema_id
                     JOIN ' . $prefix . 'columns c ON c.object_id = t.object_id
                     JOIN ' . $prefix . 'types ty ON ty.user_type_id = c.user_type_id'
                );
                $indexes = $this->connection->fetchAll(
                    'SELECT s.name AS schema_name, t.name AS table_name, i.index_id, c.name AS column_name, ic.key_ordinal
                     FROM ' . $prefix . 'tables t
                     JOIN ' . $prefix . 'schemas s ON s.schema_id = t.schema_id
                     JOIN ' . $prefix . 'indexes i ON i.object_id = t.object_id
                     JOIN ' . $prefix . 'index_columns ic ON ic.object_id = i.object_id AND ic.index_id = i.index_id
                     JOIN ' . $prefix . 'columns c ON c.object_id = ic.object_id AND c.column_id = ic.column_id
                     WHERE i.is_unique = 1 AND i.is_disabled = 0 AND i.has_filter = 0 AND ic.key_ordinal > 0
                     ORDER BY i.index_id, ic.key_ordinal'
                );
                $procedures = $this->connection->fetchAll(
                    'SELECT s.name AS schema_name, p.name AS procedure_name, m.definition
                     FROM ' . $prefix . 'procedures p
                     JOIN ' . $prefix . 'schemas s ON s.schema_id = p.schema_id
                     LEFT JOIN ' . $prefix . 'sql_modules m ON m.object_id = p.object_id'
                );

                $entry = ['columns' => [], 'indexes' => [], 'procedures' => [], 'credits_config' => []];
                foreach ($columns as $row) {
                    $entry['columns'][$row['schema_name'] . '.' . $row['table_name']][$row['column_name']] = $row;
                }
                foreach ($indexes as $row) {
                    $entry['indexes'][$row['schema_name'] . '.' . $row['table_name']][(string)$row['index_id']][] = $row['column_name'];
                }
                foreach ($procedures as $row) {
                    $entry['procedures'][$row['schema_name'] . '.' . $row['procedure_name']] = $row;
                }
                $hasCreditsConfig = false;
                foreach (array_keys($entry['columns']) as $tbl) {
                    if (strcasecmp($tbl, 'dbo.ZendaWeb_CREDITS_CONFIG') === 0) {
                        $hasCreditsConfig = true;
                        break;
                    }
                }
                if ($hasCreditsConfig) {
                    try {
                        $entry['credits_config'] = $this->connection->fetchAll(
                            'SELECT config_id, config_title, config_database, config_table, config_credits_col, config_user_col, config_user_col_id, config_checkonline
                             FROM ' . SqlIdentifier::database($dbName) . '.dbo.ZendaWeb_CREDITS_CONFIG'
                        );
                    } catch (\Throwable $ignored) {
                    }
                }
                $cache[$key] = $entry;
                $facts[$logical] = $entry;
            }
        } catch (\Throwable $ignored) {
        }
        return $facts;
    }

    /**
     * The stored length of a storage column, in bytes.
     *
     * A MSSQL varbinary column is never padded, so the declared size is only a
     * capacity. Reading the length of the stored rows therefore reveals the real
     * active item area. Only the length is read; no blob content is returned.
     *
     * @param array<string,mixed>|null $tableInfo Discovered table metadata.
     * @param array<string,mixed>|null $columnInfo Discovered column metadata.
     */
    private function sampleStoredLength(string $database, ?array $tableInfo, ?array $columnInfo): int
    {
        if (!is_array($tableInfo) || !is_array($columnInfo)) {
            return 0;
        }
        $schema = (string)($tableInfo['schema'] ?? 'dbo');
        $table = (string)($tableInfo['table'] ?? '');
        $column = (string)($columnInfo['column_name'] ?? '');
        if ($table === '' || $column === '') {
            return 0;
        }
        try {
            $rows = $this->connection->fetchAll(
                'SELECT TOP (20) DATALENGTH(' . SqlIdentifier::quote($column) . ') AS stored_length, COUNT_BIG(*) AS rows_in_length
                 FROM ' . SqlIdentifier::database($database) . '.' . SqlIdentifier::quote($schema) . '.' . SqlIdentifier::quote($table) . '
                 WHERE ' . SqlIdentifier::quote($column) . ' IS NOT NULL
                 GROUP BY DATALENGTH(' . SqlIdentifier::quote($column) . ')
                 ORDER BY rows_in_length DESC'
            );
        } catch (\Throwable $ignored) {
            return 0;
        }
        foreach ($rows as $row) {
            $length = (int)($row['stored_length'] ?? 0);
            if ($length > 0) {
                return $length;
            }
        }
        return 0;
    }

    /**
     * Cell widths that divide every observed storage length.
     *
     * @param list<int> $lengths
     * @return list<int>
     */
    private function cellWidthsFromLengths(array $lengths): array
    {
        $known = [];
        foreach ($lengths as $length) {
            if ($length > 0) {
                $known[] = $length;
            }
        }
        if ($known === []) {
            return [];
        }
        $widths = [];
        foreach ([10, 16, 25, 32] as $width) {
            foreach ($known as $length) {
                if ($length % $width !== 0) {
                    continue 2;
                }
            }
            $widths[] = $width;
        }
        return $widths;
    }

    private function detectFormat(int $invBytes, int $whBytes, string $serverFiles, string $fallbackProfile, array $facts = [], string $gameDb = '', bool $sampled = false): array
    {
        $gameCols = $facts['game']['columns'] ?? [];
        $isMuDevs = false;
        $charMoneyType = '';
        $hasEquipInv = false;
        foreach ($gameCols as $qualified => $cols) {
            [$s, $tbl] = explode('.', $qualified, 2);
            if (strcasecmp($tbl, 'EnhanceSkillTree') === 0 || strcasecmp($tbl, 'RestoreOffline') === 0) {
                $isMuDevs = true;
            }
            if (strcasecmp($tbl, 'Character') === 0) {
                foreach ($cols as $colName => $info) {
                    if (strcasecmp($colName, 'CharacterIndex') === 0) {
                        $isMuDevs = true;
                    }
                    if (strcasecmp($colName, 'Money') === 0) {
                        $charMoneyType = strtolower((string)($info['data_type'] ?? ''));
                    }
                }
            }
            if (strcasecmp($tbl, 'EquipInventory') === 0 || strcasecmp($tbl, 'SPK_JewelBank') === 0 || strcasecmp($tbl, 'SPK_MocNap') === 0) {
                $hasEquipInv = true;
            }
        }

        $isMuDevsDb = (bool)preg_match('/mudevs|s21/i', $gameDb);
        $isSpkDb = strcasecmp($gameDb, 'SPK') === 0 || (bool)preg_match('/spk/i', $gameDb);

        if ($invBytes === 5975 || $whBytes === 6000
            || in_array($serverFiles, ['mudevs', 'mudevs-s21', 'igcn-s21'], true)
            || strpos($serverFiles, 'mudevs') !== false || strpos($serverFiles, 's21') !== false
            || $isMuDevsDb) {
            $isMuDevs = true;
        }

        $isSpk = $hasEquipInv
            || in_array($serverFiles, ['spk', 'spkmobile'], true) || strpos($serverFiles, 'spk') !== false
            || $isSpkDb;

        // 0. A sampled stored length is the strongest evidence available: the cell
        // width is the one that divides the bytes the server actually writes. The
        // same vendor DDL serves a 16-byte 97d server and a 25-byte S21 server, so
        // the declared column capacity alone cannot answer this question.
        if ($sampled) {
            $widths = $this->cellWidthsFromLengths([$invBytes, $whBytes]);
            if ($widths !== []) {
                if ($isSpk && in_array(32, $widths, true)) {
                    return ['spkmobile', 32, 'custom-32'];
                }
                foreach ([25, 16, 32, 10] as $width) {
                    if (!in_array($width, $widths, true)) {
                        continue;
                    }
                    switch ($width) {
                        case 10:
                            $profile = 'kayito97k';
                            $codec = 'kayito97k-10';
                            break;
                        case 16:
                            $profile = 'muemu';
                            $codec = 'muemu-16';
                            break;
                        case 25:
                            $profile = 'mudevs';
                            $codec = 'mudevs-25';
                            break;
                        default:
                            $profile = $isSpk ? 'spkmobile' : 'mudevs';
                            $codec = 'custom-32';
                            break;
                    }
                    return [$profile, $width, $codec];
                }
            }
        }

        // 1. Season 21 / MuDevs extended format
        if ($isMuDevs) {
            return ['mudevs', 25, 'mudevs-25'];
        }

        // 2. 10-byte classic / Kayito 0.97k format (Inventory = 760, Warehouse = 1200)
        if (!$isSpk && ($whBytes === 1200 || $invBytes === 760 || ($whBytes > 0 && $whBytes % 10 === 0 && $whBytes % 16 !== 0 && $whBytes % 32 !== 0))) {
            return ['kayito97k', 10, 'kayito97k-10'];
        }

        // 3. 16-byte MuEMU format (Warehouse = 1920, or Inventory = 1216 / 1728)
        if (!$isSpk && ($whBytes === 1920 || $invBytes === 1216 || $invBytes === 1728)) {
            return ['muemu', 16, 'muemu-16'];
        }

        // 4. Disambiguate 3840-byte warehouse (either 240 slots * 16 bytes OR 120 slots * 32 bytes)
        if ($whBytes === 3840) {
            if ($isSpk) {
                return ['spkmobile', 32, 'custom-32'];
            }
            if ($invBytes > 0 && $invBytes % 16 === 0) {
                return ['muemu', 16, 'muemu-16'];
            }
            return ['muemu', 16, 'muemu-16'];
        }

        // 5. Other 32-byte or 16-byte multiples
        if (($isSpk || $isMuDevs) && $whBytes > 0 && $whBytes % 32 === 0 && ($invBytes === 0 || $invBytes % 32 === 0)) {
            $prof = $isSpk ? 'spkmobile' : 'mudevs';
            return [$prof, 32, 'custom-32'];
        }
        if ($whBytes > 0 && $whBytes % 16 === 0) {
            return ['muemu', 16, 'muemu-16'];
        }

        // 6. Fallback to CMS server_files hint, database hint, or current profile
        if ($isSpk) {
            return ['spkmobile', 32, 'custom-32'];
        }
        if (strpos($serverFiles, 'kayito') !== false || $serverFiles === '097k') {
            return ['kayito97k', 10, 'kayito97k-10'];
        }
        if (in_array($serverFiles, ['xteam', 'muemu', 'igcn', 'custom', 'zenda'], true) || strpos($serverFiles, 'xteam') !== false || strpos($serverFiles, 'zenda') !== false) {
            return ['muemu', 16, 'muemu-16'];
        }

        $preset = Presets::defaults(isset(Presets::profiles()[$fallbackProfile]) ? $fallbackProfile : 'kayito97k');
        return [$preset['profile'], $preset['item_bytes'], $preset['codec']];
    }

    private function detectCurrencies(array $facts, array $mappings, array $existingCurrencies, array &$summary): array
    {
        $currencies = [];

        // Helper to register a candidate currency only if its table, key index, and balance column pass schema checks
        $tryRegister = function (
            string $code,
            string $preferredLogical,
            string $tableCandidate,
            array $keyCandidates,
            array $colCandidates,
            string $ownerType,
            bool $defaultActive,
            array $extra = []
        ) use ($facts, $existingCurrencies, &$currencies, &$summary): void {
            $code = strtoupper(preg_replace('/[^A-Z0-9_]/', '', $code));
            if ($code === '' || !preg_match('/\A[A-Z][A-Z0-9_]{0,19}\z/D', $code)) {
                return;
            }
            $logicalOrder = $preferredLogical === 'account' ? ['account', 'game'] : ['game', 'account'];
            $tableInfo = $this->findTable($facts, $logicalOrder, [$tableCandidate]);
            if (!$tableInfo) {
                return;
            }
            $keyCol = $this->findColumn($tableInfo['columns'], $keyCandidates);
            $balCol = $this->findColumn($tableInfo['columns'], $colCandidates);
            if (!$keyCol || !$balCol) {
                return;
            }
            if (!self::textColumn($keyCol) || !self::hasKey($tableInfo['indexes'], [$keyCol['column_name']])) {
                return;
            }
            $max = (int)($existingCurrencies[$code]['maximum'] ?? 2000000000);
            if ($max < 1 || $max > 2000000000) {
                $max = 2000000000;
            }
            if (!self::wholeColumn($balCol, $max)) {
                return;
            }
            $active = isset($existingCurrencies[$code]['active'])
                ? (bool)$existingCurrencies[$code]['active']
                : $defaultActive;

            $entry = [
                'database' => $tableInfo['logical'],
                'schema' => $tableInfo['schema'],
                'table' => $tableInfo['table'],
                'key' => $keyCol['column_name'],
                'column' => $balCol['column_name'],
                'owner' => $ownerType === 'character' ? 'character' : 'account',
                'maximum' => $max,
                'active' => $active,
            ];
            foreach ($extra as $eK => $eV) {
                $entry[$eK] = $eV;
            }
            $currencies[$code] = $entry;
            $summary[] = sprintf(
                'Currency %s mapped to %s.%s.%s (key: %s, owner: %s, %s).',
                $code,
                $tableInfo['schema'],
                $tableInfo['table'],
                $balCol['column_name'],
                $keyCol['column_name'],
                $ownerType,
                $active ? 'ACTIVE' : 'INACTIVE'
            );
        };

        // 1. Warehouse Zen (ZEN) & Character Zen (CHAR_ZEN) - Hardcoded native MU Online currencies
        $whTable = $mappings['warehouse']['table'] ?? 'warehouse';
        $whKey = $mappings['warehouse']['key'] ?? 'AccountID';
        $whMoney = $mappings['warehouse']['money'] ?? 'Money';
        $tryRegister('ZEN', 'game', $whTable, [$whKey, 'AccountID'], [$whMoney, 'Money'], 'account', true, ['is_native' => true]);

        $charTable = $mappings['character']['table'] ?? 'Character';
        $charKey = $mappings['character']['name'] ?? 'Name';
        $tryRegister('CHAR_ZEN', 'game', $charTable, [$charKey, 'Name'], ['Money'], 'character', true, ['is_native' => true]);

        // 2. WebEngine Credits Config entries (Backend Currency System: WCoin, Ruud, GoblinPoint, Credits, etc.)
        foreach (['game', 'account'] as $logical) {
            foreach ($facts[$logical]['credits_config'] ?? [] as $row) {
                $rawTitle = trim((string)($row['config_title'] ?? ''));
                $title = strtoupper(preg_replace('/[^A-Za-z0-9_]/', '_', $rawTitle));
                $title = preg_replace('/_+/', '_', trim($title, '_'));
                if ($title === '' || !preg_match('/^[A-Z]/', $title)) {
                    $title = 'CREDIT_' . (int)($row['config_id'] ?? 0);
                }
                $code = substr($title, 0, 20);
                if (isset($currencies[$code])) {
                    continue;
                }
                $table = (string)($row['config_table'] ?? '');
                $col = (string)($row['config_credits_col'] ?? '');
                $userCol = (string)($row['config_user_col'] ?? '');
                $colType = strtolower((string)($row['config_user_col_id'] ?? 'username'));
                $dbLogical = strcasecmp((string)($row['config_database'] ?? ''), 'Me_MuOnline') === 0 ? 'account' : 'game';
                if ($table !== '' && $col !== '' && $userCol !== '' && in_array($colType, ['username', 'character', 'userid'], true)) {
                    $ownerType = ($colType === 'character') ? 'character' : 'account';
                    $tryRegister($code, $dbLogical, $table, [$userCol], [$col], $ownerType, true, [
                        'credit_config' => 'credit:' . (int)($row['config_id'] ?? 0),
                        'backend_credit_id' => (int)($row['config_id'] ?? 0),
                        'title' => $rawTitle ?: $code,
                        'user_col_id' => $colType,
                    ]);
                }
            }
        }

        // 4. Native CashShopData & vocabulary currencies from unified SemanticMapper
        foreach (\WebEngine\Backend\Database\Universal\SemanticMapper::currencyVocabulary() as $code => $entry) {
            if ($entry['domain'] === 'warehouse' || $entry['domain'] === 'character') continue;
            if (!isset($currencies[$code])) {
                $logical = ($entry['logical'] === 'account' && !empty($facts['account'])) ? 'account' : 'game';
                $table = $mappings[$entry['domain']]['table'] ?? ($entry['domain'] === 'cashshop' ? 'CashShopData' : 'MEMB_CREDITS');
                $keyCols = $entry['owner'] === 'character' ? ['Name'] : ['AccountID', 'memb___id'];
                $tryRegister($code, $logical, $table, $keyCols, $entry['default_columns'], $entry['owner'], $entry['default_active']);
            }
        }

        // 5. Optional event coin fallback (GoldenArcherCoin Renas/Stones) if present in catalog
        $tryRegister('RENAS', 'game', 'GoldenArcherCoin', ['AccountID', 'memb___id'], ['Renas', 'renas'], 'account', true);
        $tryRegister('STONES', 'game', 'GoldenArcherCoin', ['AccountID', 'memb___id'], ['Stones', 'stones'], 'account', true);

        // Keep explicit currency drafts, including unresolved mappings, so validation
        // can explain what needs attention instead of dropping owner configuration.
        foreach ($existingCurrencies as $code => $map) {
            if ($code === 'CHAR_ZEN') {
                if (isset($currencies['CHAR_ZEN']) && is_array($map)) {
                    $currencies['CHAR_ZEN']['active'] = !empty($map['active']);
                }
                continue;
            }
            if (isset($currencies[$code]) && is_array($map)) {
                if (isset($map['table']) && strcasecmp($map['table'], $currencies[$code]['table']) === 0) {
                    $map['table'] = $currencies[$code]['table'];
                }
                if (isset($map['column']) && strcasecmp($map['column'], $currencies[$code]['column']) === 0) {
                    $map['column'] = $currencies[$code]['column'];
                }
                if (isset($map['key']) && strcasecmp($map['key'], $currencies[$code]['key']) === 0) {
                    $map['key'] = $currencies[$code]['key'];
                }
            }
            $currencies[$code] = $map;
        }

        return $currencies;
    }

    private function definedOr(string $slot, array $fallbacks): array
    {
        $constMap = [
            'account_table' => '_TBL_MI_',
            'account_key' => '_CLMN_USERNM_',
            'account_blocked' => '_CLMN_BLOCCODE_',
            'account_personal_id' => '_CLMN_SNONUMBER_',
            'status_table' => '_TBL_MS_',
            'status_key' => '_CLMN_MS_MEMBID_',
            'status_online' => '_CLMN_CONNSTAT_',
            'character_table' => '_TBL_CHR_',
            'character_key' => '_CLMN_CHR_NAME_',
            'character_owner' => '_CLMN_CHR_ACCID_',
            'character_class' => '_CLMN_CHR_CLASS_',
            'character_level' => '_CLMN_CHR_LVL_',
            'character_reset' => '_CLMN_CHR_RSTS_',
            'character_grand_reset' => '_CLMN_CHR_GRSTS_',
            'character_inv' => '_CLMN_CHR_INV_',
            'character_money' => '_CLMN_CHR_ZEN_',
            'character_blocked' => '_CLMN_CHR_BLOCK_',
        ];
        $const = $constMap[$slot] ?? null;
        if ($const && defined($const)) {
            $val = constant($const);
            if (is_string($val) && $val !== '' && $val !== 'ZendaWeb_KAYITO_ACCOUNTS') {
                array_unshift($fallbacks, $val);
            }
        }
        return array_values(array_unique($fallbacks));
    }

    private function columnCandidates(string $kind, string $field, array $fallbacks): array
    {
        $hint = $this->mappingHints[$kind][$field] ?? null;
        return is_string($hint) && $hint !== '' ? array_values(array_unique(array_merge([$hint], $fallbacks))) : $fallbacks;
    }

    private function findMappedTable(array $facts, string $kind, array $logicalOrder, array $tableCandidates): ?array
    {
        $hint = $this->mappingHints[$kind] ?? [];
        if (!empty($hint['table'])) {
            return $this->findTable($facts, [$hint['database'] ?? $logicalOrder[0]], [($hint['schema'] ?? 'dbo') . '.' . $hint['table']]);
        }
        return $this->findTable($facts, $logicalOrder, $tableCandidates);
    }

    private function findTable(array $facts, array $logicalOrder, array $tableCandidates): ?array
    {
        foreach ($logicalOrder as $logical) {
            $tables = $facts[$logical]['columns'] ?? [];
            foreach ($tableCandidates as $candidate) {
                foreach ($tables as $qualified => $columns) {
                    [$schema, $table] = explode('.', $qualified, 2);
                    if (strcasecmp($table, $candidate) === 0 || strcasecmp($qualified, $candidate) === 0) {
                        return [
                            'logical' => $logical,
                            'schema' => $schema,
                            'table' => $table,
                            'columns' => $columns,
                            'indexes' => $facts[$logical]['indexes'][$qualified] ?? [],
                        ];
                    }
                }
            }
        }
        return null;
    }

    private function findColumn(array $columns, array $candidates): ?array
    {
        foreach ($candidates as $candidate) {
            foreach ($columns as $colName => $info) {
                if (strcasecmp((string)$colName, (string)$candidate) === 0) {
                    return $info;
                }
            }
        }
        return null;
    }

    private function findColumnName(array $columns, array $candidates, string $fallback): string
    {
        $col = $this->findColumn($columns, $candidates);
        return $col ? (string)$col['column_name'] : $fallback;
    }

    private function findOptionalColumnName(array $columns, array $candidates): ?string
    {
        $col = $this->findColumn($columns, $candidates);
        return $col ? (string)$col['column_name'] : null;
    }

    private static function hasKey(array $indexes, array $required): bool
    {
        $reqLower = array_map('strtolower', $required);
        sort($reqLower, SORT_STRING);
        foreach ($indexes as $columns) {
            $colsLower = array_map('strtolower', $columns);
            sort($colsLower, SORT_STRING);
            if ($colsLower === $reqLower) {
                return true;
            }
        }
        return false;
    }

    private static function textColumn(array $column): bool
    {
        $type = strtolower((string)($column['data_type'] ?? ''));
        $bytes = (int)($column['max_length'] ?? 0);
        return in_array($type, ['char', 'varchar', 'nchar', 'nvarchar'], true)
            && $bytes >= (in_array($type, ['nchar', 'nvarchar'], true) ? 20 : 10)
            && empty($column['is_computed']);
    }

    private static function wholeColumn(array $column, int $required): bool
    {
        if (!$column || !empty($column['is_computed']) || !empty($column['is_identity'])) {
            return false;
        }
        $type = strtolower((string)($column['data_type'] ?? ''));
        $max = ['tinyint' => 255, 'smallint' => 32767, 'int' => 2147483647, 'bigint' => PHP_INT_MAX];
        if (isset($max[$type])) {
            return $max[$type] >= $required;
        }
        return in_array($type, ['decimal', 'numeric'], true)
            && (int)($column['scale'] ?? -1) === 0
            && (int)($column['precision'] ?? 0) >= strlen((string)$required);
    }

    private function findProcedure(array $procedures, array $candidates): ?array
    {
        foreach ($candidates as $cand) {
            foreach ($procedures as $qualified => $info) {
                [$schema, $proc] = explode('.', $qualified, 2);
                if (strcasecmp($qualified, $cand) === 0 || strcasecmp($proc, $cand) === 0) {
                    return is_array($info) ? $info : ['schema_name' => $schema, 'procedure_name' => $proc];
                }
            }
        }
        return null;
    }
}


