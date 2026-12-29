<?php
declare(strict_types=1);
/** Synthetic native schema and recording adapters only; no installed bootstrap or connections. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
require_once $root.'/includes/backend/autoload.php';
use WebEngine\Backend\CastleSiege\SqlRepository;
use WebEngine\Backend\Commerce\CreditCurrencies;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\AutoDraftRuntime;

$groups = [
    '_TBL_MUCASTLE_DATA_'=>['_CLMN_MCD_MAPSRVGRP_','_CLMN_MCD_START_','_CLMN_MCD_END_','_CLMN_MCD_ENDED_','_CLMN_MCD_LIST_SET_','_CLMN_MCD_OCCUPY_','_CLMN_MCD_GUILD_OWNER_','_CLMN_MCD_MONEY_','_CLMN_MCD_TRC_','_CLMN_MCD_TRS_','_CLMN_MCD_THZ_'],
    '_TBL_GUILD_'=>['_CLMN_GUILD_NUMBER_','_CLMN_GUILD_NAME_','_CLMN_GUILD_MASTER_','_CLMN_GUILD_LOGO_','_CLMN_GUILD_UNION_'],
    '_TBL_GUILDMEMB_'=>['_CLMN_GUILDMEMB_CHAR_','_CLMN_GUILDMEMB_NAME_'],
    '_TBL_CHR_'=>['_CLMN_CHR_NAME_','_CLMN_CHR_ACCID_','_CLMN_CHR_LVL_'],
    '_TBL_MI_'=>['_CLMN_MEMBID_','_CLMN_USERNM_','_CLMN_PASSWD_'],
    '_TBL_MS_'=>['_CLMN_CONNSTAT_'],
    '_TBL_MUCASTLE_RS_'=>['_CLMN_MCRS_MAPSRVGRP_','_CLMN_MCRS_GUILD_','_CLMN_MCRS_MARKS_','_CLMN_MCRS_GIVEUP_','_CLMN_MCRS_SEQNUM_'],
    '_TBL_MUCASTLE_SGL_'=>['_CLMN_MCSGL_MAPSRVGRP_','_CLMN_MCSGL_GNAME_','_CLMN_MCSGL_GID_','_CLMN_MCSGL_GINV_','_CLMN_MCSGL_GSCORE_'],
];
// Every optional native identifier is independently omitted from a valid contract.
$mandatory = ['_TBL_MI_','_CLMN_MEMBID_','_CLMN_USERNM_','_CLMN_PASSWD_','_TBL_CHR_','_CLMN_CHR_NAME_','_TBL_MS_','_CLMN_CONNSTAT_'];
$keys = [];
foreach ($groups as $table=>$columns) { $keys[]=$table; foreach ($columns as $key) $keys[]=$key; }
$modes = array_merge(['legacy','draft'], array_values(array_diff($keys, $mandatory)));
$checks=0;
$check=static function (bool $ok, string $label) use (&$checks): void { if (!$ok) throw new RuntimeException('FAIL: '.$label); ++$checks; };
if (($argv[1] ?? '') === '') {
    foreach ($modes as $mode) {
        $process=proc_open([PHP_BINARY,__FILE__,$mode],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start siege mode.');
        fclose($pipes[0]); $output=stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors=stream_get_contents($pipes[2]); fclose($pipes[2]); $status=proc_close($process);
        if ($status!==0 || $errors!=='' || !preg_match('/PASS: (\d+) draft siege checks/', $output,$match)) throw new RuntimeException($mode.': '.$output.$errors);
        $checks+=(int)$match[1];
    }
    echo 'PASS: '.$checks.' draft siege checks across '.count($modes)." isolated modes. No installed SQL, HTTP or activation.\n"; exit;
}
$mode=(string)$argv[1];
if (!in_array($mode,$modes,true)) throw new RuntimeException('Unknown siege mode.');
final class DraftSiegeDatabase
{
    public array $queries=[], $schema=[];
    public function fetchOneTypedOrFail(string $sql,array $args=[]): ?array
    {
        $this->queries[]=[$sql,$args];
        if (strpos($sql,'COL_LENGTH')!==false) {
            // All guessed identifiers appear physically present too. Availability
            // must be decided by the reviewed contract, not by a lucky probe.
            return ['column_length'=>4];
        }
        throw new RuntimeException('Unexpected single read: '.$sql);
    }
    public function fetchAllTypedOrFail(string $sql,array $args=[]): array
    {
        $this->queries[]=[$sql,$args];
        if (strpos($sql,'indexes i JOIN')!==false) {
            $sets=[['id']];
            if (strpos($args[0],'_CYCLES]')!==false) $sets=array_merge($sets,[['cycle_key'],['map_group','cycle_start','cycle_end']]);
            elseif (strpos($args[0],'_AWARDS]')!==false) $sets[]=['cycle_id','user_id'];
            elseif (strpos($args[0],'_REGISTRATIONS]')!==false) $sets[]=['cycle_key','guild_id'];
            $rows=[]; foreach ($sets as $ix=>$fields) foreach ($fields as $ord=>$field) $rows[]=['index_id'=>$ix+1,'column_name'=>$field,'key_ordinal'=>$ord+1];
            return $rows;
        }
        if (strpos($sql,'history_row')!==false) return [];
        // Validate referenced aliases against an independently supplied schema.
        preg_match_all('/\b(?:FROM|JOIN) (\[[^\]]+\]\.\[dbo\]\.\[[^\]]+\])(?: ([a-z]+)\b)?/i',$sql,$tables,PREG_SET_ORDER);
        $aliases=[];
        foreach ($tables as $table) {
            if (!isset($this->schema[$table[1]])) throw new RuntimeException('Unreviewed table in native SQL: '.$sql);
            if (isset($table[2]) && !in_array(strtoupper($table[2]),['WHERE','ORDER','WITH'],true)) $aliases[$table[2]]=$table[1];
        }
        preg_match_all('/\b([a-z]+)\.\[([^\]]+)\]/',$sql,$columns,PREG_SET_ORDER);
        foreach ($columns as $column) if (!isset($aliases[$column[1]],$this->schema[$aliases[$column[1]]][$column[2]])) throw new RuntimeException('Unreviewed join column: '.$sql);
        if (strpos($sql,' AS [group]')!==false) return [['group'=>3,'cycle_start'=>'2026-10-05','cycle_end'=>'2026-10-19','ended'=>0,'list_set'=>1,'occupied'=>0,'owner'=>'','treasury'=>'1000.0000','store'=>3,'chaos'=>2,'hunt'=>5]];
        $guild=['guild_id'=>7,'guild_name'=>'Guard','master_name'=>'Master','mark'=>'','union_id'=>0,'member_count'=>1];
        if (strpos($sql,' AS user_id,')!==false) return [['user_id'=>19,'username'=>'Player','character'=>'Master','guild_id'=>7,'guild_name'=>'Guard','master'=>1]];
        if (strpos($sql,' AS side,')!==false) return [array_replace($guild,['side'=>1,'is_primary'=>1,'score'=>5])];
        if (strpos($sql,' AS character,')!==false) return [array_replace($guild,['character'=>'Master','level'=>400])];
        if (strpos($sql,' AS registered_name,')!==false) return [];
        throw new RuntimeException('Unexpected native read: '.$sql);
    }
    public function executeTypedOrFail(string $sql,array $args=[]): int { throw new RuntimeException('Read fixture attempted a mutation.'); }
}
$temporary=sys_get_temp_dir().'/omni-siege-'.bin2hex(random_bytes(8)); mkdir($temporary,0700);
try {
    $settings=['SQL_DB_HOST'=>'fixture','SQL_DB_PORT'=>1433,'SQL_DB_NAME'=>'FixtureGame','SQL_DB_2_NAME'=>'FixtureAccount','SQL_USE_2_DB'=>true,'SQL_DB_USER'=>'','SQL_DB_PASS'=>'','SQL_PDO_DRIVER'=>3,'SQL_PASSWORD_ENCRYPTION'=>'none','SQL_ENABLE_MD5'=>false,'server_files'=>'xteam'];
    $map=[]; foreach ($keys as $key) $map[$key]='Reviewed'.trim($key,'_');
    $physical=$map;
    if ($mode==='legacy') {
        require $root.'/includes/config/xteam.tables.php';
        foreach ($keys as $key) $map[$key]=$physical[$key]=constant($key);
    } else {
        unset($map[$mode]);
        if (isset($groups[$mode])) foreach ($groups[$mode] as $key) unset($map[$key]);
        $catalog=[];
        foreach ($groups as $table=>$columns) {
            if (!isset($map[$table])) continue;
            $fields=[]; foreach ($columns as $key) if (isset($map[$key])) $fields[$key]=['label'=>$key];
            $catalog[$table]=['label'=>$table,'connection'=>$table==='_TBL_MI_'?'Me_MuOnline':'MuOnline','table'=>['key'=>$table],'columns'=>$fields];
        }
        $capabilities=['castle_siege'=>true,'case_sensitive_password'=>false];
        $contract=['version'=>1,'target'=>AutoDraftRuntime::target($settings),'mappings'=>$map,'catalog'=>$catalog,'adapter'=>['name'=>'Reviewed siege','commerce_family'=>'unconfigured','capabilities'=>$capabilities],'content'=>[],'capabilities'=>$capabilities,'limits'=>['character_slots'=>1],'gens_rank_mode'=>'ordinal'];
        $repository=new Repository($temporary);
        $repository->save('webengine',array_replace($settings,['game_autodraft'=>['active'=>$contract]]));
        (new AutoDraftRuntime($repository))->load();
        // A foreign constant cannot extend the reviewed mapping.
        if (isset($physical[$mode])) define($mode, $physical[$mode]);
    }
    $db=new DraftSiegeDatabase();
    foreach ($groups as $table=>$columns) {
        $name='['.($table==='_TBL_MI_'?'FixtureAccount':'FixtureGame').'].[dbo].['.$physical[$table].']';
        $db->schema[$name]=[];
        foreach ($columns as $key) $db->schema[$name][$physical[$key]]=true;
    }
    $repo=new SqlRepository($db,new CreditCurrencies($db,$settings));
    $check($db->queries===[], 'Construction never queries.');
    $support=$repo->support();
    $check($support['ledger_ready'], 'Website ledger readiness remains independent.');
    foreach ($db->queries as [$sql,$args]) {
        if (strpos($sql,'COL_LENGTH')===false || strpos($args[0],'ZendaWeb_')!==false) continue;
        $check(isset($db->schema[$args[0]][$args[1]]), 'Native metadata probes name reviewed identifiers only.');
    }
    if ($mode==='legacy' || $mode==='draft') {
        $check($support['native_ready'], 'Complete reviewed schema supports native reads.');
        $snapshot=$repo->snapshot(3,true);
        $check($snapshot['roster'][0]['user_id']===19 && $snapshot['tax']['treasury']==='1000.0000', 'Snapshot preserves roster and exact treasury.');
        $guild=$repo->guildForCharacter('Player','Master');
        $check($guild['level']===400 && $guild['guild_id']===7, 'Reviewed guild ownership query preserves result.');
        $sql=implode("\n",array_column($db->queries,0));
        $check(strpos($sql,'a.['.$physical['_CLMN_USERNM_'].'] COLLATE DATABASE_DEFAULT=c.['.$physical['_CLMN_CHR_ACCID_'].'] COLLATE DATABASE_DEFAULT')!==false, 'Roster joins reviewed account and character owners.');
        $check(strpos($sql,'[FixtureAccount].[dbo].['.$physical['_TBL_MI_'].'] a')!==false, 'Roster retains split account database.');
    } else {
        $check(!$support['native_ready'], 'Unreviewed identifier cannot become available through a legacy guess.');
        $check(strpos(implode(' ', $support['diagnostics']),$mode)!==false, 'Readiness names the missing reviewed mapping.');
        $before=count($db->queries);
        foreach ([static function () use ($repo): void { $repo->snapshot(3,true); },static function () use ($repo): void { $repo->guildForCharacter('Player','Master'); }] as $operation) {
            try { $operation(); $check(false,'Incomplete native read must reject.'); }
            catch (DomainException $error) { $check(count($db->queries)===$before,'Incomplete native reads stop before querying rows.'); }
        }
        $check($repo->history(10,0,3)===[], 'Website history remains readable with native integration unavailable.');
    }
    echo 'PASS: '.$checks." draft siege checks.\n";
} finally {
    foreach (glob($temporary.'/*') ?: [] as $file) if (is_file($file)) unlink($file);
    rmdir($temporary);
}
