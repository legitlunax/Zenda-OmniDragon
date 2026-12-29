<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce\Diagnostics;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Database\Universal\Commerce\MappingValidator;
use WebEngine\Backend\Commerce\Config\Settings;

/**
 * Validates Commerce Core mappings and subsystem configurations against the actual database schema.
 * Operates purely via catalog reads (sys.tables, sys.columns, sys.indexes) - zero gameplay mutations.
 */
final class DatabaseCompatibilityValidator
{
    private SqlConnectionInterface $connection;
    private array $trustedSerialContracts;

    public function __construct(SqlConnectionInterface $connection, array $trustedSerialContracts = [])
    {
        $this->connection = $connection;
        $this->trustedSerialContracts = $trustedSerialContracts;
    }

    public function validate(array $settings): array
    {
        try {
            $mapped = $this->mappedSettings($settings);
        } catch (\DomainException $error) {
            // Invalid drafts are useful diagnostic input, but never activation authority.
            return [
                'ok' => false, 'compatible' => false, 'profile' => $settings['profile'] ?? 'custom',
                'enabled' => !empty($settings['enabled']), 'subsystems' => [],
                'groups' => [['id' => 'configuration', 'label' => 'Configuration structure', 'ok' => false,
                    'connection' => 'MSSQL', 'table' => '', 'errors' => [$error->getMessage()]]],
                'diagnostics' => ['ok' => false, 'read_only' => true, 'checks' => [
                    ['code' => 'configuration.invalid', 'ok' => false, 'message' => $error->getMessage()]]],
                'serial' => ['ok' => false, 'contract_verified'=>false, 'allocation_allowed'=>false, 'override_enabled'=>($settings['allow_unreviewed_serial_allocator']??false)===true, 'override_active'=>false, 'code' => 'serial.contract_unverified'],
                'errors' => [$error->getMessage()], 'warnings' => [],
            ];
        }

        // 2. Fetch schema diagnostics report from the database
        $diagnosticService = new SchemaDiagnosticService($this->connection, $mapped);
        $diagnosticReport = $diagnosticService->inspect();
        $serialReport = $diagnosticService->inspectSerialAllocator($this->trustedSerialContracts);
        $checks = $diagnosticReport['checks'] ?? [];

        // Build index of checks by code for fast lookup
        $checkMap = [];
        foreach ($checks as $chk) {
            $checkMap[$chk['code']] = $chk;
        }

        $collectPrefixErrors = static function (array $prefixes) use ($checks): array {
            $errs = [];
            foreach ($checks as $chk) {
                if (!empty($chk['ok'])) {
                    continue;
                }
                foreach ($prefixes as $prefix) {
                    if ($chk['code'] === $prefix || strpos($chk['code'], $prefix . '.') === 0) {
                        $errs[] = $chk['message'] . ' (' . $chk['code'] . ')';
                        break;
                    }
                }
            }
            return $errs;
        };

        $subsystems = $mapped['subsystems'] ?? [];
        $subsystemResults = [];
        $blockingErrors = [];
        $warnings = [];

        // --- A. Evaluate Storage Subsystem Compatibility ---
        $storagePrefixes = ['server', 'metadata', 'account', 'character', 'warehouse'];
        if (!empty($mapped['mappings']['ext_warehouse']['enabled'])) {
            $storagePrefixes[] = 'ext_warehouse';
        }
        $storageErrors = $collectPrefixErrors($storagePrefixes);
        $storageCompatible = empty($storageErrors) && !empty($checkMap['character.table']['ok']) && !empty($checkMap['warehouse.table']['ok']);
        $storageEnabled = !empty($subsystems['storage']);
        $subsystemResults['storage'] = [
            'enabled' => $storageEnabled,
            'compatible' => $storageCompatible,
            'errors' => $storageErrors,
        ];
        if ($storageEnabled && !$storageCompatible) {
            $blockingErrors[] = 'Storage subsystem requires compatible warehouse and character tables: ' . implode(', ', $storageErrors ?: ['Missing required storage tables.']);
        }

        // --- B. Evaluate Economy Subsystem Compatibility ---
        $economyPrefixes = ['server', 'metadata', 'status', 'offline_activity'];
        foreach ($mapped['currencies'] as $code => $cur) {
            if (!empty($cur['active'])) {
                $economyPrefixes[] = 'currency.' . $code;
            }
        }
        $economyErrors = $collectPrefixErrors($economyPrefixes);
        $economyCompatible = empty($economyErrors) && !empty($checkMap['status.table']['ok']);
        $economyEnabled = !empty($subsystems['economy']);
        $subsystemResults['economy'] = [
            'enabled' => $economyEnabled,
            'compatible' => $economyCompatible,
            'errors' => $economyErrors,
        ];
        if ($economyEnabled && !$economyCompatible) {
            $blockingErrors[] = 'Economy subsystem requires compatible status table and active currencies: ' . implode(', ', $economyErrors ?: ['Missing required status table.']);
        }

        // --- C. Evaluate Recipes Subsystem Compatibility ---
        $recipesErrors = [];
        if (!$storageCompatible) {
            $recipesErrors[] = 'Recipes subsystem requires storage compatibility to synthesize and consume items.';
        }
        if (isset($checkMap['format.writer']) && empty($checkMap['format.writer']['ok'])) {
            $recipesErrors[] = $checkMap['format.writer']['message'] . ' (format.writer)';
        }

        $recipesCompatible = empty($recipesErrors);
        $recipesEnabled = !empty($subsystems['recipes']);
        $subsystemResults['recipes'] = [
            'enabled' => $recipesEnabled,
            'compatible' => $recipesCompatible,
            'errors' => $recipesErrors,
        ];
        if ($recipesEnabled && !$recipesCompatible) {
            $blockingErrors[] = 'Recipes subsystem requires valid storage mappings and writer support: ' . implode(', ', $recipesErrors);
        }

        // If no subsystem is enabled yet (draft check), surface base table/column incompatibilities directly
        $coreEnabled = !empty($mapped['enabled']);
        if (!$storageEnabled && !$economyEnabled && !$recipesEnabled && !$coreEnabled) {
            if (!$storageCompatible) {
                $blockingErrors[] = 'Base storage mappings do not match the database schema: ' . implode(', ', $storageErrors ?: ['Missing required tables.']);
            }
            if (!$economyCompatible) {
                $blockingErrors[] = 'Online status or currency mappings do not match the database schema: ' . implode(', ', $economyErrors ?: ['Missing required status table.']);
            }
        }

        // --- D. Serial Allocator Check ---
        foreach ($diagnosticReport['advisories'] ?? [] as $advisory) {
            // Compatible but weaker than catalog enforcement; never hidden as a pass.
            $warnings[] = $advisory['message'] . ' (' . $advisory['code'] . ')';
        }
        if (empty($serialReport['ok'])) {
            $msg = !empty($serialReport['override_active'])
                ? 'Item serial generation contract is unverified. UNSAFE override permits allocation at the contract gate without concurrency assurance; other write gates still apply.'
                : 'Item serial generation contract is unverified. New item synthesis/drops remain blocked at the contract gate; existing item storage and marketplace transfers remain supported.';
            if (!empty($serialReport['definition_hash'])) {
                $msg .= ' (Procedure ' . ($serialReport['procedure'] ?? 'allocator') . ' detected; SHA-256: ' . $serialReport['definition_hash'] . ')';
            }
            $warnings[] = $msg;
        }

        // --- E. Global Core Activation Check ---
        if ($coreEnabled) {
            if (!empty($diagnosticReport['read_only']) || empty($diagnosticReport['ok'])) {
                $blockingErrors[] = 'Core mutations cannot be enabled: overall schema diagnostic report is not clean.';
            }
            if (empty($mapped['format_verified'])) {
                $blockingErrors[] = 'Core mutations require format_verified to be true with tested vendor evidence.';
            }
        }

        // --- F. Build Structured Mapping Groups for AdminCP UI ---
        $groups = [];
        $entityLabels = [
            'account' => 'Account Identity',
            'status' => 'Online Status & Disconnect Grace',
            'character' => 'Character & Inventory Storage',
            'warehouse' => 'Primary Warehouse Storage',
            'ext_warehouse' => 'Additional Vault Storage',
        ];
        foreach ($entityLabels as $kind => $label) {
            $map = $mapped['mappings'][$kind] ?? null;
            if (!is_array($map)) {
                continue;
            }
            if ($kind === 'ext_warehouse' && empty($map['enabled'])) {
                continue;
            }
            $dbName = ($map['database'] ?? 'game') === 'account' ? $mapped['account_database'] : $mapped['game_database'];
            $errs = $collectPrefixErrors([$kind]);
            $groups[] = [
                'id' => $kind,
                'label' => $label,
                'connection' => $dbName . ' (' . ($map['database'] ?? 'game') . ')',
                'table' => ($map['schema'] ?? 'dbo') . '.' . ($map['table'] ?? ''),
                'ok' => empty($errs) && !empty($checkMap[$kind . '.table']['ok']),
                'errors' => $errs,
            ];
        }
        foreach ($mapped['currencies'] as $code => $cur) {
            if (empty($cur['active'])) {
                continue;
            }
            $dbName = ($cur['database'] ?? 'game') === 'account' ? $mapped['account_database'] : $mapped['game_database'];
            $isNative = !empty($cur['is_native']) || $code === 'ZEN' || $code === 'CHAR_ZEN';
            $curErrs = $collectPrefixErrors(['currencies.' . $code, 'currency.' . $code]);
            $label = $isNative ? ('Native Currency: ' . $code) : ('Backend Currency: ' . (!empty($cur['title']) ? $cur['title'] . ' (' . $code . ')' : $code));
            $groups[] = [
                'id' => 'currency.' . $code,
                'label' => $label,
                'connection' => $dbName . ' (' . ($cur['database'] ?? 'game') . ')',
                'table' => ($cur['schema'] ?? 'dbo') . '.' . ($cur['table'] ?? '') . ' (' . ($cur['column'] ?? '') . ')',
                'ok' => empty($curErrs),
                'errors' => $curErrs,
            ];
        }
        $writerOk = !empty($checkMap['format.writer']['ok']);
        $groups[] = [
            'id' => 'codec',
            'label' => 'Binary Item Codec (' . $mapped['codec'] . ', ' . $mapped['item_bytes'] . ' bytes)',
            'connection' => 'Profile: ' . $mapped['profile'],
            'table' => 'Inventory (' . ($mapped['mappings']['character']['slots'] * $mapped['item_bytes']) . 'B) / Warehouse (' . ($mapped['mappings']['warehouse']['slots'] * $mapped['item_bytes']) . 'B)',
            'ok' => $writerOk && !empty($checkMap['character.binary']['ok']) && !empty($checkMap['warehouse.binary']['ok']),
            'errors' => array_values(array_filter([
                !$writerOk ? ($checkMap['format.writer']['message'] ?? 'Unsupported writer') : null,
                empty($checkMap['character.binary']['ok']) ? ($checkMap['character.binary']['message'] ?? 'Inventory binary length mismatch') : null,
                empty($checkMap['warehouse.binary']['ok']) ? ($checkMap['warehouse.binary']['message'] ?? 'Warehouse binary length mismatch') : null,
            ])),
        ];

        $isCompatible = empty($blockingErrors);

        return [
            'ok' => $isCompatible && !empty($diagnosticReport['ok']),
            'compatible' => $isCompatible,
            'profile' => $mapped['profile'],
            'enabled' => $coreEnabled,
            'subsystems' => $subsystemResults,
            'groups' => $groups,
            'diagnostics' => $diagnosticReport,
            'serial' => $serialReport,
            'errors' => $blockingErrors,
            'warnings' => $warnings,
        ];
    }

