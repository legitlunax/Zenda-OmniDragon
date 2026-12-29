<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Database\Universal\Commerce\Presets;

/**
 * The universal draft a commerce suite composes against.
 *
 * Commerce never works by itself: the universal draft is the only authority
 * that sets up and configures commerce. A suite that exercises the commerce
 * runtime therefore has to give the runtime the authority production requires
 * - an activated draft carrying a reviewed commerce contract - instead of the
 * legacy Commerce Core settings.
 */
final class CommerceCoreDraftAuthority
{
    /**
     * Builds a reviewed universal draft that carries a commerce contract.
     *
     * The identifiers come from the draft and the commerce contract is bound
     * to them, exactly as the reviewed import binds them.
     *
     * @return array<string,mixed>
     */
    public static function contract(array $site = []): array
    {
        $commerce = Presets::defaults('muemu');
        // An activated draft that serves commerce: the owner enabled it and
        // turned its subsystems on. The draft owns those switches, so a suite
        // that composes against it sees a working deployment.
        $commerce['enabled'] = true;
        $commerce['subsystems'] = ['storage' => true, 'economy' => true, 'recipes' => true];
        $commerce['mappings']['account']['table'] = 'SiteAccounts';
        $commerce['mappings']['account']['key'] = 'LoginName';
        $commerce['mappings']['status']['table'] = 'SessionState';
        $commerce['mappings']['status']['key'] = 'LoginName';
        $commerce['mappings']['character']['table'] = 'Heroes';
        $commerce['mappings']['character']['owner'] = 'OwnerLogin';
        $commerce['mappings']['warehouse']['table'] = 'Vaults';
        $commerce['currencies'] = ['ZEN' => ['label' => 'Zen', 'database' => 'game', 'schema' => 'dbo',
            'table' => 'Heroes', 'key' => 'Name', 'column' => 'Money', 'owner' => 'character',
            'maximum' => 2000000000, 'active' => true]];

        $bindings = [
            'account' => ['_TBL_MI_', 'Me_MuOnline', ['key' => '_CLMN_USERNM_', 'blocked' => '_CLMN_BLOCCODE_', 'personal_id' => '_CLMN_SNONUMBER_']],
            'status' => ['_TBL_MS_', 'Me_MuOnline', ['key' => '_CLMN_MS_MEMBID_', 'online' => '_CLMN_CONNSTAT_']],
            'character' => ['_TBL_CHR_', 'MuOnline', ['key' => '_CLMN_CHR_NAME_', 'owner' => '_CLMN_CHR_ACCID_', 'class' => '_CLMN_CHR_CLASS_', 'level' => '_CLMN_CHR_LVL_', 'binary' => '_CLMN_CHR_INV_', 'money' => '_CLMN_CHR_ZEN_']],
        ];
        $contract = [
            'version' => 1,
            'target' => AutoDraftRuntime::target($site),
            'mappings' => [],
            'catalog' => [],
            'adapter' => ['name' => 'Synthetic universal', 'commerce_family' => 'unconfigured', 'capabilities' => []],
            'content' => [],
            'capabilities' => [],
            'limits' => ['character_slots' => 5],
            'gens_rank_mode' => 'ordinal',
        ];
        foreach ($bindings as $entity => [$table, $connection, $fields]) {
            $contract['mappings'][$table] = $commerce['mappings'][$entity]['table'];
            $columns = [];
            foreach ($fields as $field => $key) {
                $contract['mappings'][$key] = $commerce['mappings'][$entity][$field];
                $columns[$key] = ['label' => $field];
            }
            if ($entity === 'account') {
                foreach (['_CLMN_PASSWD_' => 'PasswordHash', '_CLMN_MEMBID_' => 'AccountNumber'] as $key => $column) {
                    $contract['mappings'][$key] = $column;
                    $columns[$key] = ['label' => $column];
                }
            }
            $contract['catalog'][$table] = ['label' => $entity, 'connection' => $connection, 'table' => ['key' => $table], 'columns' => $columns];
        }
        $contract['commerce'] = $commerce;
        return $contract;
    }

    /**
     * Stages and activates that draft in the repository.
     *
     * @return array<string,mixed> The activated contract.
     */
    public static function activate(Repository $repository, array $site = []): array
    {
        $stored = $repository->json('webengine');
        $site = array_merge(is_array($stored) ? $stored : [], $site);
        $contract = self::contract($site);
        $site['game_autodraft']['draft'] = $contract;
        $site['game_autodraft']['active'] = $contract;
        $repository->save('webengine', $site);
        return $contract;
    }
}
