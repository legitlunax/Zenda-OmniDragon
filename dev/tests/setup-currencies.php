<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2).'/install/lib/SetupCurrencies.php';

/** Metadata/configuration-only model: every other query is rejected. */
final class SetupCurrencyDatabaseFixture
{
    public array $metadata = [];
    public array $definitions = [];
    public array $queries = [];
    public int $writes = 0;
    public int $deletes = 0;
    public int $identity = 0;
    public bool $failDelete = false;
    public ?int $failAt = null;
    public bool $active = false;
    public $db;
    public function __construct()
    {
        $this->db = $this;
        $this->metadata['FixtureWeb.dbo.ZendaWeb_CREDITS_CONFIG'] = self::columns(['config_id'=>'int', 'config_title'=>'varchar', 'config_database'=>'varchar', 'config_table'=>'varchar', 'config_credits_col'=>'varchar', 'config_user_col'=>'varchar', 'config_user_col_id'=>'varchar', 'config_checkonline'=>'tinyint', 'config_display'=>'tinyint']);
        $this->metadata['FixtureWeb.dbo.MEMB_INFO'] = self::columns(['memb_guid'=>'int', 'memb___id'=>'varchar', 'mail_addr'=>'varchar']);
        $this->metadata['FixtureWeb.dbo.MEMB_STAT'] = self::columns(['memb___id'=>'varchar', 'ConnectStat'=>'int']);
        $this->metadata['FixtureWeb.dbo.ZendaWeb_VOTESHOP_POINTS'] = self::columns(['user_id'=>'int', 'points'=>'int']);
        $this->metadata['FixtureGame.dbo.CashShopData'] = self::columns(['AccountID'=>'varchar', 'WCoinC'=>'int', 'WCoinP'=>'int', 'GoblinPoint'=>'int']);
        $this->metadata['FixtureGame.dbo.Character'] = self::columns(['Name'=>'varchar', 'AccountID'=>'varchar', 'Ruud'=>'int']);
    }
    public static function columns(array $types): array
    {
        $columns = [];
        foreach ($types as $name=>$type) $columns[] = ['name'=>$name, 'type'=>$type, 'precision'=>10, 'scale'=>0, 'computed'=>0, 'identity_col'=>0, 'nullable'=>0, 'default_id'=>0];
        return $columns;
    }
    public function fetchAllOrFail(string $sql, array $parameters = []): array
    {
        $this->queries[] = $sql;
        if (strpos($sql, 'sys.columns') !== false) {
            if (!preg_match('/FROM \[([^\]]+)\]\.sys\.columns/', $sql, $match) || count($parameters) !== 2) throw new LogicException('Malformed fixture metadata request.');
            return $this->metadata[$match[1].'.'.$parameters[0].'.'.$parameters[1]] ?? [];
        }
        if (preg_match('/\ASELECT \* FROM \[FixtureWeb\]\.\[dbo\]\.\[ZendaWeb_CREDITS_CONFIG\]/', $sql)) return $this->definitions;
        throw new LogicException('Fixture forbids all player and unrelated reads.');
    }
    public function executeOrFail(string $sql, array $parameters): int
    {
        $this->queries[] = $sql;
        if ($this->active && $sql === 'DELETE FROM [FixtureWeb].[dbo].[ZendaWeb_CREDITS_CONFIG] WHERE config_id = ?' && count($parameters) === 1) {
            if ($this->failDelete) return 0;
            foreach ($this->definitions as $index=>$row) if ($row['config_id'] === $parameters[0]) {
                array_splice($this->definitions, $index, 1); ++$this->deletes; return 1;
            }
            return 0;
        }
        if (!$this->active || strpos($sql, 'INSERT INTO [FixtureWeb].[dbo].[ZendaWeb_CREDITS_CONFIG] ') !== 0 || count($parameters) !== 8) throw new LogicException('Fixture allows transactional definition inserts only.');
        if ($this->failAt !== null && $this->writes + 1 === $this->failAt) throw new RuntimeException('Synthetic insertion failure.');
        $keys = ['config_title', 'config_database', 'config_table', 'config_credits_col', 'config_user_col', 'config_user_col_id', 'config_checkonline', 'config_display'];
        $ids = array_column($this->definitions, 'config_id');
        $this->identity = max($this->identity, $ids ? max($ids) : 0) + 1;
        $this->definitions[] = array_merge(['config_id'=>$this->identity], array_combine($keys, $parameters));
        ++$this->writes;
        return 1;
    }
    public function inTransaction(): bool { return $this->active; }
    public function transaction(callable $work)
    {
        if ($this->active) throw new LogicException('Fixture forbids nested transactions.');
        $before = $this->definitions;
        $writes = $this->writes;
        $deletes = $this->deletes;
        $this->active = true;
        try { return $work($this); }
        catch (Throwable $error) { $this->definitions = $before; $this->writes = $writes; $this->deletes = $deletes; throw $error; }
        finally { $this->active = false; }
    }
}
$checks = 0;
function setupCurrencyCheck(bool $pass, string $message): void { global $checks; if (!$pass) throw new RuntimeException($message); ++$checks; }
function setupCurrencyReject(callable $work, string $message): void { try { $work(); } catch (DomainException $error) { setupCurrencyCheck(true, $message); return; } throw new RuntimeException($message); }
function setupCurrencyHelper(SetupCurrencyDatabaseFixture $db, array $shop = [], array $community = [], array $mappings = []): SetupCurrencies
{
    return new SetupCurrencies($db, ['SQL_DB_NAME'=>'FixtureGame', 'SQL_DB_2_NAME'=>'FixtureWeb', 'SQL_USE_2_DB'=>true], $shop, $community, $mappings);
}

