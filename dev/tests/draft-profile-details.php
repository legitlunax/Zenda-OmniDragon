<?php
declare(strict_types=1);
/** Optional public profile details: recording adapters, temporary JSON, no installed bootstrap. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
require_once $root . '/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\PublicSite\Profiles;

$groups = ['_TBL_CHR_'=>['_CLMN_CHR_NAME_', '_CLMN_CHR_ACCID_'],
    '_TBL_GUILD_'=>['_CLMN_GUILD_NAME_', '_CLMN_GUILD_NUMBER_', '_CLMN_GUILD_MASTER_'],
    '_TBL_GUILDMEMB_'=>['_CLMN_GUILDMEMB_NAME_']];
$map = ['_TBL_CHR_'=>'ReviewedHeroes', '_CLMN_CHR_NAME_'=>'ReviewedHero', '_CLMN_CHR_ACCID_'=>'ReviewedOwner',
    '_TBL_GUILD_'=>'ReviewedGuilds', '_CLMN_GUILD_NAME_'=>'ReviewedGuild', '_CLMN_GUILD_NUMBER_'=>'ReviewedId',
    '_CLMN_GUILD_MASTER_'=>'ReviewedMaster', '_TBL_GUILDMEMB_'=>'ReviewedMembers', '_CLMN_GUILDMEMB_NAME_'=>'ReviewedMembership'];
$modes = array_merge(['legacy', 'draft'], array_values(array_diff(array_keys($map), ['_TBL_CHR_', '_CLMN_CHR_NAME_'])));
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
};
if (($argv[1] ?? '') === '') {
    foreach ($modes as $mode) {
        $process = proc_open([PHP_BINARY, __FILE__, $mode], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, null, null, ['bypass_shell'=>true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start profile detail mode.');
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $status = proc_close($process);
        if ($status !== 0 || $errors !== '' || !preg_match('/PASS: (\d+) profile detail checks/', $output, $match)) {
            throw new RuntimeException($mode.': '.$output.$errors);
        }
        $checks += (int)$match[1];
    }
    echo 'PASS: '.$checks.' profile detail checks across '.count($modes)." isolated modes. No database, HTTP or activation.\n";
    exit;
}
$mode = (string)$argv[1];
if (!in_array($mode, $modes, true)) throw new RuntimeException('Unknown profile detail mode.');
final class ProfileDetailDatabase extends dB
{
    public array $queries = [];
    public bool $fail = false;
    public $owner = ['owner_account'=>' PrivateOwner '];
    public $guild = [['Admission'=>'approval', 'Members'=>17]];
    public function __construct() {}
    public function query_fetch_single($sql, $args = '') { $this->queries[]=[$sql,$args]; if ($this->fail) throw new RuntimeException('Synthetic failure'); return $this->owner; }
    public function query_fetch($sql, $args = '') { $this->queries[]=[$sql,$args]; if ($this->fail) throw new RuntimeException('Synthetic failure'); return $this->guild; }
    public function query($sql, $args = '') { throw new RuntimeException('Public details must not write.'); }
}
$temporary = sys_get_temp_dir().'/omni-profile-details-'.bin2hex(random_bytes(8));
mkdir($temporary, 0700);
try {
    $repository = new Repository($temporary);
    $settings = ['SQL_DB_HOST'=>'fixture', 'SQL_DB_PORT'=>1433, 'SQL_DB_NAME'=>'FixtureGame',
        'SQL_DB_2_NAME'=>'FixtureAccount', 'SQL_USE_2_DB'=>true, 'SQL_USE_3_DB'=>true, 'SQL_DB_3_NAME'=>'FixtureWeb',
        'SQL_DB_USER'=>'', 'SQL_DB_PASS'=>'', 'SQL_PDO_DRIVER'=>3, 'server_files'=>'xteam',
        'SQL_PASSWORD_ENCRYPTION'=>'none', 'SQL_ENABLE_MD5'=>false];
    if ($mode === 'legacy') {
        require $root.'/includes/config/xteam.tables.php';
        $repository->save('webengine', $settings);
        foreach ($map as $key=>$unused) $map[$key]=constant($key);
    } else {
        if ($mode !== 'draft') {
            unset($map[$mode]);
            if (isset($groups[$mode])) foreach ($groups[$mode] as $column) unset($map[$column]);
        }
        // Core account/character mappings are mandatory at contract validation;
        // only valid contracts with optional detail mappings absent reach reads.
        $map += ['_TBL_MI_'=>'ReviewedAccounts', '_CLMN_USERNM_'=>'ReviewedLogin', '_CLMN_PASSWD_'=>'ReviewedPassword',
            '_CLMN_MEMBID_'=>'ReviewedAccountId', '_TBL_MS_'=>'ReviewedStatus', '_CLMN_CONNSTAT_'=>'ReviewedOnline'];
        $groups['_TBL_MI_']=['_CLMN_USERNM_', '_CLMN_PASSWD_', '_CLMN_MEMBID_'];
        $groups['_TBL_MS_']=['_CLMN_CONNSTAT_'];
        $catalog=[];
        foreach ($groups as $table=>$columns) {
            if (!isset($map[$table])) continue;
            $selected=[];
            foreach ($columns as $key) if (isset($map[$key])) $selected[$key]=['label'=>$key];
            $catalog[$table]=['label'=>$table, 'connection'=>'MuOnline', 'table'=>['key'=>$table], 'columns'=>$selected];
        }
        $capabilities=['case_sensitive_password'=>false];
        $contract=['version'=>1, 'target'=>AutoDraftRuntime::target($settings), 'mappings'=>$map, 'catalog'=>$catalog,
            'adapter'=>['name'=>'Reviewed custom contract', 'commerce_family'=>'unconfigured', 'capabilities'=>$capabilities],
            'content'=>[], 'capabilities'=>$capabilities, 'limits'=>['character_slots'=>1], 'gens_rank_mode'=>'ordinal'];
        $repository->save('webengine', array_replace($settings, ['game_autodraft'=>['active'=>$contract]]));
        (new AutoDraftRuntime($repository))->load();
    }
    $repository->save('guilds', ['max_members'=>24]);
    $database=new ProfileDetailDatabase(); $connections=0;
    $provider=new ConnectionProvider($repository, false, static function () use ($database, &$connections) { ++$connections; return $database; });
    $links=new class {
        public array $accounts=[];
        public function findForAccount($account) { $this->accounts[]=$account; return ['discord_display_name'=>'Public display']; }
    };
    $profiles=new Profiles($provider, $repository, static function () use ($links) { return $links; });
    $check($connections===0, 'Construction is connection-free.');
    $missingOwner=in_array($mode, array_merge(['_TBL_CHR_'], $groups['_TBL_CHR_']), true);
    $missingGuild=$mode!=='legacy' && $mode!=='draft' && !$missingOwner;
    $discord=$profiles->discord("Hero'_");
    if ($missingOwner) {
        $check($discord===null && $connections===0 && $database->queries===[] && $links->accounts===[], 'Missing ownership mappings stop before connections, SQL and private link resolution.');
    } else {
        $check($discord===['discord_display_name'=>'Public display'] && $links->accounts===['PrivateOwner'], 'Only public link data is returned; private owner is trimmed.');
        $check($database->queries[0]===['SELECT '.$map['_CLMN_CHR_ACCID_'].' AS owner_account FROM '.$map['_TBL_CHR_'].' WHERE '.$map['_CLMN_CHR_NAME_'].' = ?', ["Hero'_"]], 'Ownership SQL preserves rendering and binds the name with reviewed identifiers.');
        foreach ([null, ['owner_account'=>' '], ['owner_account'=>42]] as $owner) {
            $database->owner=$owner;
            $check($profiles->discord('Missing')===null && count($links->accounts)===1, 'Invalid owners never reach link resolution.');
        }
    }
    $database->queries=[]; $connections=0;
    $guild=$profiles->guild("Guild'_", 2);
    $fallback=['Admission'=>'open', 'Members'=>2, 'Capacity'=>24];
    if ($missingGuild) {
        $check($guild===$fallback && $connections===0 && $database->queries===[], 'Missing guild mappings retain optional fallback without guessed SQL.');
    } else {
        $check($guild===['Admission'=>'approval', 'Members'=>17, 'Capacity'=>24], 'Independent guild details preserve admission, member count and capacity.');
        $expected="SELECT TOP 1 COALESCE(s.Admission,'open') AS Admission,(SELECT COUNT(*) FROM [".$map['_TBL_GUILDMEMB_']."] gm WHERE gm.[".$map['_CLMN_GUILDMEMB_NAME_']."]=g.[".$map['_CLMN_GUILD_NAME_']."]) AS Members FROM [".$map['_TBL_GUILD_']."] g LEFT JOIN [FixtureWeb].dbo.[ZendaWeb_GUILD_SETTINGS] s ON s.GuildId=g.[".$map['_CLMN_GUILD_NUMBER_']."] AND s.GuildName=g.[".$map['_CLMN_GUILD_NAME_']."] AND s.MasterName=g.[".$map['_CLMN_GUILD_MASTER_']."] WHERE g.[".$map['_CLMN_GUILD_NAME_']."]=CAST(? AS varchar(8))";
        $check($database->queries===[[$expected,["Guild'_"]]], 'Guild SQL preserves reviewed joins, casts, bound name and website database qualification.');
        foreach ([null, []] as $rows) { $database->guild=$rows; $check($profiles->guild('Empty',2)===$fallback, 'Successful-empty guild reads retain optional fallback.'); }
    }
    $database->fail=true;
    $check($profiles->discord('Unavailable')===null, 'Discord read errors remain optional.');
    $check($profiles->guild('Unavailable',2)===$fallback, 'Guild read errors preserve optional fallback.');
    echo 'PASS: '.$checks." profile detail checks.\n";
} finally {
    foreach (glob($temporary.'/*') ?: [] as $file) if (is_file($file)) unlink($file);
    rmdir($temporary);
}