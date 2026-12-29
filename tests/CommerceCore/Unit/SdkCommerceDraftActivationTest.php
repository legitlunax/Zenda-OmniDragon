<?php
declare(strict_types=1);
/**
 * A universal draft that cannot serve commerce must not become the runtime
 * authority without saying so.
 *
 * The draft check used to ignore a missing commerce extension, so an operator
 * could activate a draft and only afterwards discover that the Webshop, the
 * Player Item Market, the Workshop and every warehouse and inventory surface
 * refuse. This suite proves the check reports the gap before activation, and
 * that the activation itself is refused while the deployment still expects
 * commerce to work.
 */
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Database\Universal\Commerce\CommerceGatewayFactory;
use WebEngine\Backend\Database\Universal\Commerce\Presets;

return static function (callable $check, callable $throws): void {
    $site = ['SQL_DB_NAME' => 'SyntheticGame', 'SQL_DB_2_NAME' => 'SyntheticAccounts', 'SQL_USE_2_DB' => true];
    $commerce = Presets::defaults('muemu');
    $commerce['mappings']['account']['table'] = 'SiteAccounts';
    $commerce['mappings']['account']['key'] = 'LoginName';
    $commerce['mappings']['status']['table'] = 'SessionState';
    $commerce['mappings']['status']['key'] = 'LoginName';
    $commerce['mappings']['character']['table'] = 'Heroes';
    $commerce['mappings']['character']['owner'] = 'OwnerLogin';
    $commerce['mappings']['warehouse']['table'] = 'Vaults';
    $commerce['currencies'] = ['ZEN' => ['label' => 'Zen', 'database' => 'game', 'schema' => 'dbo', 'table' => 'Heroes', 'key' => 'Name', 'column' => 'Money', 'owner' => 'character', 'maximum' => 2000000000, 'active' => true]];
    $bindings = [
        'account' => ['_TBL_MI_', 'Me_MuOnline', ['key' => '_CLMN_USERNM_', 'blocked' => '_CLMN_BLOCCODE_', 'personal_id' => '_CLMN_SNONUMBER_']],
        'status' => ['_TBL_MS_', 'Me_MuOnline', ['key' => '_CLMN_MS_MEMBID_', 'online' => '_CLMN_CONNSTAT_']],
        'character' => ['_TBL_CHR_', 'MuOnline', ['key' => '_CLMN_CHR_NAME_', 'owner' => '_CLMN_CHR_ACCID_', 'class' => '_CLMN_CHR_CLASS_', 'level' => '_CLMN_CHR_LVL_', 'binary' => '_CLMN_CHR_INV_', 'money' => '_CLMN_CHR_ZEN_']],
    ];
    $contract = ['version' => 1, 'target' => AutoDraftRuntime::target($site), 'mappings' => [], 'catalog' => [],
        'adapter' => ['name' => 'Synthetic universal', 'commerce_family' => 'unconfigured', 'capabilities' => []],
        'content' => [], 'capabilities' => [], 'limits' => ['character_slots' => 5], 'gens_rank_mode' => 'ordinal'];
    foreach ($bindings as $entity => [$table, $connection, $fields]) {
        $contract['mappings'][$table] = $commerce['mappings'][$entity]['table'];
        $columns = [];
        foreach ($fields as $field => $key) { $contract['mappings'][$key] = $commerce['mappings'][$entity][$field]; $columns[$key] = ['label' => $field]; }
        if ($entity === 'account') foreach (['_CLMN_PASSWD_' => 'PasswordHash', '_CLMN_MEMBID_' => 'AccountNumber'] as $key => $column) { $contract['mappings'][$key] = $column; $columns[$key] = ['label' => $column]; }
        $contract['catalog'][$table] = ['label' => $entity, 'connection' => $connection, 'table' => ['key' => $table], 'columns' => $columns];
    }
    $contract['commerce'] = $commerce;

    // The metadata the draft check reads: every mapped column of every mapped
    // table, with the exact binary geometry the commerce contract declares.
    // The declared storage family is part of the evidence, so each mapped
    // column carries the type its role requires.
    $mapped = CommerceGatewayFactory::fromContract($contract, $site);
    $typeOf = static function (string $key): string {
        $binary = ['_CLMN_CHR_INV_', '_CLMN_CHR_MAGIC_L_', '_CLMN_CHR_QUEST_'];
        $numeric = ['_CLMN_CHR_CLASS_', '_CLMN_CHR_LVL_', '_CLMN_CHR_ZEN_', '_CLMN_MEMBID_',
            '_CLMN_CHR_RSTS_', '_CLMN_CHR_GRSTS_', '_CLMN_CONNSTAT_', '_CLMN_BLOCCODE_'];
        if (in_array($key, $binary, true)) return 'varbinary';
        if (in_array($key, $numeric, true)) return 'int';
        return 'varchar';
    };
    $rows = [];
    // The declared binary geometry: a blob column is exactly its slots wide.
    $geometry = [];
    foreach ($mapped['mappings'] as $entity => $map) {
        if ($entity === 'ext_warehouse' && empty($map['enabled'])) continue;
        $logical = $map['database'] === 'account' ? 'Me_MuOnline' : 'MuOnline';
        if (isset($map['binary']) && is_string($map['binary']) && $map['binary'] !== '') {
            $geometry[$logical . '|' . $map['table'] . '|' . $map['binary']] = $map['slots'] * $mapped['item_bytes'];
        }
    }
    foreach ($contract['catalog'] as $group) {
        $table = $contract['mappings'][$group['table']['key']];
        foreach ($group['columns'] as $key => $column) {
            $name = $contract['mappings'][$key];
            $identity = $group['connection'] . '|' . $table . '|' . $name;
            $rows[$identity] = [
                'connection' => $group['connection'],
                'table_name' => $table,
                'column_name' => $name,
                'data_type' => $typeOf($key),
                'max_length' => $geometry[$identity] ?? 50,
            ];
        }
    }
    foreach ($mapped['mappings'] as $entity => $map) {
        if ($entity === 'ext_warehouse' && empty($map['enabled'])) continue;
        $logical = $map['database'] === 'account' ? 'Me_MuOnline' : 'MuOnline';
        foreach ($map as $field => $name) {
            if (!is_string($name) || $name === '') continue;
            if (in_array($field, ['database', 'schema', 'table', 'slots', 'width', 'height', 'offset', 'enabled', 'normal_slots'], true)) continue;
            $identity = $logical . '|' . $map['table'] . '|' . $name;
            if (isset($rows[$identity])) continue;
            $rows[$identity] = [
                'connection' => $logical,
                'table_name' => $map['table'], 'column_name' => $name,
                'data_type' => $field === 'binary' ? 'varbinary' : 'varchar',
                'max_length' => $field === 'binary' ? $map['slots'] * $mapped['item_bytes'] : 50,
            ];
        }
    }
    $metadata = ['MuOnline' => [], 'Me_MuOnline' => []];
    foreach ($rows as $row) {
        $metadata[$row['connection']][] = [
            'table_name' => $row['table_name'], 'column_name' => $row['column_name'],
            'data_type' => $row['data_type'], 'max_length' => $row['max_length'],
        ];
    }
    $fetch = static function (string $connection) use (&$metadata): array { return $metadata[$connection] ?? []; };

    $directory = sys_get_temp_dir() . '/sdk-commerce-activation-' . bin2hex(random_bytes(8));
    mkdir($directory, 0700);
    try {
        $repo = new Repository($directory);
        $site['game_autodraft']['draft'] = $contract;
        $repo->save('webengine', $site);
        $runtime = new AutoDraftRuntime($repo);

        // 1. A draft that carries the commerce contract passes the check.
        $report = $runtime->check($fetch);
        $check($report['ok'], 'A draft with a reviewed commerce contract passes the check: ' . implode(' | ', $report['errors']));
        $check(!in_array('This draft has no commerce contract.', $report['errors'], true),
            'A draft with a commerce contract reports no commerce gap');

        // 2. A draft without one is refused while the deployment expects commerce.
        $repo->save('commerce-core', ['enabled' => true]);
        $withoutCommerce = $contract;
        unset($withoutCommerce['commerce']);
        $stored = $repo->json('webengine');
        $stored['game_autodraft']['draft'] = $withoutCommerce;
        $repo->save('webengine', $stored);
        $runtime = new AutoDraftRuntime($repo);
        $report = $runtime->check($fetch);
        $check(!$report['ok'], 'A draft without a commerce contract fails the check');
        $check(in_array('This draft has no commerce contract. Import the commerce contract into the draft and check again before activating: the Webshop, the Player Item Market, the Workshop and the warehouse and inventory surfaces cannot resolve a commerce contract without it.', $report['errors'], true),
            'The check names the missing contract and the remedy: ' . implode(' | ', $report['errors']));
        $check(!in_array('Required mappings are missing, ambiguous or use incompatible SQL storage.', $report['errors'], true),
            'The commerce gap is reported on its own, not hidden among mapping errors');

        // 3. Activation is refused, and the active contract is untouched.
        $before = $repo->json('webengine');
        $throws(
            static function () use ($runtime, $fetch): void { $runtime->activate($runtime->revision(), $fetch); },
            'Activation refuses a draft that cannot serve commerce',
            DomainException::class
        );
        $check($repo->json('webengine') === $before,
            'A refused activation leaves the active contract unchanged');

        // 4. A deployment that switched commerce off is warned, not blocked.
        $repo->save('commerce-core', ['enabled' => false]);
        $runtime = new AutoDraftRuntime($repo);
        $report = $runtime->check($fetch);
        $check($report['ok'], 'A deployment with commerce switched off may still activate a commerce-less draft');
        $check(in_array('This draft has no commerce contract. Import the commerce contract into the draft and check again before activating: the Webshop, the Player Item Market, the Workshop and the warehouse and inventory surfaces cannot resolve a commerce contract without it. Commerce is not switched on for this deployment, so this does not block activation.', $report['warnings'], true),
            'The disabled deployment is warned about the commerce gap: ' . implode(' | ', $report['warnings']));

        // 4b. A deployment that never configured commerce is warned, not blocked.
        $repo->save('commerce-core', []);
        $runtime = new AutoDraftRuntime($repo);
        $report = $runtime->check($fetch);
        $check($report['ok'], 'A deployment that never enabled commerce may still activate a commerce-less draft');
        $check(strpos(implode(' | ', $report['warnings']), 'This draft has no commerce contract.') !== false,
            'A deployment that never enabled commerce is still warned about the commerce gap');

        // 5. The commerce contract returns the draft to a clean check.
        $repo->save('commerce-core', ['enabled' => true]);
        $runtime = new AutoDraftRuntime($repo);
        $runtime->stage($contract, $runtime->revision());
        $report = $runtime->check($fetch);
        $check($report['ok'], 'Importing the commerce contract clears the gap: ' . implode(' | ', $report['errors']));
    } finally {
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            if ($item->isDir()) @rmdir($item->getPathname());
            else @unlink($item->getPathname());
        }
        @rmdir($directory);
    }

    // 6. The administration workspace no longer hides the real cause.
    $module = (string)file_get_contents(dirname(__DIR__, 3) . '/admincp/modules/commerce_core.php');
    $check(strpos($module, 'Commerce Core data is unavailable. Check the Core setup and database permissions.') === false,
        'The administration workspace no longer replaces the cause with a generic instruction');
    $check(strpos($module, 'get_class($error)') !== false,
        'The administration workspace names the cause of a failed read');
};
