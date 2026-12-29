<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\Universal\Commerce\CommerceGatewayFactory;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Game\ServerModes;
use WebEngine\Backend\Kernel;

return static function(callable $check, callable $throws): void {
    $directory = sys_get_temp_dir() . '/omni-draft-authority-' . bin2hex(random_bytes(8));
    mkdir($directory, 0700);
    $previousRegistry = CapabilityRegistry::active();
    try {
        $repo = new Repository($directory);
        $runtime = new AutoDraftRuntime($repo);
        $settings = ['server_files'=>'missing-profile'];
        $repo->save('webengine', $settings);
        $check(!$runtime->enabled(), 'An absent active contract preserves the explicit legacy migration path.');
        $settings['game_autodraft'] = ['draft'=>['pending'=>'not activated']];
        $repo->save('webengine', $settings);
        $check(!$runtime->enabled(), 'A staged-only draft does not activate the runtime.');

        // No registered profiles or mapping files exist in this owned temporary root.
        $kernel = new Kernel($directory, $repo);
        $modes = new ServerModes($directory, $repo, []);
        foreach ([null, false, '', [], ['version'=>1]] as $active) {
            $settings['game_autodraft']['active'] = $active;
            $repo->save('webengine', $settings);
            $check($runtime->enabled(), 'A present malformed active value selects validation, never legacy fallback.');
            foreach ([
                static function() use ($runtime): void { $runtime->active(); },
                static function() use ($kernel): void { $kernel->loadGameConfiguration(); },
                static function() use ($modes): void { $modes->adapter(); },
                static function() use ($modes): void { $modes->supports('discovered_only'); },
                static function() use ($repo): void { CommerceGatewayFactory::settings($repo, []); },
            ] as $operation) {
                try {
                    $operation();
                    $check(false, 'Malformed active configuration must reject execution.');
                } catch (DomainException $error) {
                    $check($error->getMessage() === 'Invalid autodraft contract version or target.', 'Consumers reject the active contract before consulting profiles or legacy Commerce settings.');
                }
            }
            $check($repo->json('webengine') === $settings, 'Rejected active configuration is never repaired or deactivated implicitly.');
        }

        $mappings = ['_TBL_MI_'=>'Logins', '_CLMN_USERNM_'=>'Login', '_CLMN_PASSWD_'=>'Secret',
            '_CLMN_MEMBID_'=>'MemberId', '_TBL_MS_'=>'Sessions', '_CLMN_CONNSTAT_'=>'Connected',
            '_TBL_CHR_'=>'Heroes', '_CLMN_CHR_NAME_'=>'HeroName'];
        $catalog = [];
        foreach (['_TBL_MI_'=>['_CLMN_USERNM_','_CLMN_PASSWD_','_CLMN_MEMBID_'],
            '_TBL_MS_'=>['_CLMN_CONNSTAT_'], '_TBL_CHR_'=>['_CLMN_CHR_NAME_']] as $table=>$keys) {
            $columns = [];
            foreach ($keys as $key) $columns[$key] = ['label'=>$key];
            $catalog[$table] = ['label'=>$table, 'connection'=>'MuOnline', 'table'=>['key'=>$table], 'columns'=>$columns];
        }
        $contract = ['version'=>1, 'target'=>AutoDraftRuntime::target($settings), 'mappings'=>$mappings,
            'catalog'=>$catalog, 'adapter'=>['name'=>'Reviewed custom behavior','commerce_family'=>'unconfigured','capabilities'=>[]],
            'content'=>[], 'capabilities'=>[], 'limits'=>['character_slots'=>1], 'gens_rank_mode'=>'ordinal'];
        $settings['game_autodraft']['active'] = $contract;
        $repo->save('webengine', $settings);
        $check($runtime->enabled() && $runtime->active() === $contract, 'A valid profile-free active contract remains readable without activation or metadata queries.');
        $check($modes->adapter() === $contract['adapter'], 'The adapter bridge consumes valid active semantics without a registered profile.');
        $contract['capabilities'] = ['reviewed_read'=>true, 'unapproved_write'=>false];
        $contract['adapter']['capabilities'] = $contract['capabilities'];
        $settings['game_autodraft']['active'] = $contract;
        $repo->save('webengine', $settings);
        CapabilityRegistry::setActive(new CapabilityRegistry(['flags'=>[
            'reviewed_read'=>false, 'unapproved_write'=>true, 'discovered_only'=>true,
        ]]));
        $check($modes->supports('reviewed_read'), 'Discovery cannot veto an explicit active-draft capability at the adapter bridge.');
        $check(!$modes->supports('unapproved_write'), 'Discovery cannot enable a capability explicitly denied by the active draft.');
        $check(!$modes->supports('discovered_only'), 'Discovery-only capabilities cannot extend the active draft.');
        $check(!$modes->supports('unknown'), 'Undeclared active-draft capabilities fail closed instead of inheriting the legacy true default.');
        $check($modes->supports('reviewed_read', 'missing-profile'), 'Explicit inspection of the configured active ID uses the same draft authority.');
        CapabilityRegistry::setActive(null);
        $check($modes->supports('reviewed_read') && !$modes->supports('unknown'), 'Draft capability decisions do not depend on a global discovered registry.');
        $check($repo->json('webengine') === $settings, 'Capability resolution never changes the active contract or settings.');

        $legacyModes = new ServerModes($directory, $repo, [
            'legacy-fixture'=>['name'=>'Legacy fixture', 'capabilities'=>['legacy_denied'=>false]],
        ]);
        CapabilityRegistry::setActive(new CapabilityRegistry(['flags'=>['legacy_unknown'=>false]]));
        $check($legacyModes->supports('legacy_unknown', 'legacy-fixture'), 'Inspection of a different explicit profile retains its adapter defaults rather than the active registry.');
        $check(!$legacyModes->supports('legacy_denied', 'legacy-fixture'), 'Inspection of a different explicit profile preserves its capability denial.');
        unset($settings['game_autodraft']['active']);
        $repo->save('webengine', $settings);
        $check(!$runtime->enabled(), 'Explicitly removing the active key restores inactive selection; validation failures never do.');
        $settings['server_files'] = 'legacy-fixture';
        $repo->save('webengine', $settings);
        $check(!$legacyModes->supports('legacy_unknown'), 'Without an active draft, the configured legacy profile still consults discovered flags.');
        $check($legacyModes->supports('legacy_default'), 'Without an active draft, undeclared legacy capabilities retain their previous default.');
        $settings['game_autodraft'] = 'invalid-container';
        $repo->save('webengine', $settings);
        $throws(static function() use ($runtime): void { $runtime->enabled(); }, 'Malformed draft containers fail closed before runtime selection.', DomainException::class);
    } finally {
        CapabilityRegistry::setActive($previousRegistry);
        foreach (['webengine.json','webengine.json.lock'] as $name) {
            if (is_file($directory . '/' . $name)) unlink($directory . '/' . $name);
        }
        rmdir($directory);
    }
};