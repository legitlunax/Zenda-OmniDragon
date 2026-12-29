<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\DraftCreator;
use WebEngine\Backend\Game\ServerModes;

require_once __DIR__.'/SetupAccounts.php';
require_once __DIR__.'/SetupRuntime.php';

/** Installer discovery stages JSON data only; final setup owns configuration writes. */
final class SetupDetection
{
    private string $root;
    private array $registered;
    private array $catalogs;
    private ServerModes $modes;

    public function __construct(string $root, array $registered)
    {
        $this->root = $root; $this->registered = $registered;
        $this->modes = new ServerModes($root, new Repository($root.'/includes/config'), $registered);
        $this->catalogs = $this->modes->detectionCatalogs();
    }

    public function detect(array $connections, array $settings, string $baseHint = ''): array
    {
        $metadata = $this->metadata($connections);
        $result = $this->modes->detectMetadata($metadata, $baseHint);
        if (is_file($this->root . '/includes/backend/src/Database/Universal/DiscoveryEngine.php')) {
            $uCatalog = (new \WebEngine\Backend\Database\Universal\DiscoveryEngine())->fromMetadata($metadata);
            $uMapping = (new \WebEngine\Backend\Database\Universal\SemanticMapper())->map($uCatalog);
            $uCapabilities = (new \WebEngine\Backend\Database\Universal\CapabilityDetector())->detect($uMapping, $uCatalog);
            $result['universal_fingerprint'] = $uCatalog['fingerprint'] ?? '';
            $result['universal_capabilities'] = $uCapabilities;
        }
        $result['patch'] = []; $result['ready'] = false; $result['pending_account_addon'] = false;
        // Preserve compatible committed mappings, including pending edits to their drafts.
        $id = $settings['server_files'] ?? '';
        $existing = $settings['server_modes']['profiles'][$id] ?? null;
        if ($baseHint === '' && is_array($existing) && !empty($existing['activated'])) {
            try {
                $mapping = SetupAccounts::mappings($this->root, $settings, $this->registered);
                $this->assertMapping($metadata, $settings, $mapping, false);
                $base = $existing['base']; $catalog = $this->mappedCatalog($base, $mapping);
                $result = array_replace($result, (new DraftCreator())->detect([$base=>$catalog], $metadata, $base));
                $result['mappings'] = $mapping; $result['patch'] = ['server_files'=>$id, 'server_modes'=>$settings['server_modes']];
                $result['ready'] = true; return $result;
            } catch (DomainException $ignored) { /* Changed target: use current catalog evidence. */ }
        }
        $base = $result['base'];
        if ($base === '') return $result;
        $mapping = $result['mappings'];
        $pending = false;
        if ($base === 'kayito97k' && !$result['complete']) {
            // Native Kayito has no numeric website identity. Retain the real addon view
            // destination; never substitute MEMB_INFO or fabricate a native memb_guid.
            foreach (['_TBL_MI_','_TBL_VIP_'] as $tableKey) {
                $mapping[$tableKey] = $this->catalogs[$base]['groups'][$tableKey]['table']['default'];
            }
            $candidate = $this->modes->detectedProfilePatch($settings, $base, $mapping);
            try {
                $this->assertMapping($metadata, array_replace($settings, $candidate), $mapping, true);
                $pending = true;
            } catch (DomainException $ignored) { return $result; }
        }
        if (!$result['complete'] && !$pending) return $result;
        $patch = $this->modes->detectedProfilePatch($settings, $base, $mapping);
        $this->assertMapping($metadata, array_replace($settings, $patch), $mapping, $pending);
        $result['mappings'] = $mapping; $result['patch'] = $patch; $result['ready'] = true;
        $result['pending_account_addon'] = $pending;
        if ($pending) {
            foreach ($result['groups'] as &$group) if ($group['label'] === $this->catalogs[$base]['groups']['_TBL_MI_']['label'] || $group['label'] === $this->catalogs[$base]['groups']['_TBL_VIP_']['label']) {
                $group['table'] = $mapping['_TBL_MI_']; $group['status'] = 'missing';
            }
            unset($group);
            $result['warnings'][] = 'The native Kayito layout was detected. Its website account identity view is pending the separate Website schemas step; native account tables remain unchanged.';
        }
        return $result;
    }

    /** Fresh exact-name validation prevents stale detection from authorizing later setup writes. */
    public function validate(array $connections, array $settings, bool $allowPendingAccountAddon = false): void
    {
        $mapping = SetupAccounts::mappings($this->root, $settings, $this->registered);
        $this->assertMapping($this->metadata($connections), $settings, $mapping, $allowPendingAccountAddon);
    }

