<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Database\Universal\UniversalDatabaseManager;

return static function(callable $check, callable $throws): void {
    $directory = sys_get_temp_dir() . '/universal-lifecycle-' . bin2hex(random_bytes(8));
    mkdir($directory, 0700, true);
    $previousRegistry = CapabilityRegistry::active();
    try {
        $config = new Repository($directory);
        $config->save('webengine', ['universal_database' => ['manual_overrides' => []]]);
        $manager = new UniversalDatabaseManager(new ConnectionProvider($config, false), $config, $directory . '/schema.json');
        $metadata = ['MuOnline' => []];
        $tables = [
            'MEMB_INFO' => ['memb___id' => 'varchar', 'memb__pwd' => 'varchar', 'mail_addr' => 'varchar'],
            'MEMB_STAT' => ['memb___id' => 'varchar', 'ConnectStat' => 'int'],
            'AccountCharacter' => ['Id' => 'varchar', 'GameID1' => 'varchar', 'GameID2' => 'varchar', 'GameID3' => 'varchar', 'GameID4' => 'varchar', 'GameID5' => 'varchar'],
            'Character' => ['AccountID' => 'varchar', 'Name' => 'varchar', 'Class' => 'int', 'cLevel' => 'int', 'Money' => 'int', 'LevelUpPoint' => 'int', 'Strength' => 'int', 'Dexterity' => 'int', 'Vitality' => 'int', 'Energy' => 'int', 'ResetCount' => 'int', 'Resets' => 'int'],
        ];
        foreach ($tables as $table => $columns) {
            foreach ($columns as $column => $type) {
                $metadata['MuOnline'][] = ['table_name' => $table, 'column_name' => $column, 'data_type' => $type, 'max_length' => $type === 'int' ? 4 : 50];
            }
        }
        $metadata['MuOnline'][] = ['table_name' => 'Character', 'column_name' => 'GrandResets', 'data_type' => 'int', 'max_length' => 4];
        $initial = $manager->sync($metadata);
        $check($initial['ready'] && !$initial['from_cache'], 'Synthetic required domains produce a fresh mapping');
        $check($manager->sync($metadata)['from_cache'], 'Unchanged schema and overrides reuse the cache');

        $overrides = ['_CLMN_CHR_RSTS_' => 'Resets', '_CLMN_CHR_GRSTS_' => 'GrandResets'];
        $config->save('webengine', ['universal_database' => ['manual_overrides' => $overrides]]);
        $changed = $manager->sync($metadata);
        $check(!$changed['from_cache'], 'Saved override changes rebuild an otherwise identical schema');
        $check($changed['mapping']['constants']['_CLMN_CHR_RSTS_'] === 'Resets', 'Saved reset-column override reaches runtime mapping');
        $check($manager->cache()->read()['manual_overrides'] == $overrides, 'Effective saved overrides are recorded in cache');
        $check($manager->sync($metadata)['from_cache'], 'Unchanged saved overrides reuse the rebuilt cache');
        $config->save('webengine', ['universal_database' => ['manual_overrides' => array_reverse($overrides, true)]]);
        $check($manager->sync($metadata)['from_cache'], 'Override key ordering does not force a schema rebuild');
        $freshConfig = new Repository($directory);
        $freshManager = new UniversalDatabaseManager(new ConnectionProvider($freshConfig, false), $freshConfig, $directory . '/schema.json');
        $check($freshManager->sync($metadata)['from_cache'], 'A new manager reuses matching persisted schema and overrides');

        $explicit = ['_CLMN_CHR_RSTS_' => 'ResetCount'];
        $explicitReport = $manager->sync($metadata, $explicit);
        $check($explicitReport['mapping']['constants']['_CLMN_CHR_RSTS_'] === 'ResetCount', 'Explicit overrides take precedence over saved overrides');
        $check($manager->sync($metadata, $explicit)['from_cache'], 'Identical explicit overrides can reuse the cache');
        $check(!$manager->sync($metadata)['from_cache'], 'Returning to saved overrides rebuilds an explicit-override cache');

        $config->save('webengine', ['universal_database' => ['manual_overrides' => []]]);
        $check(!$manager->sync($metadata)['from_cache'], 'Removing saved overrides invalidates their cached mapping');
        $oldDataAccess = $manager->dataAccess();

        $broken = ['MuOnline' => array_values(array_filter($metadata['MuOnline'], static function(array $column): bool {
            return $column['table_name'] !== 'MEMB_STAT';
        }))];
        $preview = $manager->inspect($broken);
        $check(!$preview['ready'] && $manager->dataAccess() === $oldDataAccess, 'Read-only inspection does not replace active runtime state');
        $check($manager->cache()->read() !== null, 'Read-only inspection preserves the active cache');
        $failed = $manager->sync($broken);
        $check(!$failed['ready'] && $failed['drifted'], 'Loss of a required domain reports unsuccessful schema drift');
        $check($manager->cache()->read() === null, 'Unsuccessful rescan removes the previous ready cache');
        $check(!is_file($manager->cache()->path()), 'Stale schema cache is removed from disk');
        $check($manager->bootFromCache(false) === null, 'An unsuccessful rescan cannot reboot the previous ready registry');
        $check($manager->dataAccess() !== $oldDataAccess, 'Unsuccessful rescan discards the previous runtime data-access instance');
        $check($manager->dataAccess()->mapping() === $failed['mapping'], 'Runtime retains the newly inspected mapping rather than stale metadata');
        $check(CapabilityRegistry::active() === $failed['registry'], 'Active capabilities match the unsuccessful rescan');

        $recovered = $manager->sync($metadata);
        $check($recovered['ready'] && !$recovered['from_cache'], 'Restored required schema rebuilds a fresh cache');
        $check($manager->sync($metadata)['from_cache'], 'Recovered mapping supports ordinary cache reuse');
    } finally {
        CapabilityRegistry::setActive($previousRegistry);
        foreach (new DirectoryIterator($directory) as $file) {
            if (!$file->isDot() && $file->isFile()) unlink($file->getPathname());
        }
        rmdir($directory);
    }
};