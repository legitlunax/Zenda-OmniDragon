<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Game\Schema;

return static function(callable $check, callable $throws): void {
    $mappings = ['_TBL_MI_'=>'Logins','_CLMN_USERNM_'=>'Login','_CLMN_PASSWD_'=>'Secret','_CLMN_MEMBID_'=>'MemberId',
        '_TBL_MS_'=>'Sessions','_CLMN_CONNSTAT_'=>'Connected','_TBL_CHR_'=>'Heroes','_CLMN_CHR_NAME_'=>'Hero',
        '_CLMN_REVIEW_INDEX_'=>'HeroIndex','_TBL_REVIEW_GENS_'=>'Factions','_CLMN_REVIEW_MEMBER_'=>'Member',
        '_CLMN_REVIEW_KEY_'=>'MemberIndex','_CLMN_REVIEW_FAMILY_'=>'Side','_CLMN_REVIEW_POINTS_'=>'Score',
        '_CLMN_REVIEW_RANK_'=>'Position'];
    $groups = [];
    foreach (['_TBL_MI_'=>['_CLMN_USERNM_','_CLMN_PASSWD_','_CLMN_MEMBID_'], '_TBL_MS_'=>['_CLMN_CONNSTAT_'],
        '_TBL_CHR_'=>['_CLMN_CHR_NAME_','_CLMN_REVIEW_INDEX_'],
        '_TBL_REVIEW_GENS_'=>['_CLMN_REVIEW_MEMBER_','_CLMN_REVIEW_KEY_','_CLMN_REVIEW_FAMILY_','_CLMN_REVIEW_POINTS_','_CLMN_REVIEW_RANK_']] as $table=>$keys) {
        $columns = []; foreach ($keys as $key) $columns[$key] = ['label'=>$key];
        $groups[$table] = ['label'=>$table,'connection'=>'MuOnline','table'=>['key'=>$table],'columns'=>$columns];
    }
    $base = ['version'=>1,'target'=>str_repeat('a',64),'mappings'=>$mappings,'catalog'=>$groups,
        'adapter'=>['name'=>'Custom review','commerce_family'=>'unconfigured','capabilities'=>[]],
        'capabilities'=>[],'content'=>[],'limits'=>['character_slots'=>1],'gens_rank_mode'=>'ordinal'];
    $check(AutoDraftRuntime::validate($base) === $base, 'Existing drafts without Gens declarations retain their shape.');
    $throws(static function() use ($base): void { AutoDraftRuntime::gensReadContract($base); }, 'Absent declaration cannot infer Gens.', DomainException::class);
    $draft = $base;
    $draft['gens_read'] = ['version'=>1,'layout'=>'joined',
        'source'=>['table'=>'_TBL_REVIEW_GENS_','lookup_key'=>'_CLMN_REVIEW_KEY_',
            'family'=>'_CLMN_REVIEW_FAMILY_','contribution'=>'_CLMN_REVIEW_POINTS_'],
        'character'=>['table'=>'_TBL_CHR_','lookup_key'=>'_CLMN_REVIEW_INDEX_','name'=>'_CLMN_CHR_NAME_'],
        'rank'=>['mode'=>'ordinal','tie_breakers'=>['_CLMN_REVIEW_MEMBER_','_CLMN_REVIEW_KEY_']]];
    $before = $draft; $read = AutoDraftRuntime::gensReadContract($draft);
    $check($before === $draft && AutoDraftRuntime::validate($draft) === $draft, 'Pure validation/translation preserves declaration and original contract.');
    $check($read === ['version'=>1,'scope'=>'gens_read_only','connection'=>'MuOnline','layout'=>'joined',
        'source'=>['schema'=>'dbo','table'=>'Factions','lookup_key'=>'MemberIndex','family'=>'Side','contribution'=>'Score'],
        'character'=>['schema'=>'dbo','table'=>'Heroes','lookup_key'=>'HeroIndex','name'=>'Hero'],
        'rank'=>['mode'=>'ordinal','tie_breakers'=>['Member','MemberIndex']]], 'Custom keys translate by declared ownership, not familiar Gens key inference.');
    $check(AutoDraftRuntime::gensReadContract($draft) === $read, 'Repeated translation is deterministic.');
    $projection = AutoDraftRuntime::readProjection($draft);
    $check($projection['version'] === 1 && array_keys($projection['mapping']['domains']) === ['account','online_status','account_character','character'], 'Gens stays outside core read projection v1.');
    $check(in_array('_TBL_REVIEW_GENS_',$projection['unprojected_keys'],true), 'Gens mappings stay unprojected.');
    $check($projection['cache_identity']['key'] !== AutoDraftRuntime::readProjection($base)['cache_identity']['key'], 'Whole-contract identity includes explicit Gens declaration.');
    $renamed = $draft; $renamed['mappings']['_CLMN_REVIEW_POINTS_'] = 'NewScore';
    $check(AutoDraftRuntime::gensReadContract($renamed)['source']['contribution'] === 'NewScore', 'Mappings remain sole identifier authority.');
    $check(Repository::revisionOf($draft) !== Repository::revisionOf($renamed), 'Mapping edits change full revision.');
    $roundTrip = json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true,512,JSON_THROW_ON_ERROR);
    $check(AutoDraftRuntime::gensReadContract($roundTrip) === $read, 'Declaration survives JSON round-trip.');
    $routed = $draft;
    foreach (['_TBL_CHR_','_TBL_REVIEW_GENS_'] as $table) $routed['catalog'][$table]['connection'] = 'Me_MuOnline';
    $check(AutoDraftRuntime::gensReadContract($routed)['connection'] === 'Me_MuOnline', 'Routing derives from catalog, not a game default.');
    $schema = $draft;
    foreach (['_TBL_CHR_','_TBL_REVIEW_GENS_'] as $table) $schema['catalog'][$table]['schema'] = 'dbo';
    $check(AutoDraftRuntime::gensReadContract($schema) === $read, 'Explicit dbo and legacy implicit dbo are equivalent in this bounded extension.');
    foreach (['stored','dense_threshold'] as $mode) {
        $other = $draft; $other['gens_read']['rank'] = $mode === 'stored'
            ? ['mode'=>'stored','column'=>'_CLMN_REVIEW_RANK_'] : ['mode'=>'dense_threshold','threshold'=>9999];
        $rank = AutoDraftRuntime::gensReadContract($other)['rank'];
        $check($rank === ($mode === 'stored' ? ['mode'=>'stored','column'=>'Position'] : ['mode'=>'dense_threshold','threshold'=>9999]), 'Explicit '.$mode.' semantics translate without legacy rank-mode inference.');
    }
    $name = $draft; $name['gens_read']['source']['lookup_key'] = '_CLMN_REVIEW_MEMBER_';
    $name['gens_read']['character']['lookup_key'] = '_CLMN_CHR_NAME_';
    $check(AutoDraftRuntime::gensReadContract($name)['character']['lookup_key'] === 'Hero', 'Explicit name relationship is supported.');
    $inline = $draft; $inline['gens_read']['layout'] = 'inline'; $inline['gens_read']['character'] = null;
    $inline['gens_read']['source']['lookup_key'] = '_CLMN_REVIEW_MEMBER_';
    $check(strpos(Schema::gensReadPlan(AutoDraftRuntime::gensReadContract($inline))['sql'],'JOIN') === false, 'Inline declares no synthetic join.');
    $badCases = [];
    foreach ([null,false,[],['version'=>2]] as $i=>$value) { $bad = $draft; $bad['gens_read'] = $value; $badCases['malformed declaration '.$i] = $bad; }
    foreach (array_keys($draft['gens_read']) as $field) { $bad = $draft; unset($bad['gens_read'][$field]); $badCases['missing '.$field] = $bad; }
    foreach (['version'=>2,'layout'=>'indexed','connection'=>'MuOnline','scope'=>'gens_read_only'] as $field=>$value) {
        $bad = $draft; $bad['gens_read'][$field] = $value; $badCases['unknown/invalid '.$field] = $bad;
    }
    foreach (['source','character'] as $group) {
        foreach (array_keys($draft['gens_read'][$group]) as $field) {
            $bad = $draft; unset($bad['gens_read'][$group][$field]); $badCases[$group.' missing '.$field] = $bad;
            foreach ([null, 'RawSqlName', '_CLMN_PASSWD_'] as $i=>$value) {
                $bad = $draft; $bad['gens_read'][$group][$field] = $value; $badCases[$group.' bad '.$field.' '.$i] = $bad;
            }
        }
        $bad = $draft; $bad['gens_read'][$group]['schema'] = 'dbo'; $badCases[$group.' raw schema override'] = $bad;
    }
    $bad = $draft; $bad['catalog']['_TBL_CHR_']['connection'] = 'Me_MuOnline'; $badCases['cross connection'] = $bad;
    foreach (['_TBL_CHR_','_TBL_REVIEW_GENS_'] as $table) {
        $bad = $draft; $bad['catalog'][$table]['schema'] = 'reviewed'; $badCases[$table.' unsupported schema'] = $bad;
        $bad = $draft; $bad['catalog'][$table]['schema'] = null; $badCases[$table.' null schema'] = $bad;
    }
    $bad = $draft;
    $bad['catalog']['_TBL_MI_']['columns']['_CLMN_REVIEW_POINTS_'] = $bad['catalog']['_TBL_REVIEW_GENS_']['columns']['_CLMN_REVIEW_POINTS_'];
    unset($bad['catalog']['_TBL_REVIEW_GENS_']['columns']['_CLMN_REVIEW_POINTS_']);
    $badCases['mapping exists but wrong owner'] = $bad;
    foreach ([null, [], ['mode'=>'ordinal','tie_breakers'=>[]], ['mode'=>'ordinal','tie_breakers'=>['_CLMN_PASSWD_']],
        ['mode'=>'ordinal','tie_breakers'=>['_CLMN_REVIEW_KEY_','_CLMN_REVIEW_KEY_']],
        ['mode'=>'stored','column'=>'_CLMN_CHR_NAME_'], ['mode'=>'dense_threshold','threshold'=>'9999'],
        ['mode'=>'dense_threshold','threshold'=>9999,'column'=>'_CLMN_REVIEW_RANK_']] as $i=>$rank) {
        $bad = $draft; $bad['gens_read']['rank'] = $rank; $badCases['invalid rank '.$i] = $bad;
    }
    $bad = $inline; $bad['gens_read']['character'] = $draft['gens_read']['character']; $badCases['inline with join'] = $bad;
    foreach ($badCases as $label=>$bad) {
        $throws(static function() use ($bad): void { AutoDraftRuntime::validate($bad); },$label.' rejected by general draft validation.',DomainException::class);
    }
    $fetched = 0;
    $fetch = static function(string $connection) use (&$fetched): array { ++$fetched; return []; };
    $bad = $draft; $bad['gens_read']['source']['family'] = '_CLMN_PASSWD_';
    $throws(static function() use ($bad,$fetch): void { AutoDraftRuntime::inspect($bad,[],$fetch); }, 'Invalid declaration rejects before schema inspection.',DomainException::class);
    $check($fetched === 0, 'Invalid declaration never invokes metadata fetch.');
    $check($draft['capabilities'] === [] && $draft['adapter']['capabilities'] === [], 'Declaration does not grant global capability or authorization.');
};