$db = new SetupCurrencyDatabaseFixture();
$helper = setupCurrencyHelper($db);
$suggestions = $helper->suggestions();
setupCurrencyCheck(array_keys($suggestions) === ['wcoinc', 'wcoinp', 'goblinpoint', 'ruud', 'points'], 'All requested currencies have presets.');
foreach ($suggestions as $key=>$row) {
    setupCurrencyCheck($row['valid'] && $row['detected'], 'Available preset '.$key.' is validated.');
    setupCurrencyCheck($row['existing_id'] === null && $row['reference'] === null, 'Fresh preset has no invented saved ID.');
}
setupCurrencyCheck($suggestions['ruud']['config_table'] === 'Character' && $suggestions['ruud']['config_user_col_id'] === 'character', 'Native character Ruud is correctly owned.');
setupCurrencyCheck(!$suggestions['ruud']['account_usable'] && $suggestions['ruud']['reason'] !== '', 'Character-only Ruud includes account-shop limitation.');
setupCurrencyCheck($suggestions['points']['config_database'] === 'Me_MuOnline' && $suggestions['points']['config_user_col_id'] === 'userid', 'Zenda Point uses the existing website ledger.');
setupCurrencyCheck($suggestions['points']['config_checkonline'] === 0 && $suggestions['wcoinc']['config_checkonline'] === 1, 'Native and website presets keep appropriate online policies.');
$selected = ['wcoinc'=>$suggestions['wcoinc'], 'wcoinp'=>$suggestions['wcoinp'], 'goblinpoint'=>$suggestions['goblinpoint'], 'points'=>$suggestions['points']];
$plan = $helper->plan($selected);
setupCurrencyCheck(count($plan['entries']) === 4 && $db->writes === 0, 'Review plan performs no writes.');
$registered = $helper->register($selected);
setupCurrencyCheck(count($registered['created']) === 4 && count($registered['preserved']) === 0, 'Fresh setup registers definitions.');
setupCurrencyCheck($registered['references']['points'] === 'credit:4', 'Website modules receive canonical references.');
$before = $db->definitions;
$repeat = $helper->register($selected);
setupCurrencyCheck($db->definitions === $before && !$repeat['created'] && count($repeat['preserved']) === 4, 'Repeated setup preserves every saved definition and ID.');
$patches = $helper->configurationPatches($registered);
setupCurrencyCheck($patches['voteshop'] === ['points_credit_config'=>'credit:4', 'points_name'=>'Community Point'], 'Missing Community Rewards settings receive account points reference.');
setupCurrencyCheck($patches['vipshop']['cashshop_coin_col_wcoinp'] === 'WCoinP' && $patches['vipshop']['cashshop_table'] === 'CashShopData', 'Missing native shop mappings receive detected values.');
$existingShop = ['cashshop_table'=>'CashShopData', 'cashshop_id_col'=>'AccountID', 'cashshop_coin_col_wcoinc'=>'WCoinC', 'coins'=>[['credit_type'=>'credit:1', 'amount'=>1000]]];
$existingCommunity = ['points_credit_config'=>'credit:1', 'points_name'=>'Saved Label', 'coin_rewards'=>[['credit_type'=>'credit:2']]];
$preserveHelper = setupCurrencyHelper($db, $existingShop, $existingCommunity);
$preservePatch = $preserveHelper->configurationPatches($registered);
setupCurrencyCheck($preservePatch['voteshop'] === [] && !isset($preservePatch['vipshop']['coins']) && !isset($preservePatch['vipshop']['cashshop_coin_col_wcoinc']), 'Saved selections, labels, packages and mapping fields are never replaced.');
$savedSuggestions = $preserveHelper->suggestions();
setupCurrencyCheck($savedSuggestions['points']['reference'] === 'credit:1' && $savedSuggestions['points']['config_credits_col'] === 'WCoinC', 'Existing custom Community Rewards destination takes priority over the default points table.');

