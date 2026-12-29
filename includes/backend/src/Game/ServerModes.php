<?php
declare(strict_types=1);
namespace WebEngine\Backend\Game;

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Support\SafePath;

/** JSON mapping drafts are data. Only deployment-registered adapters may run PHP. */
final class ServerModes
{
    private string $root;
    private Repository $config;
    private array $registered;
    private array $catalogs = [];
    private static array $loaded = [];
    private const PREPARATION_PROFILES = ['mudevs-s21'=>['MUDevs S21', 'xteam'], 'igcn-s21'=>['IGCN S21', 'igcn'], 'mspro'=>['MSPRO v17 Season 6', 'xteam']];
    private const LABELS = [
        '_TBL_MI_'=>'Accounts', '_TBL_MS_'=>'Online status', '_TBL_AC_'=>'Account characters',
        '_TBL_CHR_'=>'Characters', '_TBL_MASTERLVL_'=>'Master level', '_TBL_MC_'=>'Legacy credits',
        '_TBL_MUCASTLE_DATA_'=>'Castle siege', '_TBL_GUILD_'=>'Guilds', '_TBL_GUILDMEMB_'=>'Guild members',
        '_TBL_MUCASTLE_RS_'=>'Siege registration', '_TBL_MUCASTLE_SGL_'=>'Siege guild list',
        '_TBL_GENS_'=>'Gens', '_TBL_VIP_'=>'Legacy VIP', '_TBL_CH_'=>'Connection history',
        '_TBL_ENHANCE_'=>'Fourth class skill tree', '_TBL_CASHSHOP_'=>'Cash shop currencies',
    ];
    private const COLUMN_LABELS = [
        '_CLMN_USERNM_'=>'Username', '_CLMN_PASSWD_'=>'Password storage', '_CLMN_MEMBID_'=>'Numeric member ID',
        '_CLMN_EMAIL_'=>'Email address', '_CLMN_BLOCCODE_'=>'Account block status', '_CLMN_SNONUMBER_'=>'Personal ID',
        '_CLMN_MEMBNAME_'=>'Member name', '_CLMN_CTLCODE_'=>'Account control code',
        '_CLMN_CONNSTAT_'=>'Connection status', '_CLMN_MS_MEMBID_'=>'Account username',
        '_CLMN_MS_GS_'=>'Game server name', '_CLMN_MS_IP_'=>'IP address', '_CLMN_MS_ONLINEHRS_'=>'Online hours',
        '_CLMN_AC_ID_'=>'Account username', '_CLMN_GAMEIDC_'=>'Selected character',
        '_CLMN_WHEXPANSION_'=>'Warehouse expansion', '_CLMN_SECCODE_'=>'Security code',
        '_CLMN_CHR_NAME_'=>'Character name', '_CLMN_CHR_ACCID_'=>'Account username', '_CLMN_CHR_CLASS_'=>'Character class',
        '_CLMN_CHR_ZEN_'=>'Zen balance', '_CLMN_CHR_LVL_'=>'Character level', '_CLMN_CHR_RSTS_'=>'Reset count',
        '_CLMN_CHR_GRSTS_'=>'Grand reset count', '_CLMN_CHR_LVLUP_POINT_'=>'Available stat points',
        '_CLMN_CHR_STAT_STR_'=>'Strength', '_CLMN_CHR_STAT_AGI_'=>'Agility', '_CLMN_CHR_STAT_VIT_'=>'Vitality',
        '_CLMN_CHR_STAT_ENE_'=>'Energy', '_CLMN_CHR_STAT_CMD_'=>'Leadership',
        '_CLMN_CHR_PK_KILLS_'=>'Player kill count', '_CLMN_CHR_PK_LEVEL_'=>'Player kill level', '_CLMN_CHR_PK_TIME_'=>'Player kill timer',
        '_CLMN_CHR_MAP_'=>'Map number', '_CLMN_CHR_MAP_X_'=>'Map position X', '_CLMN_CHR_MAP_Y_'=>'Map position Y',
        '_CLMN_CHR_MAGIC_L_'=>'Learned skills', '_CLMN_CHR_INV_'=>'Inventory data', '_CLMN_CHR_QUEST_'=>'Quest data',
        '_CLMN_ML_NAME_'=>'Character name', '_CLMN_ML_LVL_'=>'Master level', '_CLMN_ML_EXP_'=>'Master experience',
        '_CLMN_ML_NEXP_'=>'Next master level experience', '_CLMN_ML_POINT_'=>'Master points',
        '_CLMN_ML_SKILL_'=>'Master skill data', '_CLMN_ML_I4SP_'=>'Fourth class skill points',
        '_CLMN_VIP_ID_'=>'Account username', '_CLMN_VIP_DATE_'=>'VIP expiration', '_CLMN_VIP_TYPE_'=>'VIP level',
        '_CLMN_CHR_CHARIDX_'=>'Stable character ID', '_CLMN_ML_CHARIDX_'=>'Stable character ID',
        '_CLMN_GENS_CHARIDX_'=>'Stable character ID', '_CLMN_AC_ACCIDX_'=>'Stable account character ID',
        '_CLMN_ENH_NAME_'=>'Character name', '_CLMN_ENH_POINT_'=>'Fourth class points',
        '_CLMN_ENH_SKILL_'=>'Fourth class skill data', '_CLMN_ENH_PASSIVE_'=>'Passive skill data',
        '_CLMN_ENH_CHARIDX_'=>'Stable character ID', '_CLMN_CASH_ACCOUNT_'=>'Account username',
        '_CLMN_CASH_WCOINC_'=>'WCoin C', '_CLMN_CASH_WCOINP_'=>'WCoin P', '_CLMN_CASH_GOBLIN_'=>'Goblin points',
        '_CLMN_CASH_RUUD_'=>'RD balance', '_CLMN_CASH_AT_'=>'AT balance',
        '_CLMN_GUILD_NUMBER_'=>'Numeric guild ID',
        '_CLMN_CHR_EXP_'=>'Character experience',
        '_CLMN_ML_ACCID_'=>'Master progression account',
        '_CLMN_CHR_ACCIDX_'=>'Stable character owner account ID',
        '_CLMN_MCD_MAPSRVGRP_'=>'Castle server group',
        '_CLMN_MCD_START_'=>'Castle siege cycle start',
        '_CLMN_MCD_END_'=>'Castle siege cycle end',
        '_CLMN_MCD_ENDED_'=>'Castle siege completed flag',
        '_CLMN_MCD_LIST_SET_'=>'Castle siege guild list ready flag',
        '_CLMN_MCRS_MAPSRVGRP_'=>'Registration server group',
        '_CLMN_MCRS_MARKS_'=>'Registration marks',
        '_CLMN_MCRS_GIVEUP_'=>'Registration give-up flag',
        '_CLMN_AC_GAMEID_1_'=>'Character slot 1',
        '_CLMN_AC_GAMEID_2_'=>'Character slot 2',
        '_CLMN_AC_GAMEID_3_'=>'Character slot 3',
        '_CLMN_AC_GAMEID_4_'=>'Character slot 4',
        '_CLMN_AC_GAMEID_5_'=>'Character slot 5',
        '_CLMN_AC_GAMEID_6_'=>'Character slot 6',
        '_CLMN_AC_GAMEID_7_'=>'Character slot 7',
        '_CLMN_AC_GAMEID_8_'=>'Character slot 8',
        '_CLMN_AC_GAMEID_9_'=>'Character slot 9',
        '_CLMN_AC_GAMEID_10_'=>'Character slot 10',

    ];

    public function __construct(string $root, Repository $config, array $registered)
    {
        $this->root = rtrim($root, '/\\'); $this->config = $config; $this->registered = $registered;
    }
    public function active(): string { return strtolower((string)($this->config->legacy()['server_files'] ?? '')); }
    /** Capabilities follow the actual base adapter, including saved pre-upgrade drafts. */
    public function adapter(?string $id = null): array
    {
        $runtime = new AutoDraftRuntime($this->config);
        if (($id === null || $id === $this->active()) && $runtime->enabled()) return $runtime->active()['adapter'];
        $record = $this->record($id ?? $this->active(), $this->config->json('webengine'));
        return $this->registered[$record['base']];
    }
    public function supports(string $capability, ?string $id = null): bool
    {
        $runtime = new AutoDraftRuntime($this->config);
        if (($id === null || $id === $this->active()) && $runtime->enabled()) {
            // Discovery is evidence for review, not a second authority over an activated draft.
            return ($runtime->active()['capabilities'][$capability] ?? false) === true;
        }
        $adapterCaps = $this->adapter($id)['capabilities'] ?? [];
        if (array_key_exists($capability, $adapterCaps) && $adapterCaps[$capability] === false) return false;
        if (($id === null || $id === $this->active()) && class_exists(\WebEngine\Backend\Database\Universal\CapabilityRegistry::class, false)) {
            $registry = \WebEngine\Backend\Database\Universal\CapabilityRegistry::active();
            if ($registry !== null && $registry->hasFlag($capability)) return $registry->supports($capability, true);
        }
        return ($adapterCaps[$capability] ?? true) === true;
    }

