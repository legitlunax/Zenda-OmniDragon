<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Database\ConnectionProvider;

return static function(callable $check, callable $throws): void {
    $settings = ['SQL_DB_NAME'=>'GameFixture','SQL_DB_2_NAME'=>'AccountFixture','SQL_USE_2_DB'=>true];
    $mappings = ['_TBL_MI_'=>'Logins','_CLMN_USERNM_'=>'Login','_CLMN_PASSWD_'=>'Secret','_CLMN_MEMBID_'=>'MemberId',
        '_TBL_MS_'=>'Sessions','_CLMN_CONNSTAT_'=>'Connected','_TBL_CHR_'=>'Heroes','_CLMN_CHR_NAME_'=>'Hero',
        '_CLMN_REVIEW_INDEX_'=>'HeroIndex','_TBL_REVIEW_GENS_'=>'Factions','_CLMN_REVIEW_MEMBER_'=>'Member',
        '_CLMN_REVIEW_KEY_'=>'MemberIndex','_CLMN_REVIEW_FAMILY_'=>'Side','_CLMN_REVIEW_POINTS_'=>'Score','_CLMN_REVIEW_RANK_'=>'Position'];
    $catalog = []; $rows = [];
    foreach (['_TBL_MI_'=>['_CLMN_USERNM_','_CLMN_PASSWD_','_CLMN_MEMBID_'],'_TBL_MS_'=>['_CLMN_CONNSTAT_'],
        '_TBL_CHR_'=>['_CLMN_CHR_NAME_','_CLMN_REVIEW_INDEX_'],
        '_TBL_REVIEW_GENS_'=>['_CLMN_REVIEW_MEMBER_','_CLMN_REVIEW_KEY_','_CLMN_REVIEW_FAMILY_','_CLMN_REVIEW_POINTS_','_CLMN_REVIEW_RANK_']] as $table=>$keys) {
        $columns = [];
        foreach ($keys as $key) {
            $columns[$key] = ['label'=>$key];
            $isText = in_array($key,['_CLMN_USERNM_','_CLMN_PASSWD_','_CLMN_CHR_NAME_','_CLMN_REVIEW_MEMBER_'],true);
            $rows[] = ['table_name'=>$mappings[$table],'column_name'=>$mappings[$key],
                'data_type'=>$isText?'varchar':'int','max_length'=>$isText?10:4,'is_nullable'=>0];
        }
        $catalog[$table] = ['label'=>$table,'connection'=>'MuOnline','table'=>['key'=>$table],'columns'=>$columns];
    }
    $draft = ['version'=>1,'target'=>AutoDraftRuntime::target($settings),'mappings'=>$mappings,'catalog'=>$catalog,
        'adapter'=>['name'=>'Custom','commerce_family'=>'unconfigured','capabilities'=>[]],
        'capabilities'=>[],'content'=>[],'limits'=>['character_slots'=>1],'gens_rank_mode'=>'ordinal',
        'gens_read'=>['version'=>1,'layout'=>'joined',
            'source'=>['table'=>'_TBL_REVIEW_GENS_','lookup_key'=>'_CLMN_REVIEW_KEY_','family'=>'_CLMN_REVIEW_FAMILY_','contribution'=>'_CLMN_REVIEW_POINTS_'],
            'character'=>['table'=>'_TBL_CHR_','lookup_key'=>'_CLMN_REVIEW_INDEX_','name'=>'_CLMN_CHR_NAME_'],
            'rank'=>['mode'=>'ordinal','tie_breakers'=>['_CLMN_REVIEW_MEMBER_','_CLMN_REVIEW_KEY_']]]];
    $metadata = ['MuOnline'=>$rows]; $before = [$draft,$metadata];
    $report = AutoDraftRuntime::inspectGensReadMetadata($draft,$metadata);
    $check($report['ok'] && $report['errors'] === [],'Exact declared integer/text storage is accepted.');
    $check($report['scope'] === 'gens_column_storage_only' && $report['contract_revision'] === Repository::revisionOf($draft),'Evidence scope and complete input revision are explicit.');
    $check($report['unverified'] === ['relationship_uniqueness','referential_integrity','collation','sql_server_execution'],'Column evidence never certifies uniqueness, relationships or SQL execution.');
    $check([$draft,$metadata] === $before,'Inspection preserves contract and metadata.');
    $check(AutoDraftRuntime::inspectGensReadMetadata($draft,$metadata) === $report,'Inspection deterministic.');
    $mutate = static function(array $input,string $table,string $column,array $changes): array {
        foreach ($input['MuOnline'] as &$row) if ($row['table_name'] === $table && $row['column_name'] === $column) $row = array_replace($row,$changes);
        unset($row); return $input;
    };
    foreach (['tinyint','smallint','int','bigint'] as $type) {
        $typed = $mutate($metadata,'Factions','Score',['data_type'=>$type]);
        $check(AutoDraftRuntime::inspectGensReadMetadata($draft,$typed)['ok'],'Supported contribution type '.$type.'.');
    }
    foreach (['decimal','numeric','float','real','money','varchar','varbinary','bit','unknown',''] as $type) {
        $typed = $mutate($metadata,'Factions','Score',['data_type'=>$type]);
        $check(!AutoDraftRuntime::inspectGensReadMetadata($draft,$typed)['ok'],'Unsupported or unproven contribution type '.$type.' rejects.');
    }
    foreach ([['data_type'=>'bigint'],['data_type'=>'varchar','max_length'=>10],['data_type'=>null]] as $changes) {
        $typed = $mutate($metadata,'Factions','MemberIndex',$changes);
        $check(!AutoDraftRuntime::inspectGensReadMetadata($draft,$typed)['ok'],'Unmatched/unknown join storage rejects without coercion.');
    }
    $named = $draft; $named['gens_read']['source']['lookup_key'] = '_CLMN_REVIEW_MEMBER_';
    $named['gens_read']['character']['lookup_key'] = '_CLMN_CHR_NAME_';
    $check(AutoDraftRuntime::inspectGensReadMetadata($named,$metadata)['ok'],'Matching name-based text relationship accepted.');
    foreach (['char','varchar','nchar','nvarchar'] as $type) {
        $typed = $mutate($metadata,'Factions','Member',['data_type'=>$type,'max_length'=>'10']);
        $typed = $mutate($typed,'Heroes','Hero',['data_type'=>strtoupper($type)]);
        $check(AutoDraftRuntime::inspectGensReadMetadata($named,$typed)['ok'],'Matching text type and numeric string length '.$type.'.');
    }
    foreach ([['max_length'=>11],['max_length'=>0],['max_length'=>null],['max_length'=>'ten'],['data_type'=>'nvarchar'],['data_type'=>'text']] as $changes) {
        $typed = $mutate($metadata,'Factions','Member',$changes);
        $check(!AutoDraftRuntime::inspectGensReadMetadata($named,$typed)['ok'],'Invalid/mismatched text join evidence rejects.');
    }
    $inline = $named; $inline['gens_read']['layout'] = 'inline'; $inline['gens_read']['character'] = null;
    $check(AutoDraftRuntime::inspectGensReadMetadata($inline,$metadata)['ok'],'Inline text lookup accepted.');
    $typed = $mutate($metadata,'Factions','Member',['data_type'=>'int']);
    $check(!AutoDraftRuntime::inspectGensReadMetadata($inline,$typed)['ok'],'Inline integer lookup cannot stand in for character name.');
    $stored = $draft; $stored['gens_read']['rank'] = ['mode'=>'stored','column'=>'_CLMN_REVIEW_RANK_'];
    $check(AutoDraftRuntime::inspectGensReadMetadata($stored,$metadata)['ok'],'Stored integer rank accepted.');
    $typed = $mutate($metadata,'Factions','Position',['data_type'=>'varchar']);
    $check(!AutoDraftRuntime::inspectGensReadMetadata($stored,$typed)['ok'],'Stored text rank rejects.');
    $check(AutoDraftRuntime::inspectGensReadMetadata($draft,$typed)['ok'],'Unused rank storage does not affect ordinal operation.');
    $dense = $draft; $dense['gens_read']['rank'] = ['mode'=>'dense_threshold','threshold'=>9999];
    $typed = $mutate($metadata,'Factions','Member',['data_type'=>'varbinary']);
    $check(AutoDraftRuntime::inspectGensReadMetadata($dense,$typed)['ok'],'Unused source name does not constrain indexed dense rank.');
    $check(!AutoDraftRuntime::inspectGensReadMetadata($draft,$typed)['ok'],'Ordinal source name tie-breaker needs supported storage.');
    foreach (['family','contribution','lookup_key'] as $role) {
        $name = $mappings[$draft['gens_read']['source'][$role]];
        $missing = $metadata; $missing['MuOnline'] = array_values(array_filter($rows,static function(array $row) use ($name): bool { return $row['column_name'] !== $name; }));
        $check(!AutoDraftRuntime::inspectGensReadMetadata($draft,$missing)['ok'],'Missing exact source '.$role.' rejects.');
    }
    $duplicate = $metadata; $duplicate['MuOnline'][] = $rows[count($rows)-3];
    $check(!AutoDraftRuntime::inspectGensReadMetadata($draft,$duplicate)['ok'],'Duplicate selected column rows are ambiguous, not overwritten.');
    $typed = $mutate($metadata,'Factions','Score',['schema_name'=>'other']);
    $check(!AutoDraftRuntime::inspectGensReadMetadata($draft,$typed)['ok'],'Explicit foreign schema cannot supply dbo evidence.');
    $typed = $mutate($metadata,'Factions','Score',['schema_name'=>'dbo']);
    $check(AutoDraftRuntime::inspectGensReadMetadata($draft,$typed)['ok'],'Explicit dbo evidence accepted.');
    $typed = $mutate($metadata,'Heroes','Hero',['data_type'=>'varbinary']);
    $check(!AutoDraftRuntime::inspectGensReadMetadata($draft,$typed)['ok'],'Joined character name must be text.');
    $typed = $mutate($metadata,'Factions','Side',['data_type'=>'varchar']);
    $check(!AutoDraftRuntime::inspectGensReadMetadata($draft,$typed)['ok'],'Family requires integer evidence.');
    $check(!AutoDraftRuntime::inspectGensReadMetadata($draft,[])['ok'],'Absent logical connection metadata does not fall back.');
    $routed = $draft;
    foreach ($routed['catalog'] as &$group) $group['connection'] = 'Me_MuOnline';
    unset($group);
    $check(!AutoDraftRuntime::inspectGensReadMetadata($routed,$metadata)['ok'],'Evidence on wrong logical connection is unavailable.');
    $check(AutoDraftRuntime::inspectGensReadMetadata($routed,['Me_MuOnline'=>$rows])['ok'],'Declared alternate connection selects only its own evidence.');
    foreach (['Hero','HeroIndex'] as $name) {
        $missing = $metadata; $missing['MuOnline'] = array_values(array_filter($rows,static function(array $row) use ($name): bool { return $row['column_name'] !== $name; }));
        $check(!AutoDraftRuntime::inspectGensReadMetadata($draft,$missing)['ok'],'Missing character '.$name.' rejects.');
    }
    $typed = $mutate($metadata,'Factions','Score',['column_name'=>'score']);
    $check(!AutoDraftRuntime::inspectGensReadMetadata($draft,$typed)['ok'],'Exact spelling required; database collation is not assumed.');
    $typed = $mutate($metadata,'Factions','Score',['is_nullable'=>1]);
    $check(AutoDraftRuntime::inspectGensReadMetadata($draft,$typed)['ok'],'Nullable numeric storage remains supported by existing zero normalization.');
    $throws(static function() use ($draft): void { AutoDraftRuntime::inspectGensReadMetadata($draft,['MuOnline'=>false]); },'Malformed metadata rejects.',DomainException::class);
    $calls = [];
    $fetch = static function(string $connection) use ($rows,&$calls): array { $calls[] = $connection; return $rows; };
    $inspection = AutoDraftRuntime::inspect($draft,$settings,$fetch);
    $check($inspection['ok'],'General draft inspection accepts bounded Gens column evidence.');
    $check($inspection['gens_read'] === $report,'General report exposes bounded scope and unverified dimensions instead of hiding them.');
    $check($calls === ['MuOnline'],'Gens inspection reuses already captured metadata without extra fetches.');
    $badMetadata = $mutate($metadata,'Factions','Score',['data_type'=>'varbinary']);
    $fetchBad = static function(string $connection) use ($badMetadata): array { return $badMetadata[$connection]; };
    $combined = AutoDraftRuntime::inspect($draft,$settings,$fetchBad);
    $check(!$combined['ok'] && in_array('Gens contribution requires supported integer storage.',$combined['errors'],true),'Operation-specific error joins existing draft check errors.');
    $without = $draft; unset($without['gens_read']);
    $check(AutoDraftRuntime::inspect($without,$settings,$fetchBad)['ok'],'Legacy custom-key draft without Gens declaration retains existing generic inspection semantics.');
    $check(!array_key_exists('gens_read',AutoDraftRuntime::inspect($without,$settings,$fetchBad)),'Legacy report shape unchanged without declaration.');
    $requirements = AutoDraftRuntime::gensReadEvidenceRequirements($draft,$metadata);
    $check($requirements['version'] === 1 && $requirements['scope'] === 'gens_read_evidence_requirements','Requirements use a distinct versioned scope, not inspection approval.');
    $check($requirements['contract_revision'] === Repository::revisionOf($draft) && $requirements['target'] === $draft['target']
        && $requirements['connection'] === 'MuOnline','Requirements bind complete revision, target and declared route.');
    $check($requirements['unique_keys'] === [
        ['purpose'=>'source_lookup','schema'=>'dbo','table'=>'Factions','columns'=>['MemberIndex']],
        ['purpose'=>'character_lookup','schema'=>'dbo','table'=>'Heroes','columns'=>['HeroIndex']],
        ['purpose'=>'character_name','schema'=>'dbo','table'=>'Heroes','columns'=>['Hero']],
        ['purpose'=>'ordinal_order','schema'=>'dbo','table'=>'Factions','columns'=>['Side','Score','Member','MemberIndex']],
    ],'Indexed ordinal requirements capture lookup cardinality and deterministic partition/order tuple.');
    $check($requirements['text_comparisons'] === [
        ['purpose'=>'character_parameter_equality','columns'=>[['schema'=>'dbo','table'=>'Heroes','column'=>'Hero']]],
        ['purpose'=>'ordinal_order','columns'=>[['schema'=>'dbo','table'=>'Factions','column'=>'Member']]],
    ],'Integer join needs no collation comparison; text parameter and tie-breaker do.');
    $check(!array_key_exists('ok',$requirements) && $requirements['unverified'] === $report['unverified'],'Requirements cannot masquerade as a passing evidence report.');
    $check($requirements['limitations'] === ['requirements_not_evidence','no_collector_or_verifier','no_freshness_or_authorization'],'Requirements state collection, freshness and authorization boundaries.');
    $check(AutoDraftRuntime::gensReadEvidenceRequirements($draft,$metadata) === $requirements && [$draft,$metadata] === $before,'Requirement planning deterministic and pure.');
    $namedRequirements = AutoDraftRuntime::gensReadEvidenceRequirements($named,$metadata);
    $check($namedRequirements['text_comparisons'][0] === ['purpose'=>'join_equality','columns'=>[
        ['schema'=>'dbo','table'=>'Factions','column'=>'Member'],['schema'=>'dbo','table'=>'Heroes','column'=>'Hero']]],'Name relationship requires explicit pairwise collation evidence.');
    $check($namedRequirements['unique_keys'][0]['columns'] === ['Member'],'Name join source uniqueness follows declared lookup, not familiar indexes.');
    $inlineRequirements = AutoDraftRuntime::gensReadEvidenceRequirements($inline,$metadata);
    $check(array_column($inlineRequirements['unique_keys'],'purpose') === ['source_lookup','ordinal_order'],'Inline requires no synthetic character-table evidence.');
    $check($inlineRequirements['text_comparisons'][0]['columns'][0]['table'] === 'Factions','Inline parameter comparison belongs to source.');
    foreach ([$stored,$dense] as $nonOrdinal) {
        $planned = AutoDraftRuntime::gensReadEvidenceRequirements($nonOrdinal,$metadata);
        $check(!in_array('ordinal_order',array_column($planned['unique_keys'],'purpose'),true),'Nonordinal rank does not request row-number ordering proof.');
        $check(count($planned['text_comparisons']) === 1,'Nonordinal index join requests only character parameter collation.');
    }
    $integerOrder = $draft; $integerOrder['gens_read']['rank']['tie_breakers'] = ['_CLMN_REVIEW_KEY_'];
    $check(count(AutoDraftRuntime::gensReadEvidenceRequirements($integerOrder,$metadata)['text_comparisons']) === 1,'Integer tie-breaker adds no text-order requirement.');
    $planned = AutoDraftRuntime::gensReadEvidenceRequirements($routed,['Me_MuOnline'=>$rows]);
    $check($planned['connection'] === 'Me_MuOnline','Requirement route follows catalog ownership.');
    $renamed = $draft; $renamed['mappings']['_CLMN_REVIEW_POINTS_'] = 'NewScore';
    $renamedMetadata = $mutate($metadata,'Factions','Score',['column_name'=>'NewScore']);
    $planned = AutoDraftRuntime::gensReadEvidenceRequirements($renamed,$renamedMetadata);
    $check($planned['unique_keys'][3]['columns'][1] === 'NewScore' && $planned['contract_revision'] !== $requirements['contract_revision'],'Renamed evidence and contract produce new requirement identity.');
    $throws(static function() use ($draft,$badMetadata): void { AutoDraftRuntime::gensReadEvidenceRequirements($draft,$badMetadata); },'Failed storage evidence cannot produce relationship requirements.',DomainException::class);
    $throws(static function() use ($without,$metadata): void { AutoDraftRuntime::gensReadEvidenceRequirements($without,$metadata); },'Missing declaration cannot infer requirements.',DomainException::class);
    $key = static function(string $table,string $name,array $columns): array {
        return ['schema'=>'dbo','table'=>$table,'name'=>$name,'columns'=>$columns,
            'is_unique'=>true,'is_disabled'=>false,'has_filter'=>false,'complete'=>true];
    };
    $collation = static function(string $table,string $column): array {
        return ['schema'=>'dbo','table'=>$table,'column'=>$column,'collation'=>'Latin1_General_CI_AS'];
    };
    $envelope = ['version'=>1,'scope'=>'gens_read_supplied_evidence','contract_revision'=>Repository::revisionOf($draft),
        'target'=>$draft['target'],'connection'=>'MuOnline','metadata_revision'=>Repository::revisionOf($metadata),
        'unique_keys'=>[$key('Factions','UQ_MemberIndex',['MemberIndex']),$key('Heroes','UQ_HeroIndex',['HeroIndex']),$key('Heroes','UQ_Hero',['Hero'])],
        'collations'=>[$collation('Heroes','Hero'),$collation('Factions','Member')]];
    $originalEvidence = $envelope;
    $verified = AutoDraftRuntime::verifyGensReadEvidence($draft,$metadata,$envelope);
    $check($verified['ok'] && $verified['errors'] === [],'Complete supplied key subset and collation evidence satisfies bounded requests.');
    $check($verified['scope'] === 'gens_supplied_key_and_collation_evidence' && $verified['evidence_revision'] === Repository::revisionOf($envelope),'Verifier distinguishes bounded result and binds full envelope.');
    $check($verified['unverified'] === ['collector_authenticity','freshness','referential_integrity','parameter_collation','collation_suitability','sql_server_execution','caller_authorization'],'Passing supplied evidence never certifies authenticity, freshness or production readiness.');
    $check($envelope === $originalEvidence && AutoDraftRuntime::verifyGensReadEvidence($draft,$metadata,$envelope) === $verified,'Verification is pure and deterministic.');
    foreach (array_keys($envelope) as $field) {
        $bad = $envelope; unset($bad[$field]);
        $throws(static function() use ($draft,$metadata,$bad): void { AutoDraftRuntime::verifyGensReadEvidence($draft,$metadata,$bad); },'Missing evidence '.$field.' rejects.',DomainException::class);
    }
    foreach (['version'=>2,'scope'=>'gens_read_evidence_requirements','target'=>str_repeat('b',64),'connection'=>'Me_MuOnline',
        'contract_revision'=>str_repeat('c',64),'metadata_revision'=>str_repeat('d',64),'unexpected'=>true] as $field=>$value) {
        $bad = $envelope; $bad[$field] = $value;
        $throws(static function() use ($draft,$metadata,$bad): void { AutoDraftRuntime::verifyGensReadEvidence($draft,$metadata,$bad); },'Wrong evidence '.$field.' rejects.',DomainException::class);
    }
    foreach (['is_unique'=>false,'is_disabled'=>true,'has_filter'=>true,'complete'=>false] as $field=>$value) {
        $bad = $envelope; $bad['unique_keys'][0][$field] = $value;
        $result = AutoDraftRuntime::verifyGensReadEvidence($draft,$metadata,$bad);
        $check(!$result['ok'] && in_array('Gens uniqueness evidence missing: source_lookup.',$result['errors'],true),'Inapplicable '.$field.' cannot prove source cardinality.');
    }
    foreach (['is_unique','is_disabled','has_filter','complete'] as $field) {
        $bad = $envelope; $bad['unique_keys'][0][$field] = 1;
        $throws(static function() use ($draft,$metadata,$bad): void { AutoDraftRuntime::verifyGensReadEvidence($draft,$metadata,$bad); },'Nonboolean '.$field.' rejects.',DomainException::class);
    }
    foreach ([[],['MemberIndex','MemberIndex'],['Unsafe;']] as $columns) {
        $bad = $envelope; $bad['unique_keys'][0]['columns'] = $columns;
        $throws(static function() use ($draft,$metadata,$bad): void { AutoDraftRuntime::verifyGensReadEvidence($draft,$metadata,$bad); },'Invalid key column list rejects.',DomainException::class);
    }
    $bad = $envelope; $bad['unique_keys'][0]['columns'] = ['MemberIndex','Position'];
    $check(!AutoDraftRuntime::verifyGensReadEvidence($draft,$metadata,$bad)['ok'],'Composite superset does not establish single lookup uniqueness.');
    $bad = $envelope; $bad['unique_keys'][0]['table'] = 'OtherTable';
    $check(!AutoDraftRuntime::verifyGensReadEvidence($draft,$metadata,$bad)['ok'],'Unrelated table key cannot prove source uniqueness.');
    $bad = $envelope; $bad['unique_keys'][0]['schema'] = 'other';
    $check(!AutoDraftRuntime::verifyGensReadEvidence($draft,$metadata,$bad)['ok'],'Wrong-schema key cannot prove source uniqueness.');
    $bad = $envelope; $bad['unique_keys'][] = $bad['unique_keys'][0];
    $throws(static function() use ($draft,$metadata,$bad): void { AutoDraftRuntime::verifyGensReadEvidence($draft,$metadata,$bad); },'Duplicate key identity rejects even identical records.',DomainException::class);
    $bad = $envelope; $bad['unique_keys'][0]['included_columns'] = ['MemberIndex'];
    $throws(static function() use ($draft,$metadata,$bad): void { AutoDraftRuntime::verifyGensReadEvidence($draft,$metadata,$bad); },'Unsupported included-column format cannot be mistaken for key proof.',DomainException::class);
    $bad = $envelope; $bad['collations'] = [];
    $check(!AutoDraftRuntime::verifyGensReadEvidence($draft,$metadata,$bad)['ok'],'Missing collation evidence fails bounded verification.');
    $bad = $envelope; $bad['collations'][] = $bad['collations'][0];
    $throws(static function() use ($draft,$metadata,$bad): void { AutoDraftRuntime::verifyGensReadEvidence($draft,$metadata,$bad); },'Duplicate collation evidence rejects.',DomainException::class);
    $bad = $envelope; $bad['collations'][0]['collation'] = 'x; DROP';
    $throws(static function() use ($draft,$metadata,$bad): void { AutoDraftRuntime::verifyGensReadEvidence($draft,$metadata,$bad); },'Unsafe collation token rejects.',DomainException::class);
    foreach (['unique_keys','collations'] as $field) {
        $bad = $envelope; $bad[$field] = [1=>$bad[$field][0]];
        $throws(static function() use ($draft,$metadata,$bad): void { AutoDraftRuntime::verifyGensReadEvidence($draft,$metadata,$bad); },'Nonsequential '.$field.' rejects.',DomainException::class);
    }
    $namedEvidence = $envelope; $namedEvidence['contract_revision'] = Repository::revisionOf($named);
    $namedEvidence['unique_keys'][0] = $key('Factions','UQ_Member',['Member']);
    $check(AutoDraftRuntime::verifyGensReadEvidence($named,$metadata,$namedEvidence)['ok'],'Same supplied text join collations pass bounded identity check.');
    $namedEvidence['collations'][1]['collation'] = 'Latin1_General_BIN2';
    $result = AutoDraftRuntime::verifyGensReadEvidence($named,$metadata,$namedEvidence);
    $check(!$result['ok'] && in_array('Gens joined text keys require identical supplied collations.',$result['errors'],true),'Mismatched text join collations reject rather than invent COLLATE conversion.');
    $inlineEvidence = $envelope; $inlineEvidence['contract_revision'] = Repository::revisionOf($inline);
    $inlineEvidence['unique_keys'] = [$key('Factions','UQ_Member',['Member'])];
    $inlineEvidence['collations'] = [$collation('Factions','Member')];
    $check(AutoDraftRuntime::verifyGensReadEvidence($inline,$metadata,$inlineEvidence)['ok'],'Inline subset key can prove lookup and ordinal tuple without joined evidence.');
    $denseEvidence = $envelope; $denseEvidence['contract_revision'] = Repository::revisionOf($dense);
    $denseEvidence['collations'] = [$collation('Heroes','Hero')];
    $check(AutoDraftRuntime::verifyGensReadEvidence($dense,$metadata,$denseEvidence)['ok'],'Dense rank does not require unused text-order evidence.');
    $changedMetadata = $metadata; $changedMetadata['MuOnline'][0]['is_nullable'] = 1;
    $throws(static function() use ($draft,$changedMetadata,$envelope): void { AutoDraftRuntime::verifyGensReadEvidence($draft,$changedMetadata,$envelope); },'Metadata revision change rejects stale envelope even outside selected fields.',DomainException::class);
    $throws(static function() use ($draft,$metadata,$requirements): void { AutoDraftRuntime::verifyGensReadEvidence($draft,$metadata,$requirements); },'Requirement list cannot masquerade as evidence envelope.',DomainException::class);
    $directory = sys_get_temp_dir().'/omni-gens-collector-'.bin2hex(random_bytes(8)); mkdir($directory,0700);
    try {
        $operational = $settings + ['SQL_DB_HOST'=>'fixture','SQL_DB_PORT'=>1433,'SQL_DB_USER'=>'','SQL_DB_PASS'=>'','SQL_PDO_DRIVER'=>3];
        $operational['game_autodraft']['active'] = $draft;
        $operational['game_autodraft']['active']['target'] = AutoDraftRuntime::target($operational);
        $config = new Repository($directory); $config->save('webengine',$operational);
        $runtime = new AutoDraftRuntime($config);
        $driver = new class extends dB {
            public array $calls = [];
            public array $columns = [];
            public array $keys = [];
            public array $collations = [];
            public $permission = '1';
            public bool $fail = false;
            public $onQuery = null;
            public function __construct() { $this->ok = true; }
            public function fetchOneOrFail($sql,array $params = []) {
                $this->calls[] = [$sql,$params];
                if ($this->onQuery !== null) { $work = $this->onQuery; $this->onQuery = null; $work(); }
                if ($this->fail) throw new RuntimeException('Synthetic metadata failure.');
                if (strpos($sql,'HAS_PERMS_BY_NAME') === false) throw new LogicException('Unexpected scalar query.');
                return $this->permission === null ? null : ['can_view'=>$this->permission];
            }
            public function fetchAllOrFail($sql,array $params = []) {
                $this->calls[] = [$sql,$params];
                if ($this->fail) throw new RuntimeException('Synthetic metadata failure.');
                if (strpos($sql,'AS key_count') !== false) return $this->keys[$params[1]] ?? [];
                if (strpos($sql,'c.collation_name') !== false) return $this->collations[$params[1]] ?? [];
                if (strpos($sql,'AS max_length') !== false) return $this->columns;
                throw new LogicException('Unexpected metadata query.');
            }
        };
        $driver->columns = $rows;
        $driver->keys = [
            'Factions'=>[['schema_name'=>'dbo','table_name'=>'Factions','index_name'=>'UQ_MemberIndex','column_name'=>'MemberIndex',
                'key_ordinal'=>'1','key_count'=>'1','is_unique'=>'1','is_disabled'=>'0','has_filter'=>'0']],
            'Heroes'=>[
                ['schema_name'=>'dbo','table_name'=>'Heroes','index_name'=>'UQ_HeroIndex','column_name'=>'HeroIndex',
                    'key_ordinal'=>1,'key_count'=>1,'is_unique'=>1,'is_disabled'=>0,'has_filter'=>0],
                ['schema_name'=>'dbo','table_name'=>'Heroes','index_name'=>'UQ_Hero','column_name'=>'Hero',
                    'key_ordinal'=>1,'key_count'=>1,'is_unique'=>true,'is_disabled'=>false,'has_filter'=>false],
            ],
        ];
        foreach ($envelope['collations'] as $record) $driver->collations[$record['table']][] = [
            'schema_name'=>$record['schema'],'table_name'=>$record['table'],'column_name'=>$record['column'],'collation_name'=>$record['collation']];
        $connections = [];
        $provider = new ConnectionProvider($config,true,static function(string $logical,array $captured) use ($driver,&$connections): dB {
            $connections[] = [$logical,$captured]; return $driver;
        });
        foreach (['read','activation','persisted_reuse','diagnostic ', ''] as $purpose) {
            $throws(static function() use ($runtime,$provider,$purpose): void { $runtime->collectGensReadEvidence($provider,$purpose); },'Unsupported collection purpose rejects: '.$purpose.'.',DomainException::class);
        }
        $check($connections === [] && $driver->calls === [],'Approval and malformed purposes reject before connection resolution or SQL.');
        $result = $runtime->collectGensReadEvidence($provider);
        $check($result['verification']['ok'] && $result['metadata'] === $metadata,'Collector assembles bounded passing evidence from synthetic catalog rows.');
        $check($result['policy'] === AutoDraftRuntime::gensReadCollectionPolicy(),'Collector includes the authoritative diagnostic policy.');
        $check($result['policy'] === ['version'=>1,'scope'=>'gens_read_collection_policy','purpose'=>'diagnostic',
            'atomicity'=>'unverified','freshness'=>'unverified','collector_authenticity'=>'unverified',
            'reuse'=>'not_approved','read_approval'=>false,'activation_approval'=>false,
            'caller_authorization'=>'external_required'],'Even passing evidence cannot establish atomicity, freshness, trust, authorization or approval.');
        $collectedEnvelope = $envelope;
        $collectedEnvelope['target'] = $operational['game_autodraft']['active']['target'];
        $collectedEnvelope['contract_revision'] = Repository::revisionOf($operational['game_autodraft']['active']);
        $collectedEnvelope['collations'] = array_reverse($collectedEnvelope['collations']);
        $check($result['evidence'] === $collectedEnvelope,'Collector output agrees with exact supplied-evidence format.');
        $check(count($connections) === 1 && $connections[0][0] === 'MuOnline','One snapshot-backed session handles visibility and all metadata queries.');
        $check(count($driver->calls) === 7,'Two permission checks, one metadata fetch and two per-table catalog queries.');
        $check($driver->calls[0][1] === ['[dbo].[Factions]'] && $driver->calls[1][1] === ['[dbo].[Heroes]'],'Visibility object names bound as parameters.');
        $check($driver->calls[3][1] === ['dbo','Factions'] && strpos($driver->calls[3][0],'ic.is_included_column=0') !== false
            && strpos($driver->calls[3][0],'i.is_hypothetical=0') !== false,'Index query binds schema/table and excludes include-only/hypothetical rows.');
        $check($result['limitations'] === ['non_atomic_catalog_reads','no_persisted_freshness','no_activation_or_authorization'],'Collection explicitly does not establish atomicity, freshness or authorization.');
        foreach ([0,'0',false,null,2,'yes'] as $permission) {
            $driver->permission = $permission; $driver->calls = [];
            $throws(static function() use ($runtime,$provider): void { $runtime->collectGensReadEvidence($provider); },'Missing/unproven visibility rejects.',DomainException::class);
            $check(count($driver->calls) === 1,'Visibility failure stops before catalog queries.');
        }
        $driver->permission = 1;
        $goodKeys = $driver->keys;
        foreach (['missing_ordinal','duplicate','count_mismatch','flag_mismatch','bad_flag','wrong_table','bad_ordinal'] as $case) {
            $driver->keys = $goodKeys;
            if ($case === 'missing_ordinal') $driver->keys['Factions'][0]['key_count'] = 2;
            if ($case === 'duplicate') $driver->keys['Factions'][] = $driver->keys['Factions'][0];
            if ($case === 'count_mismatch' || $case === 'flag_mismatch') {
                $driver->keys['Factions'][] = $driver->keys['Factions'][0];
                $driver->keys['Factions'][1]['key_ordinal'] = 2;
                $driver->keys['Factions'][1][$case === 'count_mismatch' ? 'key_count' : 'is_unique'] = $case === 'count_mismatch' ? 2 : 0;
            }
            if ($case === 'bad_flag') $driver->keys['Factions'][0]['has_filter'] = null;
            if ($case === 'wrong_table') $driver->keys['Factions'][0]['table_name'] = 'Other';
            if ($case === 'bad_ordinal') $driver->keys['Factions'][0]['key_ordinal'] = 0;
            $throws(static function() use ($runtime,$provider): void { $runtime->collectGensReadEvidence($provider); },'Collector rejects '.$case.'.',DomainException::class);
        }
        $driver->keys = $goodKeys; $driver->keys['Factions'][0]['has_filter'] = 1;
        $check(!$runtime->collectGensReadEvidence($provider)['verification']['ok'],'Filtered keys remain visible but cannot prove unfiltered uniqueness.');
        $driver->keys = []; $check(!$runtime->collectGensReadEvidence($provider)['verification']['ok'],'Empty visible index result stays unsupported, not fabricated proof.');
        $driver->keys = $goodKeys;
        $goodCollations = $driver->collations; $driver->collations['Heroes'][0]['table_name'] = 'Other';
        $throws(static function() use ($runtime,$provider): void { $runtime->collectGensReadEvidence($provider); },'Wrong collation identity rejects.',DomainException::class);
        $driver->collations = $goodCollations; $driver->fail = true;
        $throws(static function() use ($runtime,$provider): void { $runtime->collectGensReadEvidence($provider); },'Collector driver failures propagate.',RuntimeException::class);
        $driver->fail = false;
        $driver->onQuery = static function() use ($config,$operational): void {
            $changed = $operational; $changed['game_autodraft']['active']['review_note'] = 'Changed during collection'; $config->save('webengine',$changed);
        };
        $throws(static function() use ($runtime,$provider): void { $runtime->collectGensReadEvidence($provider); },'Concurrent contract change rejects collected envelope.',DomainException::class);
        $config->save('webengine',$operational);
        $driver->onQuery = static function() use ($config,$operational): void { $changed = $operational; $changed['SQL_DB_NAME'] = 'ChangedTarget'; $config->save('webengine',$changed); };
        $throws(static function() use ($runtime,$provider): void { $runtime->collectGensReadEvidence($provider); },'Concurrent target change rejects collected envelope.',DomainException::class);
        $config->save('webengine',$operational);
        $bad = $operational; unset($bad['game_autodraft']['active']['gens_read']); $config->save('webengine',$bad);
        $beforeConnections = count($connections);
        $throws(static function() use ($runtime,$provider): void { $runtime->collectGensReadEvidence($provider); },'Absent declaration rejects collection before connection.',DomainException::class);
        $check(count($connections) === $beforeConnections,'Invalid collection preflight resolves no connection.');
        $throws(static function() use ($runtime,$provider): void { $runtime->collectGensReadEvidence($provider,'activation'); },'Unsupported approval rejects even with an invalid active declaration.',DomainException::class);
        $check(count($connections) === $beforeConnections,'Policy rejection cannot resolve a connection with invalid active state.');
    } finally {
        foreach (['webengine.json','webengine.json.lock'] as $file) if (is_file($directory.'/'.$file)) unlink($directory.'/'.$file);
        rmdir($directory);
    }
};