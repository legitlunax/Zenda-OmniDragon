<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Database\Universal\SemanticMapper;
use WebEngine\Backend\Database\Universal\UniversalDataAccess;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Game\ServerModes;

/** Exported catalogs only; synthetic settings, no activation or database connections. */
return static function(callable $check, callable $throws): void {
    $root = dirname(__DIR__, 3);
    $directory = sys_get_temp_dir() . '/omni-projection-parity-' . bin2hex(random_bytes(8));
    mkdir($directory, 0700);
    try {
        $webengine = [];
        require $root . '/includes/config/compatibility.php';
        $registered = $webengine['file_compatibility'];
        $config = new Repository($directory);
        $settings = ['server_files'=>'xteam','SQL_DB_HOST'=>'fixture','SQL_DB_PORT'=>'1433',
            'SQL_DB_NAME'=>'GameFixture','SQL_DB_2_NAME'=>'AccountFixture','SQL_USE_2_DB'=>true,
            'SQL_PASSWORD_ENCRYPTION'=>'none','username_max_len'=>10,'password_max_len'=>10];
        $config->save('webengine', $settings);
        $previousRegistry = CapabilityRegistry::active();
        $modes = new ServerModes($root, $config, $registered);
        $specs = SemanticMapper::domainSpecifications();
        $connections = 0;
        $provider = new ConnectionProvider($config, false, static function() use (&$connections): dB {
            ++$connections;
            throw new LogicException('Projection parity cannot open databases.');
        });
        foreach (array_keys($registered) as $variant) {
            $contract = $modes->exportAutoDraft($variant);
            $projection = AutoDraftRuntime::readProjection($contract);
            $groups = [];
            foreach ($contract['catalog'] as $group) $groups[$group['table']['key']] = $group;
            foreach (['account','online_status','account_character','character'] as $domain) {
                $spec = $specs[$domain];
                $group = $groups[$spec['constant']] ?? null;
                $projected = $projection['mapping']['domains'][$domain];
                $check($projected['table'] === ($contract['mappings'][$spec['constant']] ?? null), $variant . ': ' . $domain . ' preserves exported table.');
                $check($projected['connection'] === ($group['connection'] ?? null), $variant . ': ' . $domain . ' preserves exported routing.');
                foreach ($spec['columns'] as $role=>$column) {
                    $key = $column['constant'] ?? null;
                    $present = $key !== null && isset($group['columns'][$key]);
                    $check($projected['columns'][$role] === ['status'=>$present ? 'matched' : 'missing',
                        'column'=>$present ? $contract['mappings'][$key] : null], $variant . ': ' . $domain . '.' . $role . ' preserves catalog ownership or explicit absence.');
                }
            }
            $sdk = new UniversalDataAccess($provider, $projection['mapping'], new CapabilityRegistry());
            $descriptor = $sdk->readDescriptor('character','_TBL_CHR_','WrongCharacters','Me_MuOnline',[
                'name'=>['_CLMN_CHR_NAME_','WrongName'], 'account_id'=>['_CLMN_CHR_ACCID_','WrongOwner']]);
            $check($descriptor['columns']['account_id'] === '[' . $contract['mappings']['_CLMN_CHR_ACCID_'] . ']', $variant . ': SDK uses exported ownership, not a guessed account key.');
            $check($projection['contract_revision'] === Repository::revisionOf($contract), $variant . ': full contract identity survives export.');

            // Custom identifiers must not depend on the exporting vendor or table aliases.
            $renamed = $contract;
            foreach ($renamed['mappings'] as $key=>$value) $renamed['mappings'][$key] = 'Custom' . substr($key, 1, -1);
            unset($renamed['provenance']);
            foreach ([true, false] as $twoDatabases) {
                $routing = $settings;
                $routing['SQL_USE_2_DB'] = $twoDatabases;
                $config->save('webengine', $routing);
                $renamed['target'] = AutoDraftRuntime::target($routing);
                $customProjection = AutoDraftRuntime::readProjection($renamed);
                $customSdk = new UniversalDataAccess($provider, $customProjection['mapping'], new CapabilityRegistry());
                foreach (['account','online_status','account_character','character'] as $domain) {
                    $tableKey = $specs[$domain]['constant'];
                    $group = $groups[$tableKey] ?? null;
                    if ($group === null) continue;
                    $read = $customSdk->readDescriptor($domain,$tableKey,'WrongTable','MuOnline',[]);
                    $database = $twoDatabases && $group['connection'] === 'Me_MuOnline' ? 'AccountFixture' : 'GameFixture';
                    $check($read['table'] === '[' . $database . '].[dbo].[' . $renamed['mappings'][$tableKey] . ']', $variant . ': renamed ' . $domain . ' qualification with ' . ($twoDatabases ? 'two databases.' : 'one database.'));
                    $check($read['connection'] === $group['connection'], $variant . ': logical routing is retained even when physical databases coincide.');
                }
            }
            $config->save('webengine', $settings);
            $unsupported = $contract;
            foreach ($unsupported['catalog'] as &$group) {
                if ($group['table']['key'] === '_TBL_CHR_') $group['schema'] = 'custom';
            }
            unset($group);
            $throws(static function() use ($unsupported): void { AutoDraftRuntime::readProjection($unsupported); }, $variant . ': non-dbo schema requires contract evolution, not silent rewriting.', DomainException::class);
            $represented = [];
            foreach (['account','online_status','account_character','character'] as $domain) {
                $spec = $specs[$domain];
                if (!isset($groups[$spec['constant']])) continue;
                $represented[$spec['constant']] = true;
                foreach ($spec['columns'] as $column) {
                    $key = $column['constant'] ?? null;
                    if ($key !== null && isset($groups[$spec['constant']]['columns'][$key])) $represented[$key] = true;
                }
            }
            $check($projection['unprojected_keys'] === array_keys(array_diff_key($contract['mappings'], $represented)), $variant . ': every non-core mapping stays explicitly unprojected.');
        }
        $check($connections === 0, 'All registered variant descriptors remain connection-free.');
        $check(CapabilityRegistry::active() === $previousRegistry, 'Parity fixtures do not install global capabilities.');
        $check(!isset($config->json('webengine')['game_autodraft']), 'Parity exports never stage or activate a draft.');
    } finally {
        foreach (['webengine.json','webengine.json.lock'] as $file) if (is_file($directory . '/' . $file)) unlink($directory . '/' . $file);
        rmdir($directory);
    }
};