    /**
     * Compare the active Server Mode family with the configured Commerce Core profile.
     *
     * These are two independent settings describing one physical server. When they
     * disagree, Commerce Core encodes items with another emulator's layout, so the
     * disagreement is reported to AdminCP instead of being silently corrected.
     *
     * @return array{compatible: bool, family: string, expected: string|null, actual: string, status: string, detail: string}
     */
    public function commerceCompatibility(?string $commerceProfile = null): array
    {
        $family = $this->active();
        $runtime = new AutoDraftRuntime($this->config);
        if ($runtime->enabled()) $family = (string)($runtime->active()['adapter']['commerce_family'] ?? '');
        if ($commerceProfile === null) {
            $stored = $this->config->json('commerce-core', []);
            $commerceProfile = is_array($stored) ? (string)($stored['profile'] ?? '') : '';
        }
        $vocabulary = \WebEngine\Backend\Database\Universal\Commerce\ProfileVocabulary::class;
        if (!class_exists($vocabulary)) {
            return ['compatible' => true, 'family' => $family, 'expected' => null, 'actual' => $commerceProfile,
                'status' => 'unavailable', 'detail' => 'The commerce profile vocabulary is unavailable.'];
        }
        return $vocabulary::compatibility($family, $commerceProfile);
    }
    public function revision(): string { return $this->revisionOf($this->config->json('webengine')); }
    private function revisionOf(array $stored): string
    {
        return hash('sha256', json_encode([$stored['server_files'] ?? '', $stored['server_modes'] ?? [], $this->registered], JSON_THROW_ON_ERROR));
    }
    private function records(array $stored): array
    {
        $records = $stored['server_modes']['profiles'] ?? [];
        if (!is_array($records) || count($records) > 32) throw new \DomainException('Invalid saved server mode profiles.');
        return $records;
    }
    private function candidates(array $stored): array
    {
        $profiles = $this->records($stored);
        // Future vendors are preparation templates, not claims of verified compatibility.
        foreach (self::PREPARATION_PROFILES as $id=>$template) {
            if (!isset($profiles[$id]) && !isset($this->registered[$id]) && isset($this->registered[$template[1]]) && $this->baseCatalog($template[1])) {
                $profiles[$id] = ['name'=>$template[0], 'base'=>$template[1], 'notes'=>'Preparation profile. Verify the vendor schema, password format, inventory and game behavior before activation.', 'draft'=>[], 'overrides'=>[], 'activated'=>false];
            }
        }
        return $profiles;
    }
    public function profiles(): array
    {
        $stored = $this->config->json('webengine'); $result = [];
        foreach ($this->registered as $id=>$profile) {
            $result[$id] = array_replace($profile, ['base'=>$id, 'editable'=>count($this->baseCatalog($id)) > 0, 'custom'=>false, 'activated'=>true, 'pending'=>false, 'deletable'=>false]);
        }
        foreach ($this->candidates($stored) as $id=>$record) {
            $record = $this->record($id, $stored);
            $result[$id] = array_replace($this->registered[$record['base']], [
                'name'=>$record['name'], 'base'=>$record['base'], 'editable'=>true, 'custom'=>!isset($this->registered[$id]),
                'activated'=>isset($this->registered[$id]) || $record['activated'],
                'pending'=>!$record['activated'] || $record['draft'] !== $record['overrides'],
                'deletable'=>!$this->isDefault($id) && isset($stored['server_modes']['profiles'][$id]) && !$record['activated'] && $id !== strtolower((string)($stored['server_files'] ?? '')),
            ]);
        }
        return $result;
    }
    private function isDefault(string $id): bool
    {
        return isset($this->registered[$id]) || isset(self::PREPARATION_PROFILES[$id]);
    }
    private static function id(string $value): void
    {
        if (!preg_match('/^[a-z][a-z0-9-]{0,47}$/D', $value)) throw new \DomainException('Profile ID must start with a letter and use up to 48 lowercase letters, numbers or hyphens.');
    }
    private static function text(string $value, int $max, bool $required = true): string
    {
        $value = trim($value);
        if (strlen($value) > $max || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) || ($required && $value === '')) throw new \DomainException('Enter a valid profile name or note within the displayed limit.');
        return $value;
    }
    private function record(string $id, array $stored): array
    {
        self::id($id); $records = $this->candidates($stored);
        if (!isset($records[$id])) {
            if (!isset($this->registered[$id])) throw new \DomainException('Server mode profile is not registered.');
            return ['name'=>$this->registered[$id]['name'], 'base'=>$id, 'notes'=>'', 'draft'=>[], 'overrides'=>[], 'activated'=>true];
        }
        $r = $records[$id];
        if (!is_array($r) || !is_string($r['base'] ?? null) || !isset($this->registered[$r['base']])) throw new \DomainException('Invalid server mode base adapter.');
        // A previous release offered S21 preparation drafts inherited from legacy adapters.
        // Preserve their committed semantics; never reinterpret their keys as a new vendor map.
        if (isset($this->registered[$id]) && $r['base'] !== $id && !in_array($r['base'], $this->registered[$id]['legacy_bases'] ?? [], true)) throw new \DomainException('Invalid server mode base adapter.');
        if (!is_string($r['name'] ?? null) || !is_string($r['notes'] ?? null) || !is_array($r['draft'] ?? null) || !is_array($r['overrides'] ?? null) || !is_bool($r['activated'] ?? null)) throw new \DomainException('Invalid server mode profile configuration.');
        $r['name'] = self::text($r['name'], 100); $r['notes'] = self::text($r['notes'], 1000, false);
        $r['draft'] = $this->overrides($r['base'], $r['draft']); $r['overrides'] = $this->overrides($r['base'], $r['overrides']);
        return $r;
    }
    /** Catalog literal helper calls from trusted files; never evaluate mapping input. */
    private function baseCatalog(string $base): array
    {
        if (isset($this->catalogs[$base])) return $this->catalogs[$base];
        if (!isset($this->registered[$base])) throw new \DomainException('Choose a registered base adapter.');
        $file = SafePath::file($this->root.'/includes/config', $this->registered[$base]['file']);
        if (!$file) throw new \DomainException('Registered game mapping file is unavailable.');
        $source = file_get_contents($file);
        if ($source === false) throw new \DomainException('Registered game mapping file cannot be read.');
        $groups = []; $group = null; $seen = [];
        preg_match_all("/^\\s*webengine_define_game_mapping\\('(_(?:TBL|CLMN)_[A-Z0-9_]+)',\\s*'([A-Za-z_][A-Za-z0-9_]{0,127})'\\);\\s*$/m", $source, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            [$line, $key, $value] = $match;
            if (isset($seen[$key])) throw new \DomainException('Registered mapping contains duplicate definitions.');
            $seen[$key] = true;
            if (strpos($key, '_TBL_') === 0) {
                $group = $key;
                $connection = in_array($key, ['_TBL_MI_', '_TBL_MS_', '_TBL_MC_', '_TBL_CH_'], true) || ($key === '_TBL_VIP_' && ($value === 'MEMB_INFO' || $value === ($groups['_TBL_MI_']['table']['default'] ?? null))) ? 'Me_MuOnline' : 'MuOnline';
                $groups[$key] = ['label'=>self::LABELS[$key] ?? trim($key, '_'), 'connection'=>$connection, 'table'=>['key'=>$key,'default'=>$value,'value'=>$value], 'columns'=>[]];
            } elseif ($group !== null) {
                $groups[$group]['columns'][$key] = ['default'=>$value,'value'=>$value,'label'=>self::COLUMN_LABELS[$key] ?? str_replace('_', ' ', trim(preg_replace('/^_CLMN_/', '', $key), '_'))];
            } else throw new \DomainException('Registered mapping has a column without a table.');
        }
        return $this->catalogs[$base] = $groups;
    }
    private function overrides(string $base, array $values): array
    {
        $allowed = [];
        foreach ($this->baseCatalog($base) as $group) {
            $allowed[$group['table']['key']] = $group['table']['default'];
            foreach ($group['columns'] as $key=>$column) $allowed[$key] = $column['default'];
        }
        if (!$allowed) throw new \DomainException('This deployed adapter has no editable mapping catalog.');
        $overrides = [];
        foreach ($values as $key=>$value) {
            if (!isset($allowed[$key])) throw new \DomainException('Unknown database mapping key.');
            if (!is_string($value) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $value)) throw new \DomainException('Table and column names must be simple SQL identifiers, up to 128 characters. Schema names and SQL expressions are not allowed.');
            if ($value !== $allowed[$key]) $overrides[$key] = $value;
        }
        foreach ($this->resolvedCatalog($base, $overrides) as $group) {
            $columns = [];
            foreach ($group['columns'] as $column) {
                $name = strtolower($column['value']);
                if (isset($columns[$name])) throw new \DomainException('Different fields in '.$group['label'].' must map to different database columns.');
                $columns[$name] = true;
            }
        }
        ksort($overrides); return $overrides;
    }
    public function draft(string $id): array
    {
        $r = $this->record($id, $this->config->json('webengine'));
        return ['name'=>$r['name'], 'base'=>$r['base'], 'notes'=>$r['notes'], 'mappings'=>$r['draft']];
    }
    public function catalog(string $id): array
    {
        $r = $this->record($id, $this->config->json('webengine'));
        return $this->resolvedCatalog($r['base'], $r['draft']);
    }
    /** Read-only discovery against trusted catalogs; the returned candidate stays unsaved. */
    public function detectionCatalogs(): array
    {
        $catalogs = [];
        foreach ($this->registered as $id=>$adapter) {
            $groups = $this->baseCatalog($id);
            if ($groups) $catalogs[$id] = ['name'=>$adapter['name'], 'groups'=>$groups];
        }
        return $catalogs;
    }
    /**
     * Freeze committed semantics in an isolated process: never pollute the request's constants.
     *
     * The schema evidence is optional. Without it the export states no
     * storage container, and the storage path keeps the discovery exactly
     * like the profile it replaces. With it the migrated draft names the
     * containers the evidence measured.
     */
    public function exportAutoDraft(?string $id = null, ?array $metadata = null): array
    {
        $id = $id ?? $this->active();
        $record = $this->record($id, $this->config->json('webengine'));
        if (!isset($this->registered[$id]) && !$record['activated']) throw new \DomainException('Only committed profiles can be migrated.');
        $adapter = $this->registered[$record['base']];
        $file = SafePath::file($this->root.'/includes/config', $adapter['file']);
        if (!$file) throw new \DomainException('The committed adapter is unavailable.');
        $binary = PHP_SAPI === 'cli' ? PHP_BINARY : dirname(PHP_BINARY).'/php'.(DIRECTORY_SEPARATOR === '\\' ? '.exe' : '');
        if (!is_file($binary) && DIRECTORY_SEPARATOR === '\\') $binary = 'C:/xampp/php/php.exe';
        $pipes = [];
        $process = proc_open([$binary, dirname(__DIR__, 2).'/resources/runtime-export.php'], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, null, null, ['bypass_shell'=>true]);
        if (!is_resource($process)) throw new \DomainException('Cannot isolate the deployed adapter export.');
        fwrite($pipes[0], json_encode(['file'=>$file, 'overrides'=>$record['overrides']], JSON_THROW_ON_ERROR)); fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0) throw new \DomainException('The deployed adapter could not be exported safely.');
        $export = json_decode((string)$output, true, 64, JSON_THROW_ON_ERROR);
        $catalog = $this->resolvedCatalog($record['base'], $record['overrides']);
        // The warehouse containers have no runtime constant, so the deployed
        // adapter cannot state them. The schema evidence can, so a migrated
        // draft names the containers the discovery measured and the storage
        // path stops answering from the discovery. The identifiers are the
        // ones the legacy runtime used, so the migration preserves the
        // behavior of the profile it replaces.
        $translation = null;
        if ($metadata !== null) {
            $translation = StorageContractTranslation::fromMetadata($metadata, $this->discoveryOverrides($record['overrides']));
            if ($translation['errors'] !== []) throw new \DomainException('The schema evidence contradicts the storage containers. '.implode(' ', $translation['errors']));
            foreach ($translation['groups'] as $key=>$group) {
                if (isset($catalog[$key])) throw new \DomainException('The deployed adapter already names a storage container.');
                $catalog[$key] = $group;
            }
            foreach ($translation['mappings'] as $key=>$value) {
                if (isset($export['mappings'][$key])) throw new \DomainException('The deployed adapter already names a storage container column.');
                $export['mappings'][$key] = $value;
            }
        }
        $keys = [];
        foreach ($catalog as $group) {
            $keys[$group['table']['key']] = true;
            foreach ($group['columns'] as $key=>$_) $keys[$key] = true;
        }
        if (array_diff_key($export['mappings'], $keys)) throw new \DomainException('The deployed adapter defines uncatalogued mappings. Extend its catalog before migration.');
        foreach ($catalog as &$group) {
            $group['table']['default'] = $group['table']['value'] = $export['mappings'][$group['table']['key']];
            foreach ($group['columns'] as $key=>&$column) $column['default'] = $column['value'] = $export['mappings'][$key];
            unset($column);
        }
        unset($group);
        $export['capabilities'] = array_replace($export['capabilities'], $adapter['capabilities'] ?? []);
        // The password format is deployment state, but the comparison decision
        // is a reviewed contract decision. The export records the effective
        // runtime decision so an activated draft keeps the behavior of the
        // profile it was migrated from. The salt never leaves the deployment:
        // only the reviewed mode travels with the contract.
        $passwordMode = self::exportPasswordMode($this->config->legacy());
        if ($passwordMode !== null) {
            // The decision is stable: the capability constant is the only
            // source that answers it, and the discovery registry never
            // produces this capability. The exported contract therefore states
            // it explicitly instead of letting the legacy default decide.
            $comparison = ($export['capabilities']['case_sensitive_password'] ?? false) === true;
            $export['capabilities']['case_sensitive_password'] = $comparison;
            $export['codec'] = ['password'=>['mode'=>$passwordMode,'case_sensitive'=>$comparison]];
        }
        $adapter['capabilities'] = $export['capabilities'];
        $export['gens_rank_mode'] = $adapter['gens_rank_mode'] ?? $export['gens_rank_mode'];
        unset($adapter['file'], $adapter['legacy_bases']);
        $adapter['commerce_family'] = $record['base'];
        $export['version'] = 1; $export['adapter'] = $adapter; $export['catalog'] = $catalog;
        if ($translation !== null && $translation['declaration'] !== null) $export['storage'] = $translation['declaration'];
        $export['target'] = AutoDraftRuntime::target($this->config->legacy());
        $export['provenance'] = ['profile'=>$id, 'base'=>$record['base']];
        return AutoDraftRuntime::validate($export);
    }
    /**
     * The deployment password format, or null when it cannot be resolved.
     *
     * An unresolvable format is not a migration failure: the exported draft
     * then keeps the legacy comparison decision, and the activation check
     * reports the deployment that cannot satisfy the reviewed contract.
     */
    private static function exportPasswordMode(array $settings): ?string
    {
        try {
            return PasswordCodec::fromConfig($settings)->mode();
        } catch (\DomainException $error) {
            return null;
        }
    }
    /**
     * The discovery corrections the deployed runtime used, with the profile's
     * committed corrections on top.
     *
     * The runtime's discovery owns the container identifiers, so a migration
     * has to measure the container the runtime addresses. The profile's
     * corrections come last, because the exported constants come from the
     * profile and the discovery has to agree with them.
     */
    private function discoveryOverrides(array $profileOverrides): array
    {
        $stored = $this->config->json('webengine', [])['universal_database']['manual_overrides'] ?? [];
        $overrides = is_array($stored) ? $stored : [];
        foreach ($profileOverrides as $key=>$value) if (is_string($key) && is_string($value)) $overrides[$key] = $value;
        ksort($overrides);
        return $overrides;
    }
    /** Shared metadata-to-draft contract for setup and administrative callers. */
    public function detectMetadata(array $metadata, string $base = ''): array
    {
        return (new DraftCreator())->detect($this->detectionCatalogs(), $metadata, $base);
    }
    public function detectDraft(callable $metadataFetcher, string $base = '', ?string $revision = null): array
    {
        if ($revision !== null) $this->assertRevision($this->config->json('webengine'), $revision);
        $catalogs = $this->detectionCatalogs(); $connections = [];
        foreach ($catalogs as $catalog) foreach ($catalog['groups'] as $group) $connections[$group['connection']] = true;
        if ($base !== '' && !isset($catalogs[$base])) throw new \DomainException('Choose an available base adapter.');
        $metadata = [];
        try {
            foreach ($connections as $connection=>$_) {
                $rows = $metadataFetcher($connection);
                if (!is_array($rows)) throw new \RuntimeException('Invalid database metadata result.');
                $metadata[$connection] = $rows;
            }
        } catch (\Throwable $error) {
            throw new \DomainException('Draft detection failed. Check database connectivity and metadata permissions. No configuration was changed.', 0, $error);
        }
        return $this->detectMetadata($metadata, $base);
    }
    /** Persist only a new editable draft; incomplete evidence never activates a mapping. */
    public function createAutoDraft(string $id, string $name, callable $metadataFetcher, string $base, string $notes, string $revision): array
    {
        self::id($id); self::text($name, 100); self::text($notes, 1000, false);
        $stored = $this->config->json('webengine');
        $this->assertRevision($stored, $revision);
        if (isset($this->registered[$id]) || isset($this->candidates($stored)[$id])) throw new \DomainException('This profile ID already exists. Choose a new ID for the detected draft.');
        if (count($this->records($stored)) >= 32) throw new \DomainException('You can save up to 32 server mode profiles.');
        $result = $this->detectDraft($metadataFetcher, $base, $revision);
        $result['saved'] = false;
        if ($result['base'] !== '') {
            $this->saveDraft($id, $name, $result['base'], $notes, $result['mappings'], $revision);
            $result['saved'] = true;
        }
        $result['candidate_id'] = $id; $result['candidate_name'] = trim($name);
        $result['revision'] = $this->revision();
        return $result;
    }
    /** Pure setup patch: callers must validate fresh evidence before committing it. */
    public function detectedProfilePatch(array $settings, string $base, array $mappings): array
    {
        $overrides = $this->overrides($base, $mappings);
        $modes = $settings['server_modes'] ?? [];
        if (!is_array($modes)) throw new \DomainException('Invalid saved server mode profiles.');
        $records = $this->records($settings);
        $stem = 'detected-'.substr(hash('sha256', json_encode([$base,$overrides], JSON_THROW_ON_ERROR)), 0, 16);
        $id = $stem; $suffix = 1;
        while ($this->isDefault($id) || array_key_exists($id, $records)) {
            $old = $records[$id] ?? null;
            if (is_array($old) && ($old['base'] ?? null) === $base && ($old['overrides'] ?? null) === $overrides && ($old['activated'] ?? false) === true) return ['server_files'=>$id, 'server_modes'=>$modes];
            $id = $stem.'-'.(++$suffix);
        }
        if (count($records) >= 32) throw new \DomainException('You can save up to 32 server mode profiles. Remove an unused draft before installing detected custom mappings.');
        $records[$id] = ['name'=>'Detected database mapping ('.$this->registered[$base]['name'].')', 'base'=>$base, 'notes'=>'Detected during setup. Reviewed final configuration applies this mapping.', 'draft'=>$overrides, 'overrides'=>$overrides, 'activated'=>true];
        $modes['profiles'] = $records;
        return ['server_files'=>$id, 'server_modes'=>$modes];
    }
    /**
     * Universal schema-agnostic database inspection: discovers structures,
     * maps semantic domains, detects dynamic capabilities, and bridges to DraftCreator.
     */
    public function universalInspect(callable $metadataFetcher, array $manualOverrides = [], bool $persistCache = false): array
    {
        $metadata = [];
        try {
            foreach (['MuOnline', 'Me_MuOnline'] as $connection) {
                $rows = $metadataFetcher($connection);
                if (!is_array($rows)) throw new \RuntimeException('Invalid database metadata result.');
                $metadata[$connection] = $rows;
            }
        } catch (\Throwable $error) {
            throw new \DomainException('Universal database discovery failed. Check database connectivity and metadata permissions.', 0, $error);
        }
        $discovery = new \WebEngine\Backend\Database\Universal\DiscoveryEngine();
        $mapper = new \WebEngine\Backend\Database\Universal\SemanticMapper();
        $detector = new \WebEngine\Backend\Database\Universal\CapabilityDetector();
        $catalog = $discovery->fromMetadata($metadata);
        $mapping = $mapper->map($catalog, $manualOverrides);
        $capabilities = $detector->detect($mapping, $catalog);
        $registry = new \WebEngine\Backend\Database\Universal\CapabilityRegistry($capabilities);
        if ($persistCache && $mapping['ready']) {
            // The evidence belongs to the configuration it was produced under,
            // so it is written into that configuration's own cache.
            $cache = new \WebEngine\Backend\Database\Universal\SchemaCache($this->config->cacheFile('universal-schema.cache.json'));
            $cache->write((string)$catalog['fingerprint'], $mapping, $capabilities, $manualOverrides, AutoDraftRuntime::cacheAuthority($this->config));
            \WebEngine\Backend\Database\Universal\CapabilityRegistry::setActive($registry);
        }
        return [
            'fingerprint' => $catalog['fingerprint'],
            'ready' => $mapping['ready'],
            'confidence' => $mapping['confidence'],
            'adapter_family' => $mapping['adapter_family'],
            'mapping' => $mapping,
            'capabilities' => $capabilities,
            'registry' => $registry,
            'ambiguities' => $mapping['ambiguities'],
            'warnings' => $mapping['warnings'],
        ];
    }

    /**
     * Check the Kayito 0.97k numeric account GUID compatibility status for a profile.
     *
     * @param string|null $id Profile ID (defaults to active profile)
     * @param array<int, array<string, mixed>>|array<string, array<string, mixed>>|null $metadata Captured metadata rows or table map
     * @return array{applicable: bool, status: string, installed: bool, view_name: string, identity_table: string, guid_column: string, label: string, message: string, can_install: bool}
     */
    public function kayitoGuidStatus(?string $id = null, ?array $metadata = null): array
    {
        $id = $id ?? $this->active();
        if ($id === '') {
            return ['applicable' => false, 'status' => 'not_applicable', 'installed' => false, 'view_name' => '', 'identity_table' => '', 'guid_column' => '', 'label' => '', 'message' => '', 'can_install' => false];
        }
        $stored = $this->config->json('webengine');
        $record = null;
        try {
            $record = $this->record($id, $stored);
        } catch (\Throwable $e) {
            return ['applicable' => false, 'status' => 'not_applicable', 'installed' => false, 'view_name' => '', 'identity_table' => '', 'guid_column' => '', 'label' => '', 'message' => '', 'can_install' => false];
        }

        $base = $record['base'];
        $isKayito = ($this->registered[$base]['inventory_format'] ?? '') === 'kayito97k' || $base === 'kayito97k' || $id === 'kayito97k';
        if (!$isKayito) {
            return ['applicable' => false, 'status' => 'not_applicable', 'installed' => false, 'view_name' => '', 'identity_table' => '', 'guid_column' => '', 'label' => '', 'message' => '', 'can_install' => false];
        }

        $hasViewWithGuid = false;
        $hasNativeMembInfo = false;
        $hasIdentityTable = false;

        if ($metadata !== null) {
            if (isset($metadata[0]) && is_array($metadata[0])) {
                foreach ($metadata as $row) {
                    $tName = (string)($row['table_name'] ?? '');
                    $cName = (string)($row['column_name'] ?? '');
                    if (strcasecmp($tName, 'ZendaWeb_KAYITO_ACCOUNTS') === 0 && strcasecmp($cName, 'memb_guid') === 0) {
                        $hasViewWithGuid = true;
                    }
                    if (strcasecmp($tName, 'MEMB_INFO') === 0) {
                        $hasNativeMembInfo = true;
                    }
                    if (strcasecmp($tName, 'ZendaWeb_KAYITO_ACCOUNT_IDS') === 0) {
                        $hasIdentityTable = true;
                    }
                }
            } else {
                foreach ($metadata as $tName => $cols) {
                    if (strcasecmp((string)$tName, 'ZendaWeb_KAYITO_ACCOUNTS') === 0) {
                        if (is_array($cols)) {
                            foreach ($cols as $cName => $_) {
                                if (strcasecmp((string)$cName, 'memb_guid') === 0) {
                                    $hasViewWithGuid = true;
                                    break;
                                }
                            }
                        }
                    }
                    if (strcasecmp((string)$tName, 'MEMB_INFO') === 0) {
                        $hasNativeMembInfo = true;
                    }
                    if (strcasecmp((string)$tName, 'ZendaWeb_KAYITO_ACCOUNT_IDS') === 0) {
                        $hasIdentityTable = true;
                    }
                }
            }
        } else {
            $metaAll = $this->config->json('server-mode-profiles', []);
            $pMeta = is_array($metaAll['profiles'][$id] ?? null) ? $metaAll['profiles'][$id] : [];
            if (!empty($pMeta['scan_summary']['capabilities']['website_account_identity']['verified'])) {
                $hasViewWithGuid = true;
                $hasIdentityTable = true;
            } elseif (!empty($record['activated'])) {
                $hasViewWithGuid = true;
            } else {
                $hasNativeMembInfo = true;
            }
        }

        if ($hasViewWithGuid) {
            $status = 'verified';
            $installed = true;
            $canInstall = false;
            $message = 'Kayito numeric GUID identity view (dbo.ZendaWeb_KAYITO_ACCOUNTS) is verified and available.';
        } elseif ($hasNativeMembInfo || $hasIdentityTable) {
            $status = 'pending';
            $installed = false;
            $canInstall = true;
            $message = 'Native Kayito 0.97k accounts table (MEMB_INFO) lacks numeric account GUID. The ZendaWeb_KAYITO_ACCOUNTS identity addon is required before activation.';
        } else {
            $status = 'missing';
            $installed = false;
            $canInstall = false;
            $message = 'Neither MEMB_INFO nor ZendaWeb_KAYITO_ACCOUNTS was found in dbo schema.';
        }

        return [
            'applicable' => true,
            'status' => $status,
            'installed' => $installed,
            'view_name' => 'ZendaWeb_KAYITO_ACCOUNTS',
            'identity_table' => 'ZendaWeb_KAYITO_ACCOUNT_IDS',
            'guid_column' => 'memb_guid',
            'label' => 'Kayito 0.97k Numeric Account GUID Addon',
            'message' => $message,
            'can_install' => $canInstall,
        ];
    }

    /**
     * Install the Kayito 0.97k GUID compatibility addon into the native account database.
     * Executes non-destructive schema batches (ZendaWeb_KAYITO_SETTINGS, ZendaWeb_KAYITO_ACCOUNT_IDS,
     * ZendaWeb_KAYITO_ACCOUNTS view, and ZendaWeb_KAYITO_ENSURE_ACCOUNT procedure).
     *
     * @param ConnectionProvider $connections
     * @param string $id
     * @param array<string, mixed>|null $snapshot Optional pre-inspected catalog snapshot
     * @return array<string, mixed>
     */
    public function installKayitoGuidFix(ConnectionProvider $connections, string $id = 'kayito97k', ?array $snapshot = null): array
    {
        $record = $this->record($id, $this->config->json('webengine'));
        $base = $record['base'];
        if (($this->registered[$base]['inventory_format'] ?? '') !== 'kayito97k' && $base !== 'kayito97k' && $id !== 'kayito97k') {
            throw new \DomainException('The selected profile is not a Kayito 0.97k database profile.');
        }

        $db = $connections->get('Me_MuOnline');
        $settings = $this->config->legacy();
        $sourceDb = !empty($settings['SQL_USE_2_DB']) ? (string)($settings['SQL_DB_2_NAME'] ?? '') : (string)($settings['SQL_DB_NAME'] ?? '');
        if ($sourceDb === '') {
            throw new \DomainException('Account database name is not configured.');
        }

        if ($snapshot === null) {
            if ($db->db instanceof \PDO) {
                $snapshot = KayitoInstallerPlan::inspect($db->db, $sourceDb);
            } else {
                throw new \DomainException('Cannot inspect native database catalog: database connection handle is not an active PDO instance.');
            }
        }

        $plan = KayitoAccountSchema::plan($snapshot, $sourceDb);
        $prefix = 'USE [' . $sourceDb . "];\n";
        $executed = 0;

        foreach ($plan['batches'] as $batch) {
            $sql = $batch['sql'];
            if (strpos($sql, $prefix) === 0) {
                $sql = substr($sql, strlen($prefix));
            }
            if ($db->db instanceof \PDO) {
                $stmt = $db->db->prepare($sql);
                if (!$stmt || !$stmt->execute()) {
                    $err = $db->db->errorInfo();
                    throw new \RuntimeException('Failed to execute Kayito identity schema batch: ' . implode(' ', is_array($err) ? $err : []));
                }
                $stmt->closeCursor();
            } else {
                $db->executeOrFail($sql);
            }
            $executed++;
        }

        // Ensure profile mappings point to ZendaWeb_KAYITO_ACCOUNTS instead of native MEMB_INFO
        $this->config->update('webengine', function(array $stored) use ($id): array {
            if (isset($stored['server_modes']['profiles'][$id])) {
                foreach (['draft', 'overrides'] as $target) {
                    if (isset($stored['server_modes']['profiles'][$id][$target])) {
                        if (($stored['server_modes']['profiles'][$id][$target]['_TBL_MI_'] ?? '') === 'MEMB_INFO') {
                            $stored['server_modes']['profiles'][$id][$target]['_TBL_MI_'] = 'ZendaWeb_KAYITO_ACCOUNTS';
                        }
                        if (($stored['server_modes']['profiles'][$id][$target]['_TBL_VIP_'] ?? '') === 'MEMB_INFO') {
                            $stored['server_modes']['profiles'][$id][$target]['_TBL_VIP_'] = 'ZendaWeb_KAYITO_ACCOUNTS';
                        }
                    }
                }
            }
            return $stored;
        });

        return [
            'ok' => true,
            'database' => $sourceDb,
            'batches_executed' => $executed,
            'view' => 'ZendaWeb_KAYITO_ACCOUNTS',
            'identity_table' => 'ZendaWeb_KAYITO_ACCOUNT_IDS',
            'procedure' => 'ZendaWeb_KAYITO_ENSURE_ACCOUNT',
            'message' => 'Kayito 0.97k GUID compatibility addon installed successfully in ' . $sourceDb . '. Run a database check to verify.',
        ];
    }
    private function resolvedCatalog(string $base, array $values): array
    {
        $groups = $this->baseCatalog($base);
        foreach ($groups as &$group) {
            $group['table']['value'] = $values[$group['table']['key']] ?? $group['table']['default'];
            foreach ($group['columns'] as $key=>&$column) $column['value'] = $values[$key] ?? $column['default'];
            unset($column);
        }
        unset($group); return $groups;
    }
    private function assertRevision(array $stored, string $revision): void
    {
        if (!hash_equals($this->revisionOf($stored), $revision)) throw new \DomainException('Server Mode changed in another session. Reload the page before saving.');
    }
    public function saveDraft(string $id, string $name, string $base, string $notes, array $mappings, string $revision): void
    {
        self::id($id); $name = self::text($name, 100); $notes = self::text($notes, 1000, false);
        $values = $this->overrides($base, $mappings);
        $oldOverrides = [];
        $this->config->update('webengine', function(array $stored) use ($id,$name,$base,$notes,$values,$revision,&$oldOverrides): array {
            $this->assertRevision($stored, $revision); $candidates = $this->candidates($stored);
            if (isset($candidates[$id]) || isset($this->registered[$id])) {
                $old = $this->record($id, $stored);
                if ($base !== $old['base']) throw new \DomainException('The base adapter of an existing profile cannot change. Create a new profile instead.');
            } else $old = ['overrides'=>[], 'activated'=>false];
            $oldOverrides = $old['overrides'];
            $records = $this->records($stored);
            if (!isset($records[$id]) && count($records) >= 32) throw new \DomainException('You can save up to 32 server mode profiles.');
            $stored['server_modes']['profiles'][$id] = ['name'=>$name,'base'=>$base,'notes'=>$notes,'draft'=>$values,'overrides'=>$old['overrides'],'activated'=>$old['activated']];
            return $stored;
        });
        $this->recordProfileMeta($id, 'draft_saved', $values, $oldOverrides, $notes);
    }
    /** Remove only an unactivated custom draft, under the same lock as activation. */
    public function deleteDraft(string $id, string $revision): string
    {
        self::id($id);
        $saved = $this->config->update('webengine', function(array $stored) use ($id,$revision): array {
            $this->assertRevision($stored, $revision);
            if ($this->isDefault($id)) throw new \DomainException('Default and deployment-registered profiles cannot be deleted.');
            if ($id === strtolower((string)($stored['server_files'] ?? ''))) throw new \DomainException('The active Server Mode profile cannot be deleted.');
            $records = $this->records($stored);
            if (!isset($records[$id])) throw new \DomainException('This saved draft no longer exists. Reload Server Mode.');
            if ($this->record($id, $stored)['activated']) throw new \DomainException('Only custom profiles that have not been activated can be deleted as drafts.');
            unset($stored['server_modes']['profiles'][$id]);
            return $stored;
        });
        try {
            $this->config->update('server-mode-profiles', static function (array $meta) use ($id): array {
                unset($meta['profiles'][$id]);
                return $meta;
            });
        } catch (\Throwable $ignored) {}
        return strtolower((string)($saved['server_files'] ?? ''));
    }
    /** Clone an existing profile's draft into a new inactive custom draft. */
    public function duplicateDraft(string $sourceId, string $newId, string $newName, string $revision): void
    {
        self::id($sourceId); self::id($newId);
        $newName = self::text($newName, 100);
        $stored = $this->config->json('webengine');
        if (array_key_exists($newId, $this->profiles())) {
            throw new \DomainException('This profile ID already exists. Choose a new ID for the duplicated draft.');
        }
        $source = $this->record($sourceId, $stored);
        if (!$this->baseCatalog($source['base'])) {
            throw new \DomainException('Only editable profiles with a mapping catalog can be duplicated.');
        }
        $notes = $source['notes'] !== '' ? $source['notes'] : ('Cloned from profile ' . $sourceId . '.');
        $this->saveDraft($newId, $newName, $source['base'], $notes, $source['draft'], $revision);
    }
    /** Discard unactivated draft edits on a profile and revert its draft to its committed overrides. */
    public function discardDraft(string $id, string $revision): void
    {
        self::id($id);
        $revertedOverrides = [];
        $notes = '';
        $this->config->update('webengine', function(array $stored) use ($id, $revision, &$revertedOverrides, &$notes): array {
            $this->assertRevision($stored, $revision);
            $record = $this->record($id, $stored);
            $record['draft'] = $record['overrides'];
            $revertedOverrides = $record['overrides'];
            $notes = $record['notes'];
            if (isset($stored['server_modes']['profiles'][$id])) {
                $stored['server_modes']['profiles'][$id] = $record;
            }
            return $stored;
        });
        $this->recordProfileMeta($id, 'discard_draft', $revertedOverrides, $revertedOverrides, $notes);
    }
    /** Restore a previous revision snapshot into the profile's inactive draft for review and validation. */
    public function rollbackRevision(string $id, int $version, string $revision): void
    {
        self::id($id);
        $meta = $this->config->json('server-mode-profiles', []);
        $revisions = $meta['profiles'][$id]['revisions'] ?? [];
        $targetSnapshot = null;
        foreach ($revisions as $rev) {
            if (is_array($rev) && (int)($rev['version'] ?? 0) === $version) {
                $targetSnapshot = $rev;
                break;
            }
        }
        if ($targetSnapshot === null) {
            throw new \DomainException('Selected revision #' . $version . ' was not found in profile history.');
        }
        $stored = $this->config->json('webengine');
        $record = $this->record($id, $stored);
        $restoredMappings = is_array($targetSnapshot['draft'] ?? null) ? $targetSnapshot['draft'] : [];
        $this->saveDraft($id, $record['name'], $record['base'], $record['notes'], $restoredMappings, $revision);
    }
    public function check(string $id, callable $metadataFetcher): array
    {
        $r = $this->record($id, $this->config->json('webengine'));
        $capturedMetadata = [];
        $capturingFetcher = static function(string $connection) use ($metadataFetcher, &$capturedMetadata): array {
            $res = $metadataFetcher($connection);
            if (is_array($res)) {
                $capturedMetadata[$connection] = $res;
            }
            return $res;
        };
        $result = $this->checkRecord($r, $capturingFetcher);
        $this->recordCheckMeta($id, $r, $result, $capturedMetadata);
        return $result;
    }
    private function checkRecord(array $record, callable $fetch): array
    {
        $catalog = $this->resolvedCatalog($record['base'], $record['draft']);
        if (!$catalog) throw new \DomainException('This deployed adapter has no editable mapping catalog. Validate it through its deployment procedure.');
        $metadata = []; $rows = []; $ok = true;
        foreach ($catalog as $group) {
            $connection = $group['connection'];
            if (!isset($metadata[$connection])) {
                try {
                    $result = $fetch($connection);
                    if (!is_array($result)) throw new \RuntimeException('Invalid database metadata result.');
                    $metadata[$connection] = [];
                    foreach ($result as $entry) {
                        if (!is_array($entry) || !is_string($entry['table_name'] ?? null) || !is_string($entry['column_name'] ?? null)) throw new \RuntimeException('Invalid database metadata row.');
                        $metadata[$connection][$entry['table_name']][$entry['column_name']] = $entry;
                    }
                } catch (\Throwable $error) {
                    throw new \DomainException('Database mapping check failed. No server mode was activated. Check database connectivity and metadata permissions.', 0, $error);
                }
            }
            $table = $group['table']['value']; $errors = [];
            if (!isset($metadata[$connection][$table])) {
                $errors[] = 'Table '.$table.' is missing or not visible in dbo.';
                if ($table === 'ZendaWeb_KAYITO_ACCOUNTS') {
                    $errors[] = 'Kayito 0.97k accounts require the ZendaWeb_KAYITO_ACCOUNTS identity view to provide numeric memb_guid. Use the 1-click installer in Server Mode Profiles.';
                }
            } else foreach ($group['columns'] as $column) {
                if (!isset($metadata[$connection][$table][$column['value']])) {
                    $errors[] = 'Column '.$column['value'].' is missing or not visible.';
                    if ($table === 'ZendaWeb_KAYITO_ACCOUNTS' && $column['value'] === 'memb_guid') {
                        $errors[] = 'Kayito 0.97k accounts view lacks numeric memb_guid column. Reinstall or recreate the ZendaWeb_KAYITO_ACCOUNTS view.';
                    } elseif ($table === 'MEMB_INFO' && $column['value'] === 'memb_guid') {
                        $errors[] = 'Native MEMB_INFO lacks numeric memb_guid. Kayito 0.97k accounts require the ZendaWeb_KAYITO_ACCOUNTS identity view. Use the 1-click installer in Server Mode Profiles.';
                    }
                }
            }
            if (!$errors) {
                // Validation checks only the submitted exact identifiers. Discovery aliases
                // and type-only options cannot silently repair a saved mapping at activation.
                $exact = $group;
                $exact['table']['default'] = $table;
                $exactRows = [];
                foreach ($exact['columns'] as &$column) {
                    $column['default'] = $column['value'];
                    $exactRows[] = $metadata[$connection][$table][$column['value']];
                }
                unset($column);
                $storage = (new DraftCreator())->detect(['saved'=>['name'=>'Saved mapping', 'groups'=>[$exact['table']['key']=>$exact]]], [$connection=>$exactRows], 'saved');
                foreach ($storage['groups'][0]['columns'] as $column) if ($column['status'] === 'incompatible') {
                    $errors[] = 'Column '.$column['value'].' has incompatible SQL storage for '.$column['label'].' (expected '.$column['expected_type'].').';
                }
            }
            if (!$errors && $group['table']['key'] === '_TBL_MI_' && !empty($this->registered[$record['base']]['validate_password_storage'])) {
                try {
                    $settings = $this->config->legacy();
                    $codec = PasswordCodec::fromConfig($settings);
                    $password = $metadata[$connection][$table][$group['columns']['_CLMN_PASSWD_']['value']];
                    $codec->assertStorage(['DATA_TYPE'=>$password['data_type'] ?? '', 'CHARACTER_MAXIMUM_LENGTH'=>$password['max_length'] ?? null], (int)($settings['password_max_len'] ?? 10));
                    $username = $metadata[$connection][$table][$group['columns']['_CLMN_USERNM_']['value']];
                    $length = $username['max_length'] ?? null;
                    if (!in_array(strtolower((string)($username['data_type'] ?? '')), ['char','varchar','nchar','nvarchar'], true) || !is_numeric($length) || ((int)$length !== -1 && (int)$length < (int)($settings['username_max_len'] ?? 10))) throw new \DomainException('The username column cannot hold the configured maximum username length.');
                    if ($codec->mode() === 'wzmd5' && empty($password['has_wzmd5'])) throw new \DomainException('The configured WZ MD5 format requires the reviewed dbo.fn_md5 function in the account database.');
                } catch (\DomainException $error) { $errors[] = $error->getMessage(); }
            }
            $passed = !$errors; $ok = $ok && $passed;
            $rows[] = ['label'=>$group['label'],'connection'=>$connection,'table'=>$table,'ok'=>$passed,'errors'=>$errors];
        }
        return ['ok'=>$ok, 'groups'=>$rows];
    }
    public function activate(string $id, string $revision, callable $metadataFetcher): void
    {
        $this->assertDraftInactive();
        $capturedMetadata = [];
        $capturingFetcher = static function(string $connection) use ($metadataFetcher, &$capturedMetadata): array {
            $res = $metadataFetcher($connection);
            if (is_array($res)) {
                $capturedMetadata[$connection] = $res;
            }
            return $res;
        };
        $activatedRecord = null;
        $this->config->update('webengine', function(array $stored) use ($id,$revision,$capturingFetcher,&$activatedRecord): array {
            $this->assertRevision($stored, $revision); $record = $this->record($id, $stored);
            $records = $this->records($stored);
            if (!isset($records[$id]) && count($records) >= 32) throw new \DomainException('You can save up to 32 server mode profiles.');
            if (!$this->checkRecord($record, $capturingFetcher)['ok']) throw new \DomainException('Mapping validation failed. All configured tables and columns must exist and use compatible SQL storage before activation.');
            $record['overrides'] = $record['draft']; $record['activated'] = true;
            $activatedRecord = $record;
            $stored['server_modes']['profiles'][$id] = $record;
            $stored['server_files'] = $id;
            return $stored;
        });
        if (is_array($activatedRecord)) {
            $this->recordProfileMeta($id, 'activated', $activatedRecord['draft'], $activatedRecord['overrides'], $activatedRecord['notes']);
            $this->recordCheckMeta($id, $activatedRecord, ['ok' => true, 'groups' => []], $capturedMetadata, true);
        }
    }
    /** Preserve selection of trusted legacy adapters that supply their own PHP maps. */
    public function selectRegistered(string $id, string $revision): void
    {
        $this->assertDraftInactive();
        self::id($id);
        if (!isset($this->registered[$id]) || $this->baseCatalog($id)) throw new \DomainException('Use database validation to activate editable server mode profiles.');
        $this->config->update('webengine', function(array $stored) use ($id,$revision): array {
            $this->assertRevision($stored, $revision);
            $stored['server_files'] = $id;
            return $stored;
        });
    }
    /**
     * The legacy profile selection is not an authority while a draft is active.
     *
     * An activated draft is the sole compatibility authority, so a server
     * profile must not be activated beside it: the runtime would keep
     * answering from the draft while the configuration named two authorities.
     * The explicit rollback path stays available, because deactivating the
     * draft restores the profile selection.
     */
    private function assertDraftInactive(): void
    {
        if ((new AutoDraftRuntime($this->config))->enabled()) {
            throw new \DomainException('The activated draft is the compatibility authority. Deactivate the draft before activating a server profile.');
        }
    }
    public function metadataFetcher(ConnectionProvider $connections): callable
    {
        return static function(string $connection) use ($connections): array {
            return self::readMetadata($connections->get($connection));
        };
    }
    public static function readMetadata($database): array
    {
        return $database->fetchAllOrFail("SELECT t.name AS table_name, c.name AS column_name, ty.name AS data_type, CASE WHEN ty.name IN ('nchar','nvarchar') AND c.max_length > 0 THEN c.max_length / 2 ELSE c.max_length END AS max_length, c.is_nullable, CASE WHEN OBJECT_ID('dbo.fn_md5') IS NOT NULL THEN 1 ELSE 0 END AS has_wzmd5 FROM (SELECT object_id,name,schema_id FROM sys.tables UNION ALL SELECT object_id,name,schema_id FROM sys.views) t JOIN sys.schemas s ON s.schema_id=t.schema_id JOIN sys.columns c ON c.object_id=t.object_id JOIN sys.types ty ON ty.user_type_id=c.user_type_id WHERE s.name = ?", ['dbo']);
    }
    /** Load the committed map in the same way for browser, API, and callbacks. */
    public function load(string $id): array
    {
        global $config, $webengine, $lang;
        $record = $this->record($id, $this->config->json('webengine'));
        if (!isset($this->registered[$id]) && !$record['activated']) throw new \DomainException('Draft server mode has not been checked and activated.');
        $file = SafePath::file($this->root.'/includes/config', $this->registered[$record['base']]['file']);
        if (!$file) throw new \DomainException('Game mapping file is unavailable.');
        $catalog = $this->resolvedCatalog($record['base'], $record['overrides']);
        $rankMode=$this->registered[$record['base']]['gens_rank_mode']??'ordinal';
        if(!in_array($rankMode,['ordinal','spk'],true))throw new \DomainException('Invalid deployed Gens ranking mode.');
        if(defined('_GENS_RANK_MODE_')&&constant('_GENS_RANK_MODE_')!==$rankMode)throw new \DomainException('Cannot switch database mappings within a running request.');
        foreach ($catalog as $group) {
            $entries = [$group['table']['key']=>$group['table']] + $group['columns'];
            foreach ($entries as $key=>$entry) {
                if (defined($key) && constant($key) !== $entry['value']) throw new \DomainException('Cannot switch database mappings within a running request.');
            }
        }
        $fingerprint = hash('sha256', json_encode([$file,$record['overrides']], JSON_THROW_ON_ERROR));
        if (isset(self::$loaded[$fingerprint])) return self::$loaded[$fingerprint];
        foreach ($record['overrides'] as $key=>$value) if (!defined($key)) define($key, $value);
        if(!defined('_GENS_RANK_MODE_'))define('_GENS_RANK_MODE_',$rankMode);
        $custom = [];
        require $file;
        $cacheFile = $this->config->cacheFile('universal-schema.cache.json');
        if (is_file($cacheFile) && \WebEngine\Backend\Database\Universal\CapabilityRegistry::active() === null) {
            // The detection is a schema fact rather than a contract decision,
            // so the legacy bootstrap still reads the detected capabilities of
            // an envelope that was produced under a draft. The draft's own
            // published capabilities override them while it is in force.
            $cached = (new \WebEngine\Backend\Database\Universal\SchemaCache($cacheFile))->read();
            if ($cached !== null && isset($cached['capabilities']) && is_array($cached['capabilities'])) {
                \WebEngine\Backend\Database\Universal\CapabilityRegistry::setActive(new \WebEngine\Backend\Database\Universal\CapabilityRegistry($cached['capabilities']));
            }
        }
        return self::$loaded[$fingerprint] = $custom;
    }

    /**
     * Compare a profile's draft mappings against the currently active profile's live mappings.
     *
     * @return array<int, array<string, string>>
     */
    public function compareDraftToActive(string $id): array
    {
        $stored = $this->config->json('webengine');
        $activeId = strtolower((string)($stored['server_files'] ?? ''));
        $targetRecord = $this->record($id, $stored);
        if (!$this->baseCatalog($targetRecord['base'])) {
            return [];
        }
        $targetCatalog = $this->resolvedCatalog($targetRecord['base'], $targetRecord['draft']);

        if ($activeId === '' || (!isset($this->registered[$activeId]) && !isset($stored['server_modes']['profiles'][$activeId]))) {
            return [];
        }
        $activeRecord = $this->record($activeId, $stored);
        if (!$this->baseCatalog($activeRecord['base'])) {
            return [];
        }
        $activeCatalog = $this->resolvedCatalog($activeRecord['base'], $activeRecord['overrides']);

        $diffs = [];
        foreach ($targetCatalog as $tableKey => $group) {
            $activeGroup = $activeCatalog[$tableKey] ?? null;
            $draftTable = (string)$group['table']['value'];
            $liveTable = $activeGroup ? (string)$activeGroup['table']['value'] : '(not mapped)';
            if ($draftTable !== $liveTable) {
                $diffs[] = [
                    'key' => $tableKey,
                    'kind' => 'table',
                    'group' => $group['label'],
                    'label' => 'Table name',
                    'connection' => $group['connection'],
                    'active_value' => $liveTable,
                    'draft_value' => $draftTable,
                ];
            }
            foreach ($group['columns'] as $colKey => $col) {
                $draftCol = (string)$col['value'];
                $liveCol = isset($activeGroup['columns'][$colKey]) ? (string)$activeGroup['columns'][$colKey]['value'] : '(not mapped)';
                if ($draftCol !== $liveCol) {
                    $diffs[] = [
                        'key' => $colKey,
                        'kind' => 'column',
                        'group' => $group['label'],
                        'label' => $col['label'],
                        'connection' => $group['connection'],
                        'active_value' => $liveCol,
                        'draft_value' => $draftCol,
                    ];
                }
            }
        }
        return $diffs;
    }

    /**
     * Build the comprehensive 8-panel Universal + CommerceCore inspection model for a Server Mode Profile.
     *
     * @return array<string, mixed>
     */
    public function profileInspection(string $id): array
    {
        $stored = $this->config->json('webengine');
        $profiles = $this->profiles();
        $activeId = $this->active();
        if (!isset($profiles[$id])) {
            throw new \DomainException('Server mode profile is not registered.');
        }
        $profile = $profiles[$id];
        $record = $this->record($id, $stored);
        $metaAll = $this->config->json('server-mode-profiles', []);
        $profileMeta = is_array($metaAll['profiles'][$id] ?? null) ? $metaAll['profiles'][$id] : [];

        $stateLabel = $id === $activeId
            ? (!empty($profile['pending']) ? 'Active + draft' : 'Active')
            : (!empty($profile['activated']) ? 'Ready' : 'Draft');

        if (empty($profile['editable'])) {
            return [
                'id' => $id,
                'editable' => false,
                'overview' => [
                    'id' => $id,
                    'name' => $profile['name'],
                    'base' => $record['base'],
                    'base_name' => $profiles[$record['base']]['name'] ?? $record['base'],
                    'state' => $stateLabel,
                    'detection_status' => 'Verified',
                    'last_scan_at' => $profileMeta['last_scan_at'] ?? null,
                    'last_validation_at' => $profileMeta['last_validation_at'] ?? null,
                    'schema_fingerprint' => $profileMeta['schema_fingerprint'] ?? '',
                    'mapping_version' => (int)($profileMeta['mapping_version'] ?? 1),
                    'codec_version' => '1.0',
                    'confidence' => 100.0,
                    'adapter_family' => $record['base'],
                    'kayito_guid' => $this->kayitoGuidStatus($id),
                ],
                'database_mappings' => [],
                'inventory_equipment' => [],
                'warehouse_storage' => [],
                'commerce_readiness' => [],
                'diagnostics' => ['ambiguities' => [], 'warnings' => [], 'disabled_operations' => [], 'drift_detected' => false],
                'history_revisions' => ['revisions' => [], 'diff_vs_active' => [], 'diff_vs_committed' => []],
                'manual_overrides' => ['override_count' => 0, 'overrides' => []],
            ];
        }

        $catalog = $this->resolvedCatalog($record['base'], $record['draft']);
        $syntheticMeta = $this->synthesizeMetadataFromCatalog($catalog, $record['base']);

        $discovery = new \WebEngine\Backend\Database\Universal\DiscoveryEngine();
        $mapper = new \WebEngine\Backend\Database\Universal\SemanticMapper();
        $detector = new \WebEngine\Backend\Database\Universal\CapabilityDetector();

        $uCatalog = $discovery->fromMetadata($syntheticMeta);
        $uMapping = $mapper->map($uCatalog, $record['draft']);
        $uCapabilities = $detector->detect($uMapping, $uCatalog);

        // If a live database scan was recorded for this profile, overlay its live findings
        if (!empty($profileMeta['scan_summary']) && is_array($profileMeta['scan_summary'])) {
            $cachedScan = $profileMeta['scan_summary'];
            if (!empty($cachedScan['capabilities']) && is_array($cachedScan['capabilities'])) {
                $uCapabilities = array_replace_recursive($uCapabilities, $cachedScan['capabilities']);
            }
            if (!empty($cachedScan['ambiguities']) && is_array($cachedScan['ambiguities'])) {
                $uMapping['ambiguities'] = $cachedScan['ambiguities'];
            }
            if (!empty($cachedScan['warnings']) && is_array($cachedScan['warnings'])) {
                $uMapping['warnings'] = $cachedScan['warnings'];
            }
        }

        $detectionStatus = (string)($profileMeta['detection_status'] ?? ($id === $activeId || !empty($profile['activated']) ? 'Verified' : 'Not Scanned'));
        if (!empty($profile['pending']) && $detectionStatus === 'Verified') {
            $detectionStatus = 'Partially Verified';
        }

        // Build database mappings panel with provenance
        $mappingGroups = [];
        foreach ($catalog as $tableKey => $group) {
            $tableOverridden = isset($record['draft'][$tableKey]);
            $cols = [];
            foreach ($group['columns'] as $colKey => $col) {
                $colOverridden = isset($record['draft'][$colKey]);
                $cols[$colKey] = [
                    'key' => $colKey,
                    'label' => $col['label'],
                    'value' => $col['value'],
                    'default' => $col['default'],
                    'provenance' => $colOverridden ? 'manual_override' : (!empty($profileMeta['last_scan_at']) ? 'auto_detected' : 'preset_default'),
                    'status' => 'verified',
                ];
            }
            $mappingGroups[$tableKey] = [
                'key' => $tableKey,
                'label' => $group['label'],
                'connection' => $group['connection'],
                'table' => $group['table']['value'],
                'default_table' => $group['table']['default'],
                'provenance' => $tableOverridden ? 'manual_override' : (!empty($profileMeta['last_scan_at']) ? 'auto_detected' : 'preset_default'),
                'columns' => $cols,
            ];
        }

        // Disabled / blocked operations list for Diagnostics panel
        $disabledOps = [];
        foreach (($uCapabilities['operations'] ?? []) as $opKey => $opInfo) {
            if (empty($opInfo['supported'])) {
                $disabledOps[$opKey] = $opInfo;
            }
        }

        // Diff vs committed overrides on the same profile
        $committedCatalog = $this->resolvedCatalog($record['base'], $record['overrides']);
        $diffVsCommitted = [];
        foreach ($catalog as $tableKey => $group) {
            $commGroup = $committedCatalog[$tableKey] ?? null;
            if ($commGroup && $group['table']['value'] !== $commGroup['table']['value']) {
                $diffVsCommitted[] = [
                    'key' => $tableKey,
                    'label' => $group['label'] . ' (Table)',
                    'committed' => $commGroup['table']['value'],
                    'draft' => $group['table']['value'],
                ];
            }
            foreach ($group['columns'] as $colKey => $col) {
                $commVal = $commGroup['columns'][$colKey]['value'] ?? $col['default'];
                if ($col['value'] !== $commVal) {
                    $diffVsCommitted[] = [
                        'key' => $colKey,
                        'label' => $group['label'] . ' · ' . $col['label'],
                        'committed' => $commVal,
                        'draft' => $col['value'],
                    ];
                }
            }
        }

        // Manual overrides list
        $manualList = [];
        foreach ($catalog as $tableKey => $group) {
            if (isset($record['draft'][$tableKey])) {
                $manualList[$tableKey] = [
                    'key' => $tableKey,
                    'group' => $group['label'],
                    'label' => 'Table name',
                    'default' => $group['table']['default'],
                    'current' => $group['table']['value'],
                ];
            }
            foreach ($group['columns'] as $colKey => $col) {
                if (isset($record['draft'][$colKey])) {
                    $manualList[$colKey] = [
                        'key' => $colKey,
                        'group' => $group['label'],
                        'label' => $col['label'],
                        'default' => $col['default'],
                        'current' => $col['value'],
                    ];
                }
            }
        }

        $storageReadiness = $uCapabilities['storage_readiness'] ?? [];
        $commerceReadiness = $uCapabilities['commerce_readiness'] ?? [];

        $guidStatus = $this->kayitoGuidStatus($id, $syntheticMeta['Me_MuOnline'] ?? null);
        $warnings = $uMapping['warnings'] ?? [];
        if (!empty($guidStatus['applicable']) && $guidStatus['status'] !== 'verified') {
            $warnings[] = 'Kayito 0.97k GUID compatibility fix is pending: native MEMB_INFO requires dbo.ZendaWeb_KAYITO_ACCOUNTS to provide numeric account IDs for website sessions, rankings, and CommerceCore.';
        }

        return [
            'id' => $id,
            'editable' => true,
            'overview' => [
                'id' => $id,
                'name' => $record['name'],
                'base' => $record['base'],
                'base_name' => $profiles[$record['base']]['name'] ?? $record['base'],
                'state' => $stateLabel,
                'detection_status' => $detectionStatus,
                'last_scan_at' => $profileMeta['last_scan_at'] ?? null,
                'last_validation_at' => $profileMeta['last_validation_at'] ?? null,
                'schema_fingerprint' => (string)($profileMeta['schema_fingerprint'] ?? $uCatalog['fingerprint'] ?? ''),
                'mapping_version' => (int)($profileMeta['mapping_version'] ?? 1),
                'codec_version' => '1.0',
                'confidence' => (float)($uMapping['confidence'] ?? 100.0),
                'adapter_family' => (string)($uMapping['adapter_family'] ?? $record['base']),
                'character_slots' => (int)($uCapabilities['character_slots_count'] ?? 5),
                'item_format' => $uCapabilities['item_format'] ?? [],
                'currencies' => $uCapabilities['currencies'] ?? [],
                'kayito_guid' => $guidStatus,
            ],
            'database_mappings' => $mappingGroups,
            'inventory_equipment' => [
                'inventory' => $storageReadiness['inventory'] ?? [],
                'equipment' => $storageReadiness['equipment'] ?? [],
                'item_format' => $uCapabilities['item_format'] ?? [],
            ],
            'warehouse_storage' => [
                'warehouse' => $storageReadiness['warehouse'] ?? [],
                'ext_warehouse' => $storageReadiness['ext_warehouse'] ?? [],
            ],
            'commerce_readiness' => [
                'overall_status' => $commerceReadiness['overall_status'] ?? 'verified',
                'ready_count' => $commerceReadiness['ready_count'] ?? 0,
                'total_count' => $commerceReadiness['total_count'] ?? 0,
                'modules' => $commerceReadiness['modules'] ?? [],
                'operations' => $uCapabilities['operations'] ?? [],
                'serial_allocator' => $uCapabilities['serial_allocator'] ?? [],
                'transaction_safety' => $uCapabilities['transaction_safety'] ?? [],
            ],
            'diagnostics' => [
                'ambiguities' => $uMapping['ambiguities'] ?? [],
                'warnings' => $warnings,
                'disabled_operations' => $disabledOps,
                'schema_fingerprint' => (string)($profileMeta['schema_fingerprint'] ?? $uCatalog['fingerprint'] ?? ''),
                'drift_detected' => (bool)($profileMeta['drift_detected'] ?? false),
                'check_errors' => $profileMeta['last_check_errors'] ?? [],
            ],
            'history_revisions' => [
                'revisions' => array_reverse($profileMeta['revisions'] ?? []),
                'diff_vs_active' => $this->compareDraftToActive($id),
                'diff_vs_committed' => $diffVsCommitted,
            ],
            'manual_overrides' => [
                'override_count' => count($manualList),
                'overrides' => $manualList,
            ],
        ];
    }

    /**
     * Synthesize typed catalog metadata rows from a resolved Server Mode catalog so static profile
     * inspection can run full semantic & capability analysis even without a live SQL connection.
     *
     * @param array<string, mixed> $catalog
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function synthesizeMetadataFromCatalog(array $catalog, string $base): array
    {
        $meta = ['MuOnline' => [], 'Me_MuOnline' => []];
        $seen = ['MuOnline' => [], 'Me_MuOnline' => []];
        $isSpk = $base === 'spk';
        $isKayito = ($this->registered[$base]['inventory_format'] ?? '') === 'kayito97k' || $base === 'kayito97k';

        $addCol = static function(string $conn, string $table, string $col, string $type, int $maxLen, int $nullable = 0) use (&$meta, &$seen) {
            if (isset($seen[$conn][$table][$col])) {
                return;
            }
            $seen[$conn][$table][$col] = true;
            $meta[$conn][] = [
                'table_name' => $table,
                'column_name' => $col,
                'data_type' => $type,
                'max_length' => $maxLen,
                'is_nullable' => $nullable,
            ];
        };

        foreach ($catalog as $tableKey => $group) {
            $conn = $group['connection'];
            $tableName = $group['table']['value'];
            foreach ($group['columns'] as $colKey => $col) {
                $colName = $col['value'];
                $type = 'varchar';
                $maxLen = 10;
                if (in_array($colKey, ['_CLMN_CHR_INV_'], true)) {
                    $type = 'varbinary';
                    $maxLen = $isKayito ? 760 : ($isSpk ? 3776 : 1728);
                } elseif (in_array($colKey, ['_CLMN_CHR_MAGIC_L_', '_CLMN_CHR_QUEST_', '_CLMN_ML_SKILL_', '_CLMN_ENH_SKILL_', '_CLMN_ENH_PASSIVE_'], true)) {
                    $type = 'varbinary';
                    $maxLen = 180;
                } elseif (strpos($colKey, '_STAT_') !== false || strpos($colKey, '_LVL') !== false || strpos($colKey, '_RSTS') !== false || strpos($colKey, '_GRSTS') !== false || strpos($colKey, '_ZEN') !== false || strpos($colKey, '_POINT') !== false || strpos($colKey, '_WCOIN') !== false || strpos($colKey, '_GOBLIN') !== false || strpos($colKey, '_RUUD') !== false || strpos($colKey, '_AT_') !== false || strpos($colKey, '_CONNSTAT') !== false || strpos($colKey, '_BLOCCODE') !== false || strpos($colKey, '_CTLCODE') !== false || strpos($colKey, '_MEMBID_') !== false || strpos($colKey, '_PK_') !== false || strpos($colKey, '_MAP') !== false || strpos($colKey, '_EXP') !== false) {
                    $type = 'int';
                    $maxLen = 4;
                } elseif ($colKey === '_CLMN_EMAIL_') {
                    $type = 'varchar';
                    $maxLen = 50;
                }
                $addCol($conn, $tableName, $colName, $type, $maxLen, 0);
            }
        }
        if ($isKayito) {
            $addCol('Me_MuOnline', 'MEMB_INFO', 'memb___id', 'varchar', 10, 0);
            $addCol('Me_MuOnline', 'MEMB_INFO', 'memb__pwd', 'varchar', 10, 0);
            $addCol('Me_MuOnline', 'MEMB_INFO', 'memb_name', 'varchar', 10, 0);
            $addCol('Me_MuOnline', 'MEMB_INFO', 'sno__numb', 'char', 18, 0);
            $addCol('Me_MuOnline', 'MEMB_INFO', 'mail_addr', 'varchar', 50, 0);
            $addCol('Me_MuOnline', 'MEMB_INFO', 'bloc_code', 'char', 1, 0);
            $addCol('Me_MuOnline', 'MEMB_INFO', 'AccountLevel', 'smallint', 2, 0);
            $addCol('Me_MuOnline', 'MEMB_INFO', 'AccountExpireDate', 'smalldatetime', 4, 0);
            $addCol('Me_MuOnline', 'ZendaWeb_KAYITO_ACCOUNT_IDS', 'MemberID', 'int', 4, 0);
            $addCol('Me_MuOnline', 'ZendaWeb_KAYITO_ACCOUNT_IDS', 'AccountID', 'varchar', 10, 0);
        }
        // Include standard warehouse metadata for capability evaluation
        $addCol('MuOnline', 'warehouse', 'AccountID', 'varchar', 10, 0);
        $addCol('MuOnline', 'warehouse', 'Items', 'varbinary', $isKayito ? 1200 : 3840, 1);
        $addCol('MuOnline', 'warehouse', 'Money', 'int', 4, 1);
        $addCol('MuOnline', 'warehouse', 'pw', 'smallint', 2, 1);
        return $meta;
    }

    private function recordProfileMeta(string $id, string $action, array $draft, array $overrides, string $notes): void
    {
        try {
            $this->config->update('server-mode-profiles', static function (array $meta) use ($id, $action, $draft, $overrides, $notes): array {
                $entry = is_array($meta['profiles'][$id] ?? null) ? $meta['profiles'][$id] : [];
                $version = ((int)($entry['mapping_version'] ?? 0)) + 1;
                $entry['mapping_version'] = $version;
                $entry['updated_at'] = gmdate('Y-m-d\TH:i:s\Z');
                if ($action === 'activated') {
                    $entry['detection_status'] = 'Verified';
                    $entry['last_validation_at'] = gmdate('Y-m-d\TH:i:s\Z');
                } elseif ($action === 'draft_saved' && ($entry['detection_status'] ?? '') === 'Verified') {
                    $entry['detection_status'] = 'Partially Verified';
                }
                $revisions = is_array($entry['revisions'] ?? null) ? $entry['revisions'] : [];
                $revisions[] = [
                    'version' => $version,
                    'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
                    'action' => $action,
                    'draft' => $draft,
                    'overrides' => $overrides,
                    'notes' => $notes,
                ];
                if (count($revisions) > 10) {
                    $revisions = array_slice($revisions, -10);
                }
                $entry['revisions'] = $revisions;
                $meta['profiles'][$id] = $entry;
                return $meta;
            }, ['profiles' => []]);
        } catch (\Throwable $ignored) {}
    }

    private function recordCheckMeta(string $id, array $record, array $checkResult, array $capturedMetadata, bool $isActivation = false): void
    {
        try {
            $ok = !empty($checkResult['ok']);
            $errors = [];
            foreach ($checkResult['groups'] ?? [] as $grp) {
                foreach ($grp['errors'] ?? [] as $err) {
                    $errors[] = $grp['label'] . ': ' . $err;
                }
            }
            $uReport = null;
            if (!empty($capturedMetadata)) {
                try {
                    $discovery = new \WebEngine\Backend\Database\Universal\DiscoveryEngine();
                    $mapper = new \WebEngine\Backend\Database\Universal\SemanticMapper();
                    $detector = new \WebEngine\Backend\Database\Universal\CapabilityDetector();
                    $uCatalog = $discovery->fromMetadata($capturedMetadata);
                    $uMapping = $mapper->map($uCatalog, $record['draft']);
                    $uCaps = $detector->detect($uMapping, $uCatalog);
                    $uReport = [
                        'fingerprint' => (string)($uCatalog['fingerprint'] ?? ''),
                        'capabilities' => $uCaps,
                        'ambiguities' => $uMapping['ambiguities'] ?? [],
                        'warnings' => $uMapping['warnings'] ?? [],
                    ];
                    if ($isActivation && $ok && is_dir(dirname($this->config->cacheFile('universal-schema.cache.json')))) {
                        // The evidence belongs to the configuration it was
                        // produced under, so an activation of a temporary
                        // configuration never replaces the evidence of the
                        // installed deployment.
                        $cache = new \WebEngine\Backend\Database\Universal\SchemaCache($this->config->cacheFile('universal-schema.cache.json'));
                        $cache->write($uReport['fingerprint'], $uMapping, $uCaps, $record['draft'], AutoDraftRuntime::cacheAuthority($this->config));
                        \WebEngine\Backend\Database\Universal\CapabilityRegistry::setActive(new \WebEngine\Backend\Database\Universal\CapabilityRegistry($uCaps));
                    }
                } catch (\Throwable $ignored) {}
            }

            $this->config->update('server-mode-profiles', static function (array $meta) use ($id, $ok, $errors, $uReport): array {
                $entry = is_array($meta['profiles'][$id] ?? null) ? $meta['profiles'][$id] : [];
                $now = gmdate('Y-m-d\TH:i:s\Z');
                $entry['last_validation_at'] = $now;
                $entry['last_scan_at'] = $now;
                $entry['last_check_errors'] = $errors;
                if ($uReport !== null) {
                    $prevFp = (string)($entry['schema_fingerprint'] ?? '');
                    $entry['drift_detected'] = ($prevFp !== '' && $uReport['fingerprint'] !== '' && $prevFp !== $uReport['fingerprint']);
                    $entry['schema_fingerprint'] = $uReport['fingerprint'];
                    $entry['scan_summary'] = $uReport;
                }
                if (!$ok) {
                    $entry['detection_status'] = 'Failed';
                } elseif (!empty($uReport['ambiguities'])) {
                    $entry['detection_status'] = 'Ambiguous';
                } else {
                    $entry['detection_status'] = 'Verified';
                }
                $meta['profiles'][$id] = $entry;
                return $meta;
            }, ['profiles' => []]);
        } catch (\Throwable $ignored) {}
    }
}