$mapping = $suggestions['wcoinc'];
foreach (['config_database'=>'Other', 'config_table'=>'CashShopData;DROP', 'config_table'=>'other.dbo.CashShopData', 'config_credits_col'=>'WCoinC]x', 'config_user_col'=>'AccountID.Name', 'config_user_col_id'=>'unknown', 'config_checkonline'=>'yes', 'config_display'=>null, 'config_title'=>str_repeat('x', 51)] as $field=>$invalid) setupCurrencyReject(static function () use ($helper, $mapping, $field, $invalid) { $helper->validate(array_replace($mapping, [$field=>$invalid])); }, 'Reject invalid '.$field.'.');
foreach (['config_database', 'config_table', 'config_credits_col', 'config_user_col_id'] as $field) setupCurrencyReject(static function () use ($helper, $mapping, $field) { $helper->validate(array_replace($mapping, [$field=>['invalid']])); }, 'Reject non-text mapping input.');
setupCurrencyReject(static function () use ($helper, $mapping) { $helper->validate(array_replace($mapping, ['config_credits_col'=>'AccountID'])); }, 'Owner and balance must differ.');
setupCurrencyReject(static function () use ($helper, $suggestions) { $helper->plan(['points'=>$suggestions['ruud']]); }, 'Community points reject character-owned balances.');
$shared = $helper->plan(['wcoinc'=>$mapping, 'points'=>$mapping]);
setupCurrencyCheck($shared['entries']['wcoinc']['reference'] === $shared['entries']['points']['reference'], 'An existing Community Rewards binding can share an account currency.');
$newSharedDb = new SetupCurrencyDatabaseFixture();
setupCurrencyReject(static function () use ($newSharedDb, $mapping) { setupCurrencyHelper($newSharedDb)->plan(['wcoinc'=>$mapping, 'wcoinp'=>$mapping]); }, 'Different new names cannot create duplicate definitions for one balance.');
setupCurrencyReject(static function () use ($helper, $mapping) { $helper->plan(['unknown'=>$mapping]); }, 'Unknown preset input is rejected.');
setupCurrencyReject(static function () use ($helper, $mapping) { $helper->plan(['wcoinc'=>array_replace($mapping, ['existing_id'=>2])]); }, 'Saved ID cannot be reassigned to another destination.');
$edited = array_replace($mapping, ['config_title'=>'Changed Name', 'config_checkonline'=>0, 'config_display'=>0]);
$immutable = $helper->plan(['wcoinc'=>$edited]);
setupCurrencyCheck($immutable['entries']['wcoinc']['configuration']['config_title'] === 'WCoinC' && $immutable['entries']['wcoinc']['configuration']['config_checkonline'] === 1, 'Reconfigure preserves title, online policy and display along with the ID.');