    private function metadata(array $connections): array
    {
        $metadata = []; $read = [];
        try {
            foreach (['MuOnline','Me_MuOnline'] as $logical) {
                $database = $connections[$logical] ?? null;
                if (!is_object($database) || !is_callable([$database,'fetchAllOrFail'])) throw new RuntimeException('Missing setup connection.');
                $key = spl_object_hash($database);
                if (!isset($read[$key])) $read[$key] = ServerModes::readMetadata($database);
                $metadata[$logical] = $read[$key];
                foreach ($read[$key] as $row) {
                    if (!is_array($row) || !isset($row['table_name'], $row['column_name'])
                        || !preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', (string)$row['table_name'])
                        || !preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', (string)$row['column_name'])) {
                        throw new DomainException('Invalid database catalog metadata.');
                    }
                }
            }
            // Enforce the detector's bounded identifier/duplicate-row checks as well.
            (new DraftCreator())->detect($this->catalogs, $metadata);
        } catch (Throwable $error) {
            if ($error instanceof DomainException) throw $error;
            throw new DomainException('Database discovery failed. Check the selected game/account databases and metadata permissions. No configuration was saved.', 0, $error);
        }
        return $metadata;
    }

    private function mappedCatalog(string $base, array $mapping): array
    {
        if (!isset($this->catalogs[$base])) throw new DomainException('The selected database adapter has no editable catalog.');
        $catalog = $this->catalogs[$base];
        foreach ($catalog['groups'] as &$group) {
            $group['table']['default'] = $group['table']['value'] = $mapping[$group['table']['key']];
            foreach ($group['columns'] as $key=>&$column) $column['default'] = $column['value'] = $mapping[$key];
            unset($column);
        }
        unset($group); return $catalog;
    }

    private function assertMapping(array $metadata, array $settings, array $mapping, bool $allowPending): void
    {
        $id = $settings['server_files'] ?? '';
        $base = $settings['server_modes']['profiles'][$id]['base'] ?? $id;
        if (!isset($this->catalogs[$base])) throw new DomainException('The selected database adapter has no editable catalog.');
        $tables = [];
        foreach ($metadata as $logical=>$rows) foreach ($rows as $row) $tables[$logical][$row['table_name']][$row['column_name']] = true;
        $pending = $allowPending && $base === 'kayito97k' && !isset($tables['Me_MuOnline']['ZendaWeb_KAYITO_ACCOUNTS']);
        if ($base === 'kayito97k') {
            $effective = SetupRuntime::effective($settings);
            if (!empty($effective['SQL_USE_2_DB']) && ($effective['SQL_DB_2_NAME'] ?? null) !== ($effective['SQL_DB_NAME'] ?? null)) throw new DomainException('The Kayito adapter requires account and game tables in the same selected database.');
        }
        foreach ($this->catalogs[$base]['groups'] as $key=>$group) {
            $table = $mapping[$key]; $logical = $group['connection'];
            $deferred = $pending && in_array($key, ['_TBL_MI_','_TBL_VIP_'], true);
            if ($deferred) {
                if ($table !== 'ZendaWeb_KAYITO_ACCOUNTS') throw new DomainException('Kayito website identities require the reviewed account view.');
                $table = 'MEMB_INFO';
            }
            if (!isset($tables[$logical][$table])) throw new DomainException('Detected table dbo.'.$table.' is missing from the selected '.$logical.' database. Retest database discovery.');
            foreach ($group['columns'] as $field=>$definition) {
                if ($deferred && $field === '_CLMN_MEMBID_' && $mapping[$field] === 'memb_guid') continue;
                if ($deferred && $mapping[$field] !== $definition['default']) throw new DomainException('The pending Kayito account addon requires native account field names.');
                if (!isset($tables[$logical][$table][$mapping[$field]])) throw new DomainException('Detected column dbo.'.$table.'.'.$mapping[$field].' is missing from the selected '.$logical.' database. Retest database discovery.');
            }
        }
        $catalog = $this->mappedCatalog($base, $mapping);
        if ($pending) foreach (['_TBL_MI_','_TBL_VIP_'] as $key) {
            $catalog['groups'][$key]['table']['default'] = $catalog['groups'][$key]['table']['value'] = 'MEMB_INFO';
            unset($catalog['groups'][$key]['columns']['_CLMN_MEMBID_']);
        }
        $typed = (new DraftCreator())->detect([$base=>$catalog], $metadata, $base);
        if (!$typed['complete']) throw new DomainException('A detected field has an incompatible SQL storage type or ambiguous mapping. Retest database discovery.');
    }

}