    /**
     * The operator-facing review of the serial allocator contract.
     *
     * The settings are mapped exactly as the compatibility check maps them, so
     * the review cannot describe a different deployment than the check does.
     */
    public function serialContractReview(array $settings): array
    {
        try {
            $mapped = $this->mappedSettings($settings);
        } catch (\DomainException $error) {
            return [
                'ok' => false, 'code' => 'configuration.invalid',
                'mismatch' => 'configuration', 'message' => $error->getMessage(),
                'procedure' => '', 'definition_hash' => null, 'definition' => null,
                'configured' => [], 'reviewed' => [], 'candidate' => null, 'registry_snippet' => '',
            ];
        }
        $service = new SchemaDiagnosticService($this->connection, $mapped);
        return $service->reviewSerialAllocator($this->trustedSerialContracts);
    }

    /**
     * The settings this deployment would run with.
     *
     * One place, so the compatibility check and the operator review read the
     * same profile, the same mappings and the same allocator.
     */
    private function mappedSettings(array $settings): array
    {
        if (empty($settings['game_database']) || !is_string($settings['game_database'])) {
            $settings['game_database'] = 'MuOnline';
        }
        if (empty($settings['account_database']) || !is_string($settings['account_database'])) {
            $settings['account_database'] = $settings['game_database'];
        }
        $validated = Settings::validate(array_intersect_key($settings, Settings::defaults()));
        return MappingValidator::validate(array_replace($settings, $validated));
    }

    public function assertCompatible(array $settings): void
    {
        $result = $this->validate($settings);
        if (!$result['compatible']) {
            throw new \DomainException('Commerce Core database compatibility validation failed: ' . implode('; ', $result['errors']));
        }
    }
}