foreach ([['type'=>'float'], ['type'=>'numeric', 'scale'=>2], ['computed'=>1], ['identity_col'=>1]] as $badMetadata) {
    $invalidDb = new SetupCurrencyDatabaseFixture();
    $invalidDb->metadata['FixtureGame.dbo.CashShopData'][1] = array_replace($invalidDb->metadata['FixtureGame.dbo.CashShopData'][1], $badMetadata);
    $invalidHelper = setupCurrencyHelper($invalidDb);
    setupCurrencyReject(static function () use ($invalidHelper, $mapping) { $invalidHelper->validate($mapping); }, 'Reject non-whole or non-writable currency columns.');
}
$offlineDb = new SetupCurrencyDatabaseFixture();
unset($offlineDb->metadata['FixtureWeb.dbo.MEMB_STAT']);
$offlineHelper = setupCurrencyHelper($offlineDb);
setupCurrencyReject(static function () use ($offlineHelper, $mapping) { $offlineHelper->validate($mapping); }, 'Offline guard requires online status metadata.');
setupCurrencyCheck($offlineHelper->validate(array_replace($mapping, ['config_checkonline'=>0]))['account_usable'], 'Explicit online permission does not need status metadata.');
$missingDb = new SetupCurrencyDatabaseFixture();
unset($missingDb->metadata['FixtureGame.dbo.CashShopData'], $missingDb->metadata['FixtureGame.dbo.Character']);
$missing = setupCurrencyHelper($missingDb)->suggestions();
setupCurrencyCheck(!$missing['wcoinc']['detected'] && !$missing['ruud']['detected'] && $missing['points']['detected'], 'Unavailable game schemas remain editable suggestions without inventing game tables.');
$customDb = new SetupCurrencyDatabaseFixture();
unset($customDb->metadata['FixtureGame.dbo.CashShopData']);
$customDb->metadata['FixtureGame.wallet.NativeCoins'] = SetupCurrencyDatabaseFixture::columns(['AccountKey'=>'varchar', 'Paid'=>'bigint', 'Hunt'=>'int', 'Goblin'=>'numeric']);
$customShop = ['cashshop_table'=>'wallet.NativeCoins', 'cashshop_id_col'=>'AccountKey', 'cashshop_coin_col_wcoinc'=>'Paid', 'cashshop_coin_col_wcoinp'=>'Hunt', 'cashshop_coin_col_goblinpoint'=>'Goblin'];
$custom = setupCurrencyHelper($customDb, $customShop)->suggestions();
setupCurrencyCheck($custom['wcoinc']['valid'] && $custom['wcoinc']['config_table'] === 'wallet.NativeCoins' && $custom['wcoinp']['config_credits_col'] === 'Hunt', 'Custom shop mappings and schemas are detected.');
$spkDb = new SetupCurrencyDatabaseFixture();
$spkDb->metadata['FixtureGame.dbo.CashShopData'] = SetupCurrencyDatabaseFixture::columns(['AccountID'=>'varchar', 'WC'=>'int', 'WP'=>'int', 'WG'=>'int', 'RD'=>'int']);
unset($spkDb->metadata['FixtureGame.dbo.Character']);
$spk = setupCurrencyHelper($spkDb, [], [], ['_CLMN_CASH_WCOINC_'=>'WC', '_CLMN_CASH_WCOINP_'=>'WP', '_CLMN_CASH_GOBLIN_'=>'WG', '_CLMN_CASH_RUUD_'=>'RD'])->suggestions();
setupCurrencyCheck($spk['wcoinc']['valid'] && $spk['wcoinp']['config_credits_col'] === 'WP' && $spk['goblinpoint']['config_credits_col'] === 'WG', 'Native short Coin mappings use explicit server-profile definitions.');
setupCurrencyCheck(!$spk['ruud']['detected'], 'An RD column alone is not assumed to be Ruud.');
$caseDb = new SetupCurrencyDatabaseFixture();
$caseDb->metadata['FixtureGame.dbo.CashShopData'][1]['name'] = 'WCOINC';
setupCurrencyCheck(setupCurrencyHelper($caseDb)->validate($mapping)['config_credits_col'] === 'WCOINC', 'Validated metadata preserves actual column spelling.');
$duplicateDb = new SetupCurrencyDatabaseFixture();
$duplicateDb->definitions = [array_merge(['config_id'=>8], $mapping), array_merge(['config_id'=>9], $mapping)];
setupCurrencyReject(static function () use ($duplicateDb, $mapping) { setupCurrencyHelper($duplicateDb)->matching($mapping); }, 'Duplicate existing definitions require an explicit resolution.');

