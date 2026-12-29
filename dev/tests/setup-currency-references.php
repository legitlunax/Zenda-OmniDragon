<?php
declare(strict_types=1);
/** Read-only reference review and explicit future binding fixtures. No installed config or SQL. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2).'/install/lib/SetupCurrencies.php';

final class SetupReferenceDatabaseFixture
{
    public array $definitions = [];
    public array $queries = [];
    public int $writes = 0;
    public array $metadata = [];
    public function __construct()
    {
        $this->metadata['RefWeb.dbo.ZendaWeb_CREDITS_CONFIG'] = self::columns(['config_id'=>'int','config_title'=>'varchar','config_database'=>'varchar','config_table'=>'varchar','config_credits_col'=>'varchar','config_user_col'=>'varchar','config_user_col_id'=>'varchar','config_checkonline'=>'tinyint','config_display'=>'tinyint']);
        $this->metadata['RefWeb.dbo.MEMB_INFO'] = self::columns(['memb_guid'=>'int','memb___id'=>'varchar','mail_addr'=>'varchar']);
        $this->metadata['RefWeb.dbo.MEMB_STAT'] = self::columns(['memb___id'=>'varchar','ConnectStat'=>'int']);
        $this->metadata['RefWeb.dbo.ZendaWeb_VOTESHOP_POINTS'] = self::columns(['user_id'=>'int','points'=>'int']);
        $this->metadata['RefGame.dbo.CashShopData'] = self::columns(['AccountID'=>'varchar','WCoinC'=>'int','WCoinP'=>'int','GoblinPoint'=>'int','Ruud'=>'int']);
        $this->metadata['RefGame.dbo.Character'] = self::columns(['Name'=>'varchar','AccountID'=>'varchar','Ruud'=>'int']);
    }
    private static function columns(array $fields): array
    {
        $columns = [];
        foreach ($fields as $name=>$type) $columns[] = ['name'=>$name,'type'=>$type,'precision'=>10,'scale'=>0,'computed'=>0,'identity_col'=>0,'nullable'=>0,'default_id'=>0];
        return $columns;
    }
    public function fetchAllOrFail(string $sql, array $params = []): array
    {
        $this->queries[] = $sql;
        if (strpos($sql, 'sys.columns') !== false && preg_match('/FROM \[([^\]]+)\]\.sys\.columns/', $sql, $match)) return $this->metadata[$match[1].'.'.$params[0].'.'.$params[1]] ?? [];
        if ($sql === 'SELECT * FROM [RefWeb].[dbo].[ZendaWeb_CREDITS_CONFIG] ORDER BY config_id ASC') return $this->definitions;
        throw new LogicException('Reference fixture forbids balances, players, purchases and unrelated reads.');
    }
    public function executeOrFail(string $sql, array $params = []): int { $this->writes++; throw new LogicException('Reference fixture forbids every write.'); }
}
function referenceDefinition(int $id, string $title, string $table, string $balance, string $owner, string $ownerType, string $database = 'MuOnline'): array
{
    return ['config_id'=>$id,'config_title'=>$title,'config_database'=>$database,'config_table'=>$table,'config_credits_col'=>$balance,'config_user_col'=>$owner,'config_user_col_id'=>$ownerType,'config_checkonline'=>0,'config_display'=>1];
}
$checks = 0;
function referenceCheck(bool $pass, string $message): void { global $checks; if (!$pass) throw new RuntimeException('Currency reference assertion failed: '.$message); $checks++; }
function referenceReject(callable $operation, string $message): void { try { $operation(); } catch (DomainException $error) { referenceCheck(true, $message); return; } throw new RuntimeException('Expected rejection: '.$message); }
function referenceHelper(SetupReferenceDatabaseFixture $db, array $shop, array $community): SetupCurrencies
{
    return new SetupCurrencies($db, ['SQL_DB_NAME'=>'RefGame','SQL_DB_2_NAME'=>'RefWeb','SQL_USE_2_DB'=>true], $shop, $community);
}

$db = new SetupReferenceDatabaseFixture();
$db->definitions = [
    referenceDefinition(17,'Paid Coins','CashShopData','WCoinC','AccountID','username'),
    referenceDefinition(23,'Hunt Points','CashShopData','WCoinP','AccountID','username'),
    referenceDefinition(42,'Zenda Point','ZendaWeb_VOTESHOP_POINTS','points','user_id','userid','Me_MuOnline'),
    referenceDefinition(91,'Character Ruud','Character','Ruud','Name','character')
];
$shop = ['cashshop_table'=>'CashShopData','cashshop_id_col'=>'AccountID','cashshop_coin_col_wcoinc'=>'WCoinC','coins'=>[
    ['name'=>'Paid pack','code'=>'paid','credit_type'=>'credit:17','amount'=>1000,'price'=>3.75,'enabled'=>true],
    ['name'=>'Missing wallet pack','credit_type'=>'credit:7','amount'=>100,'price'=>1,'enabled'=>false],
    ['name'=>'Legacy hunt pack','credit_type'=>'wcoinp','amount'=>500,'price'=>2,'enabled'=>true],
    ['name'=>'Unsupported recipient','credit_type'=>'credit:91','amount'=>1,'price'=>10,'enabled'=>true]
]];
$community = ['points_name'=>'Saved community label','points_credit_config'=>'credit:7','coin_rewards'=>[
    ['name'=>'Paid reward','code'=>'reward','credit_type'=>'credit:17','amount'=>100,'cost'=>10,'enabled'=>true],
    ['name'=>'Hunt reward','credit_type'=>'credit:23','amount'=>75,'cost'=>5,'enabled'=>false]
]];
$helper = referenceHelper($db, $shop, $community);
$rows = $helper->bindingRows();
referenceCheck(count($rows) === 7 && !$db->queries && !$db->writes, 'binding labels are pure supplied configuration');
referenceCheck($helper->configurationPatches([], []) === ['vipshop'=>[], 'voteshop'=>[]] && !$db->queries, 'config-only recovery patches require no catalog or metadata reads');
referenceCheck($rows[0]['scope'] === 'vipshop' && $rows[0]['index'] === 0 && $rows[6]['scope'] === 'points' && $rows[6]['index'] === null, 'binding indexes and points role are stable');
$status = $helper->referenceStatus();
referenceCheck($status[0]['available'] && $status[0]['account_usable'] && $status[0]['status'] === 'ready', 'existing account destination metadata is available');
referenceCheck($status[0]['mapping']['config_credits_col'] === 'WCoinC' && $status[0]['resolved_reference'] === 'credit:17', 'review returns actual existing mapping');
referenceCheck(!$status[1]['available'] && $status[1]['status'] === 'missing', 'stale saved ID is unavailable even on disabled packages');
referenceCheck($status[2]['status'] === 'legacy' && $status[2]['resolved_reference'] === 'credit:23', 'legacy token resolves only an exact physical matching configuration');
referenceCheck($status[3]['available'] && !$status[3]['account_usable'] && $status[3]['status'] === 'incompatible', 'existing character wallet is flagged for account storefront use');
referenceCheck(!$status[6]['available'], 'stale community earning and spending reference flagged');
referenceCheck(!$db->writes, 'reference review reads definitions/metadata only');

$selected = ['wcoinc'=>$db->definitions[0],'wcoinp'=>$db->definitions[1],'points'=>$db->definitions[2],'ruud'=>$db->definitions[3]];
$bindings = ['vipshop'=>[1=>'wcoinc',3=>'wcoinp'], 'voteshop'=>[1=>'wcoinc'], 'points'=>'points'];
referenceCheck($helper->validateBindings($selected, $bindings) === $bindings && !$db->writes, 'explicit future bindings validate before writes');
referenceCheck($helper->validateBindings($selected, ['vipshop'=>[0=>''], 'points'=>'']) === [], 'blank bindings preserve saved destinations');
foreach ([
    ['vipshop'=>[99=>'wcoinc']], ['voteshop'=>[99=>'wcoinp']], ['orders'=>[0=>'wcoinc']],
    ['vipshop'=>'wcoinc'], ['vipshop'=>[0=>['wcoinc']]], ['points'=>['points']],
    ['points'=>'unselected'], ['vipshop'=>[0=>'ruud']], ['points'=>'ruud']
] as $invalid) referenceReject(static function () use ($helper, $selected, $invalid) { $helper->validateBindings($selected, $invalid); }, 'invalid scope/index/selection/recipient rejected');
$registered = ['references'=>['wcoinc'=>'credit:17','wcoinp'=>'credit:23','points'=>'credit:42','ruud'=>'credit:91'], 'created'=>[], 'preserved'=>[]];
$patches = $helper->configurationPatches($registered, $bindings);
referenceCheck($patches['vipshop']['coins'][1]['credit_type'] === 'credit:17' && $patches['vipshop']['coins'][3]['credit_type'] === 'credit:23', 'only explicitly chosen storefront rows rebound');
referenceCheck($patches['vipshop']['coins'][0] === $shop['coins'][0] && $patches['vipshop']['coins'][2] === $shop['coins'][2], 'unselected future storefront rows preserved exactly');
referenceCheck($patches['voteshop']['coin_rewards'][1]['credit_type'] === 'credit:17' && $patches['voteshop']['coin_rewards'][0] === $community['coin_rewards'][0], 'only explicitly chosen reward row rebound');
referenceCheck($patches['voteshop']['points_credit_config'] === 'credit:42' && !isset($patches['voteshop']['points_name']), 'explicit community role may replace stale ref while retaining saved label');
foreach ($patches['vipshop']['coins'] as $index=>$pack) {
    unset($pack['credit_type']); $original = $shop['coins'][$index]; unset($original['credit_type']);
    referenceCheck($pack === $original, 'future amount/price/enabled/text fields preserved');
}
foreach ($patches['voteshop']['coin_rewards'] as $index=>$pack) {
    unset($pack['credit_type']); $original = $community['coin_rewards'][$index]; unset($original['credit_type']);
    referenceCheck($pack === $original, 'future reward cost/amount/enabled/text fields preserved');
}
$preserve = $helper->configurationPatches($registered);
referenceCheck(!isset($preserve['vipshop']['coins']) && !isset($preserve['voteshop']['coin_rewards']) && !isset($preserve['voteshop']['points_credit_config']), 'omitted bindings preserve all existing future references');
referenceCheck(!$db->writes && $shop['coins'][1]['credit_type'] === 'credit:7' && $community['points_credit_config'] === 'credit:7', 'only returned future patches change; supplied config, definitions and history untouched');

$freshDb = new SetupReferenceDatabaseFixture();
$fresh = referenceHelper($freshDb, $shop, $community);
$beforeRegistration = $fresh->referenceStatus();
referenceCheck(!$beforeRegistration[0]['available'] && !$beforeRegistration[6]['available'], 'fresh target must review old saved IDs before allocation');
$freshDb->definitions[] = referenceDefinition(17,'A different newly allocated wallet','CashShopData','WCoinP','AccountID','username');
referenceCheck(!$beforeRegistration[0]['available'], 'pre-registration review result does not turn valid after colliding numeric ID is allocated');
$colliding = referenceHelper($freshDb, $shop, $community)->referenceStatus();
referenceCheck($colliding[0]['available'] && $colliding[0]['mapping']['config_credits_col'] === 'WCoinP', 'review exposes actual mapping so parent can require explicit confirmation on changed database');

$legacy = referenceHelper($db, [], ['points_credit_config'=>''])->referenceStatus();
referenceCheck($legacy[0]['status'] === 'legacy' && $legacy[0]['available'] && $legacy[0]['mapping']['config_table'] === 'ZendaWeb_VOTESHOP_POINTS', 'blank points reference validates direct legacy website storage');
$invalid = referenceHelper($db, ['coins'=>[['credit_type'=>'credit:0'],['credit_type'=>['unsafe']],['credit_type'=>'Credit:17'],['credit_type'=>'credit:17 ']]], [])->referenceStatus();
foreach (array_slice($invalid, 0, 4) as $row) referenceCheck(!$row['available'] && $row['status'] === 'invalid', 'malformed reference format/type unavailable');
referenceReject(static function () use ($db) { referenceHelper($db, ['coins'=>'invalid'], [])->bindingRows(); }, 'malformed package container rejected');
referenceReject(static function () use ($db) { referenceHelper($db, ['coins'=>['invalid']], [])->bindingRows(); }, 'malformed package entry rejected');
foreach ($db->queries as $sql) referenceCheck(strpos($sql, 'sys.columns') !== false || strpos($sql, 'ZendaWeb_CREDITS_CONFIG') !== false, 'only metadata/definition queries issued');
echo 'PASS: '.$checks." setup currency reference checks. Synthetic metadata only; no installed configuration, balances or history.\n";
