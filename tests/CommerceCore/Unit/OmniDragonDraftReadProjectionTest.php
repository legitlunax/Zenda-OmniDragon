<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Database\Universal\UniversalDataAccess;
use WebEngine\Backend\Game\AutoDraftRuntime;

return static function(callable $check, callable $throws): void {
    $directory = sys_get_temp_dir() . '/omni-read-projection-' . bin2hex(random_bytes(8));
    mkdir($directory, 0700);
    $previousRegistry = CapabilityRegistry::active();
    $gameConstants = static function(): array {
        return array_filter(get_defined_constants(), static function(string $key): bool {
            return preg_match('/^(?:_(?:TBL|CLMN)_|_GENS_RANK_MODE_|WEBENGINE_GAME_)/D', $key) === 1;
        }, ARRAY_FILTER_USE_KEY);
    };
    $previousConstants = $gameConstants();
    try {
        $settings = ['SQL_DB_NAME'=>'GameFixture','SQL_DB_2_NAME'=>'AccountFixture','SQL_USE_2_DB'=>true];
        $mappings = ['_TBL_MI_'=>'Logins','_CLMN_USERNM_'=>'Login','_CLMN_PASSWD_'=>'Secret',
            '_CLMN_MEMBID_'=>'MemberId','_TBL_MS_'=>'Sessions','_CLMN_CONNSTAT_'=>'Connected',
            '_TBL_CHR_'=>'Heroes','_CLMN_CHR_NAME_'=>'HeroName','_CLMN_CHR_ACCID_'=>'OwnerLogin',
            '_CLMN_CHR_CLASS_'=>'Job','_CLMN_CHR_LVL_'=>'ExperienceLevel',
            '_TBL_CUSTOM_'=>'ExtensionRows','_CLMN_CUSTOM_'=>'ExtensionValue'];
        $groups = [];
        foreach (['_TBL_MI_'=>['_CLMN_USERNM_','_CLMN_PASSWD_','_CLMN_MEMBID_'],
            '_TBL_MS_'=>['_CLMN_CONNSTAT_'],
            '_TBL_CHR_'=>['_CLMN_CHR_NAME_','_CLMN_CHR_ACCID_','_CLMN_CHR_CLASS_','_CLMN_CHR_LVL_'],
            '_TBL_CUSTOM_'=>['_CLMN_CUSTOM_']] as $table=>$keys) {
            $columns = [];
            foreach ($keys as $key) $columns[$key] = ['label'=>$key];
            $groups[$table] = ['label'=>$table,'connection'=>$table === '_TBL_CHR_' ? 'MuOnline' : 'Me_MuOnline',
                'table'=>['key'=>$table], 'columns'=>$columns];
        }
        $contract = ['version'=>1,'target'=>AutoDraftRuntime::target($settings), 'mappings'=>$mappings,
            'catalog'=>$groups, 'adapter'=>['name'=>'Custom reviewed contract','commerce_family'=>'unconfigured','capabilities'=>[]],
            'content'=>[], 'capabilities'=>[], 'limits'=>['character_slots'=>1], 'gens_rank_mode'=>'ordinal'];
        $before = $contract;
        $projection = AutoDraftRuntime::readProjection($contract);
        $check($projection['version'] === 1 && $projection['scope'] === 'core_reads_only', 'Projection version and read-only scope are explicit.');
        $check($projection['contract_revision'] === Repository::revisionOf($contract), 'Projection binds to the entire validated input revision, not a schema fingerprint.');
        $check($contract === $before, 'Projection leaves the supplied draft unchanged.');
        $check($projection === AutoDraftRuntime::readProjection($contract), 'Identical contracts produce deterministic projections without discovery.');
        $identity = $projection['cache_identity'];
        $expectedIdentity = ['namespace'=>'omnidragon.draft.read-projection', 'projection_version'=>1,
            'scope'=>'core_reads_only', 'contract_revision'=>Repository::revisionOf($contract)];
        $check($identity === $expectedIdentity + ['key'=>Repository::revisionOf($expectedIdentity)], 'Cache identity binds namespace, projection version, scope and complete contract revision.');
        $check($identity['key'] !== $projection['contract_revision'], 'Projection cache key is separate from raw contract revision.');
        foreach (['namespace'=>'other.mapping','projection_version'=>2,'scope'=>'mutation_storage'] as $field=>$value) {
            $other = $expectedIdentity; $other[$field] = $value;
            $check(Repository::revisionOf($other) !== $identity['key'], 'Identity cannot reuse the same key across changed ' . $field . '.');
        }
        $check(array_keys($identity) === ['namespace','projection_version','scope','contract_revision','key'], 'Identity contains no schema evidence, connections, settings or credentials.');
        foreach (['mapping','capability','limit','content','target','extension'] as $change) {
            $edited = $contract;
            if ($change === 'mapping') $edited['mappings']['_TBL_CHR_'] = 'DifferentHeroes';
            if ($change === 'capability') { $edited['capabilities']['resets'] = false; $edited['adapter']['capabilities'] = $edited['capabilities']; }
            if ($change === 'limit') $edited['limits']['character_slots'] = 2;
            if ($change === 'content') $edited['content']['label'] = 'Reviewed display';
            if ($change === 'target') $edited['target'] = str_repeat('a', 64);
            if ($change === 'extension') $edited['review_extension'] = ['note'=>'Conservative invalidation'];
            $check(AutoDraftRuntime::readProjection($edited)['cache_identity']['key'] !== $identity['key'], 'Whole-contract ' . $change . ' edits invalidate projection identity.');
        }
        $reordered = array_reverse($contract, true);
        $check(AutoDraftRuntime::readProjection($reordered)['cache_identity']['key'] !== $identity['key'], 'Identity deliberately preserves Repository ordering semantics rather than claiming canonical JSON.');
        $withEvidence = $contract;
        $withEvidence['schema_evidence'] = ['fingerprint'=>'synthetic-evidence'];
        $check(AutoDraftRuntime::readProjection($withEvidence)['cache_identity']['key'] !== $identity['key'], 'Evidence carried inside a contract conservatively changes full-input identity without becoming the schema fingerprint.');
        $check($contract === $before, 'Identity construction and invalidation checks never modify the supplied contract.');
        $domains = $projection['mapping']['domains'];
        $check($domains['account']['table'] === 'Logins' && $domains['account']['connection'] === 'Me_MuOnline', 'Reviewed account table and connection survive translation.');
        $check($domains['character']['columns']['account_id']['column'] === 'OwnerLogin', 'Renamed character ownership maps through the existing semantic role specification.');
        $check($domains['account_character']['status'] === 'missing', 'An absent table becomes an explicit unavailable domain.');
        $check($domains['online_status']['columns']['account_id']['status'] === 'missing', 'Missing columns are not inferred from neighboring account mappings.');
        $check($projection['unprojected_keys'] === ['_TBL_CUSTOM_','_CLMN_CUSTOM_'], 'Unsupported extension keys remain visible rather than silently dropped.');
        $check(!array_key_exists('adapter_family', $projection['mapping']) && !array_key_exists('currencies', $projection['mapping']), 'Projection does not invent adapter or currency descriptors.');
        $repo = new Repository($directory);
        $repo->save('webengine', $settings);
        $connections = 0;
        $provider = new ConnectionProvider($repo, false, static function() use (&$connections): dB {
            ++$connections;
            throw new LogicException('Read descriptor fixtures must not open a connection.');
        });
        $sdk = new UniversalDataAccess($provider, $projection['mapping'], new CapabilityRegistry());
        $descriptor = $sdk->readDescriptor('character','_TBL_CHR_','WrongTable','Me_MuOnline',[
            'name'=>['_CLMN_CHR_NAME_','WrongName'], 'account_id'=>['_CLMN_CHR_ACCID_','WrongOwner'],
        ]);
        $check($descriptor['table'] === '[GameFixture].[dbo].[Heroes]' && $descriptor['connection'] === 'MuOnline', 'Existing SDK descriptor consumes the projected character table without cache or profile lookup.');
        $check($descriptor['columns'] === ['name'=>'[HeroName]','account_id'=>'[OwnerLogin]'], 'Descriptor never substitutes caller fallback columns.');
        $account = $sdk->readDescriptor('account','_TBL_MI_','WrongAccounts','MuOnline',['username'=>['_CLMN_USERNM_','WrongLogin']]);
        $check($account['table'] === '[AccountFixture].[dbo].[Logins]', 'Two-database qualification follows the explicit catalog connection.');
        $throws(static function() use ($sdk): void {
            $sdk->readDescriptor('account_character','_TBL_AC_','GuessedSlots','MuOnline',[]);
        }, 'Missing projected domain rejects caller fallback.', DomainException::class);
        $throws(static function() use ($sdk): void {
            $sdk->readDescriptor('online_status','_TBL_MS_','GuessedSessions','MuOnline',['account_id'=>['_CLMN_MS_MEMBID_','GuessedOwner']]);
        }, 'Missing ownership column rejects caller fallback.', DomainException::class);
        $check($connections === 0 && CapabilityRegistry::active() === $previousRegistry, 'Projection and descriptors resolve no connections and do not replace global capabilities.');

        $changed = $contract;
        $changed['mappings']['_CLMN_CHR_NAME_'] = 'RenamedHero';
        $check(AutoDraftRuntime::readProjection($changed)['contract_revision'] !== $projection['contract_revision'], 'Mapping edits change projection revision.');
        $changed = $contract; $changed['capabilities']['reviewed_read'] = false;
        $changed['adapter']['capabilities'] = $changed['capabilities'];
        $check(AutoDraftRuntime::readProjection($changed)['contract_revision'] !== $projection['contract_revision'], 'Capability edits also invalidate revision identity.');
        $changed = $contract; $changed['catalog']['_TBL_MI_']['schema'] = 'auth';
        $throws(static function() use ($changed): void { AutoDraftRuntime::readProjection($changed); }, 'Unknown schema semantics cannot silently collapse to dbo.', DomainException::class);
        $changed['catalog']['_TBL_MI_']['schema'] = null;
        $throws(static function() use ($changed): void { AutoDraftRuntime::readProjection($changed); }, 'Explicit null schema is not a reviewed default.', DomainException::class);
        $changed = $contract; $changed['limits']['character_slots'] = 2;
        $check(AutoDraftRuntime::readProjection($changed)['contract_revision'] !== $projection['contract_revision'], 'Limit changes invalidate revision identity even when read columns are unchanged.');
        $changed = $contract;
        $changed['catalog']['_TBL_MI_']['columns']['_CLMN_CHR_ACCID_'] = $changed['catalog']['_TBL_CHR_']['columns']['_CLMN_CHR_ACCID_'];
        unset($changed['catalog']['_TBL_CHR_']['columns']['_CLMN_CHR_ACCID_']);
        $throws(static function() use ($changed): void { AutoDraftRuntime::readProjection($changed); }, 'A valid legacy key attached to the wrong catalog cannot supply ownership.', DomainException::class);
        $changed = $contract; $changed['mappings']['_TBL_MS_'] = 'Logins';
        $inline = AutoDraftRuntime::readProjection($changed);
        $check($inline['mapping']['domains']['online_status']['table'] === $inline['mapping']['domains']['account']['table'], 'Distinct semantic groups may explicitly share one physical table without vendor inference.');
        $throws(static function() use ($contract): void { $invalid=$contract; $invalid['version']=2; AutoDraftRuntime::readProjection($invalid); }, 'Unsupported draft versions reject instead of translating heuristically.', DomainException::class);
        $check($gameConstants() === $previousConstants, 'Projection and descriptor fixtures export no game mapping or capability constants.');
    } finally {
        foreach (['webengine.json','webengine.json.lock'] as $name) if (is_file($directory.'/'.$name)) unlink($directory.'/'.$name);
        rmdir($directory);
    }
};