$rollbackDb = new SetupCurrencyDatabaseFixture();
$rollbackDb->failAt = 2;
$rollbackHelper = setupCurrencyHelper($rollbackDb);
try { $rollbackHelper->register($selected); throw new LogicException('Expected synthetic insertion failure.'); }
catch (RuntimeException $error) { setupCurrencyCheck($error->getMessage() === 'Synthetic insertion failure.' && $rollbackDb->definitions === [] && $rollbackDb->writes === 0 && !$rollbackDb->active, 'Partial registrations roll back together.'); }
$ownedDb = new SetupCurrencyDatabaseFixture();
$ownedDb->active = true;
$ownedRegistration = setupCurrencyHelper($ownedDb)->register(['points'=>$suggestions['points']]);
setupCurrencyCheck($ownedDb->active && count($ownedRegistration['created']) === 1, 'Caller transaction remains owned and active.');
setupCurrencyCheck($helper->register([]) === ['references'=>[], 'created'=>[], 'preserved'=>[]], 'Empty selections perform no registration.');
$protectedDb = new SetupCurrencyDatabaseFixture();
$protectedHelper = setupCurrencyHelper($protectedDb);
$skipped = $protectedHelper->register(['wcoinc'=>$mapping], ['credit:1'=>'Optional saved package']);
setupCurrencyCheck($skipped['references'] === ['wcoinc'=>'credit:2'] && count($protectedDb->definitions) === 1 && $protectedDb->definitions[0]['config_id'] === 2 && $protectedDb->deletes === 1, 'A colliding copied ID is skipped automatically without installing an unselected currency or changing saved references.');
$noncolliding = $protectedHelper->register(['wcoinc'=>$mapping], ['credit:91'=>'Unsupported Ruud package']);
setupCurrencyCheck($noncolliding['references'] === ['wcoinc'=>'credit:2'] && $protectedDb->writes === 2, 'A missing optional currency does not block selected noncolliding definitions.');
$preserved = $protectedHelper->register(['wcoinc'=>$mapping], ['credit:2'=>'Previously reviewed copied package']);
setupCurrencyCheck($preserved['preserved'] === ['wcoinc'=>2] && count($protectedDb->definitions) === 1 && $protectedDb->writes === 2 && $protectedDb->deletes === 1, 'Existing selected definitions remain immutable even if a cached review predates their registration.');
setupCurrencyCheck($protectedHelper->register([], ['credit:91'=>'Unsupported Ruud package']) === ['references'=>[], 'created'=>[], 'preserved'=>[]] && $protectedDb->writes === 2, 'Empty selections ignore unavailable saved currencies without SQL writes.');
$allOptional = ['credit:1'=>'Ruud', 'credit:2'=>'WCoinC', 'credit:3'=>'WCoinP', 'credit:4'=>'GoblinPoint', 'credit:5'=>'Vote Point', 'credit:6'=>'Custom currency'];
foreach ($suggestions as $key=>$suggestion) {
    $optionalDb = new SetupCurrencyDatabaseFixture();
    $optionalRegistered = setupCurrencyHelper($optionalDb)->register([$key=>$suggestion], $allOptional);
    setupCurrencyCheck($optionalRegistered['references'] === [$key=>'credit:7'] && count($optionalDb->definitions) === 1 && $optionalDb->deletes === 6 && !$optionalDb->active, 'Every selected preset can skip all unselected native and custom saved currency IDs: '.$key);
}
$skipFailureDb = new SetupCurrencyDatabaseFixture(); $skipFailureDb->failDelete = true;
try { setupCurrencyHelper($skipFailureDb)->register(['wcoinc'=>$mapping], $allOptional); throw new LogicException('Expected reserved ID deletion failure.'); }
catch (RuntimeException $error) { setupCurrencyCheck(strpos($error->getMessage(), 'Could not skip a reserved currency ID.') !== false && $skipFailureDb->definitions === [] && $skipFailureDb->writes === 0 && !$skipFailureDb->active, 'Failure to remove this transaction\'s reserved-ID row rolls back all definitions.'); }
foreach ($db->queries as $query) setupCurrencyCheck(strpos($query, 'sys.columns') !== false || strpos($query, 'ZendaWeb_CREDITS_CONFIG') !== false, 'Only schema metadata and credit-definition SQL is issued.');
echo 'PASS: '.$checks." reusable setup currency checks. Metadata fixtures only; no installed configuration, database or balances.\n";
