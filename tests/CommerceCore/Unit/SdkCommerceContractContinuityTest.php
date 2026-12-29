<?php
declare(strict_types=1);
/**
 * A reviewed commerce contract must survive a replacement universal draft.
 *
 * The commerce extension is reviewed data bound to the universal mappings. A
 * draft replacement that silently dropped it would leave the Webshop, the
 * Player Item Market, the Workshop and every warehouse and inventory surface
 * without a commerce contract, with no explanation. This suite proves the
 * draft owner carries the reviewed extension when the replacement still
 * accepts it, and refuses the replacement with a named reason when it does
 * not.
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

    $directory = sys_get_temp_dir() . '/sdk-commerce-continuity-' . bin2hex(random_bytes(8));
    mkdir($directory, 0700);
    try {
        $repo = new Repository($directory);
        $site['game_autodraft']['draft'] = $contract;
        $repo->save('webengine', $site);
        $runtime = new AutoDraftRuntime($repo);

        // 1. A replacement draft keeps the reviewed commerce contract.
        $replacement = $contract;
        unset($replacement['commerce']);
        $replacement['adapter']['name'] = 'Replacement universal';
        $runtime->stage($replacement, $runtime->revision());
        $stored = $repo->json('webengine')['game_autodraft']['draft'];
        $check(is_array($stored['commerce'] ?? null),
            'A replacement draft keeps the reviewed commerce contract');
        $check(($stored['commerce']['mappings']['character']['owner'] ?? '') === 'OwnerLogin',
            'The kept commerce contract keeps its reviewed identifiers');
        $check(($stored['adapter']['name'] ?? '') === 'Replacement universal',
            'The replacement draft itself is staged');

        // 2. A replacement that cannot keep the reviewed contract is refused,
        //    and the stored draft is left exactly as it was.
        $conflicting = $replacement;
        $conflicting['mappings']['_TBL_CHR_'] = 'DifferentHeroes';
        $before = $repo->json('webengine');
        $throws(
            static function () use ($runtime, $conflicting): void { $runtime->stage($conflicting, $runtime->revision()); },
            'A replacement that cannot keep the reviewed commerce contract is refused',
            DomainException::class
        );
        $check($repo->json('webengine') === $before,
            'A refused replacement leaves the stored draft unchanged');

        // 3. The active contract is a preservation source when the draft lost it.
        $active = $repo->json('webengine');
        $active['game_autodraft']['active'] = $contract;
        $active['game_autodraft']['draft'] = $contract;
        unset($active['game_autodraft']['draft']['commerce']);
        $repo->save('webengine', $active);
        $runtime = new AutoDraftRuntime($repo);
        $runtime->stage($contract, $runtime->revision());
        $stored = $repo->json('webengine')['game_autodraft']['draft'];
        $check(is_array($stored['commerce'] ?? null),
            'The active contract keeps a commerce contract that the draft lost');
        $check(($stored['commerce']['mappings']['character']['owner'] ?? '') === 'OwnerLogin',
            'The contract carried from the active one keeps its reviewed identifiers');

        // 4. A fresh installation with no reviewed contract anywhere stages cleanly.
        $bare = $repo->json('webengine');
        unset($bare['game_autodraft']['draft'], $bare['game_autodraft']['active']);
        $repo->save('webengine', $bare);
        $runtime = new AutoDraftRuntime($repo);
        $fresh = $contract;
        unset($fresh['commerce']);
        $runtime->stage($fresh, $runtime->revision());
        $stored = $repo->json('webengine')['game_autodraft']['draft'];
        $check(!is_array($stored['commerce'] ?? null),
            'A fresh draft without a reviewed commerce contract stages unchanged');

        // 5. A contract without the extension is refused, and the refusal names
        //    the remedy and the surfaces it blocks.
        $missing = $contract;
        unset($missing['commerce']);
        $message = '';
        try {
            CommerceGatewayFactory::fromContract($missing, $site);
        } catch (\DomainException $error) {
            $message = $error->getMessage();
        }
        $check(strpos($message, 'Missing Universal SDK commerce contract.') === 0,
            'The refusal names the missing commerce contract');
        $check(strpos($message, 'Import the commerce contract into the universal draft') !== false,
            'The refusal names the remedy');
        $check(strpos($message, 'Webshop') !== false && strpos($message, 'Player Item Market') !== false
            && strpos($message, 'Workshop') !== false && strpos($message, 'warehouse and inventory') !== false,
            'The refusal names the surfaces the commerce contract unblocks');

        // 6. The carry is refused, not guessed, when the extension no longer fits.
        $carried = null;
        $reason = '';
        [$carried, $reason] = CommerceGatewayFactory::tryCarryExtension(
            $conflicting,
            [['commerce' => $commerce]],
            $site
        );
        $check($reason !== null, 'A replacement that cannot keep the extension is reported with a reason');
        $check(strpos($reason, 'Stage the commerce contract again') !== false,
            'The reported reason names the action the operator must take');
        $check(!is_array($carried['commerce'] ?? null),
            'A refused carry never leaves a half-applied extension behind');

        // 7. A compatible replacement carries the extension without complaint.
        [$carried, $reason] = CommerceGatewayFactory::tryCarryExtension(
            $replacement,
            [['commerce' => $commerce]],
            $site
        );
        $check($reason === null, 'A compatible replacement carries the extension');
        $check(($carried['commerce']['mappings']['character']['owner'] ?? '') === 'OwnerLogin',
            'The carried extension keeps its reviewed identifiers');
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
};
