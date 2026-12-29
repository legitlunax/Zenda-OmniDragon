<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Database\Universal\WorldData;
use WebEngine\Backend\Database\Universal\UniversalSdk;
use WebEngine\Backend\Kernel;

return static function(callable $check, callable $throws): void {
    $directory = sys_get_temp_dir() . '/universal-world-' . bin2hex(random_bytes(8));
    mkdir($directory, 0700, true);
    try {
        $config = new Repository($directory);
        $config->save('webengine', ['SQL_DB_HOST'=>'fixture', 'SQL_DB_PORT'=>1433, 'SQL_DB_NAME'=>'GameFixture', 'SQL_DB_2_NAME'=>'AccountFixture', 'SQL_USE_2_DB'=>true, 'SQL_DB_USER'=>'', 'SQL_DB_PASS'=>'', 'SQL_PDO_DRIVER'=>3]);
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec("ATTACH DATABASE ':memory:' AS dbo");
        $db = dB::fromPdo($pdo);
        $calls = [];
        $provider = new ConnectionProvider($config, false, static function($name) use ($db, &$calls): dB { $calls[] = $name; return $db; });
        $definitions = [
            'account'=>['username'=>'TEXT'],
            'character'=>['account_id'=>'TEXT','name'=>'TEXT','class'=>'INTEGER','level'=>'INTEGER','experience'=>'TEXT','zen'=>'TEXT'],
            'master_level'=>['name'=>'TEXT','master_level'=>'INTEGER','master_exp'=>'TEXT'],
            'gens'=>['name'=>'TEXT','family'=>'INTEGER','contribution'=>'INTEGER'],
            'guild'=>['name'=>'TEXT','master'=>'TEXT','notice'=>'TEXT'],
            'guild_member'=>['guild_name'=>'TEXT','character_name'=>'TEXT','status'=>'INTEGER'],
            'vip'=>['account_id'=>'TEXT','vip_type'=>'INTEGER','vip_date'=>'TEXT'],
            'cashshop'=>['account_id'=>'TEXT','wcoinc'=>'TEXT','goblin'=>'INTEGER','ruud'=>'INTEGER','at'=>'INTEGER'],
        ];
        $mapping = ['domains'=>[]];
        foreach ($definitions as $domain => $roles) {
            $columns = []; $ddl = [];
            foreach ($roles as $role => $type) {
                $columns[$role] = ['status'=>'matched','column'=>'renamed_'.$role];
                $ddl[] = '[renamed_'.$role.'] '.$type;
            }
            $ddl[] = 'PrivateSecret TEXT';
            $db->executeOrFail('CREATE TABLE dbo.[custom_'.$domain.'] ('.implode(', ', $ddl).')');
            $mapping['domains'][$domain] = ['status'=>'matched','connection'=>in_array($domain,['account','vip','cashshop'],true)?'Me_MuOnline':'MuOnline','schema'=>'dbo','table'=>'custom_'.$domain,'columns'=>$columns];
        }
        $db->executeOrFail("INSERT INTO dbo.custom_account VALUES ('owner','password-secret')");
        $db->executeOrFail("INSERT INTO dbo.custom_character VALUES ('owner','Hero',32,400,'18446744073709551615','99999999999999999999','inventory-secret'),('other','Enemy',0,10,'1','2','secret')");
        $db->executeOrFail("INSERT INTO dbo.custom_master_level VALUES ('Hero',900,'18446744073709551615','binary-secret'),('Enemy',20,'1','secret')");
        $db->executeOrFail("INSERT INTO dbo.custom_gens VALUES ('Hero',1,500,'secret')");
        $db->executeOrFail("INSERT INTO dbo.custom_guild VALUES ('Knights','Hero','hello','secret')");
        $db->executeOrFail("INSERT INTO dbo.custom_guild_member VALUES ('Knights','Hero',128,'secret'),('Other','Enemy',0,'secret')");
        $db->executeOrFail("INSERT INTO dbo.custom_vip VALUES ('owner',2,'2030-01-01','secret')");
        $db->executeOrFail("INSERT INTO dbo.custom_cashshop VALUES ('owner','18446744073709551615',30,40,50,'secret')");
        $world = new WorldData($provider, $mapping);
        $coverage = $world->coverage();
        $check($calls === [] && count($coverage) === 9, 'Coverage inspects mappings without opening connections.');
        foreach ($coverage as $operation => $evidence) $check($evidence['supported'], 'Complete renamed mapping supports '.$operation);
        $check($world->account('owner') === ['username'=>'owner'], 'Account projection never selects credentials.');
        $check(end($calls) === 'Me_MuOnline', 'Account read uses mapped logical connection.');
        $check(count($world->characters('owner')) === 1, 'Characters are scoped to their owner.');
        $hero = $world->character('owner', 'Hero');
        $check($hero['experience'] === '18446744073709551615' && $hero['zen'] === '99999999999999999999', 'Large numeric strings preserve exact precision using the mapper Zen role.');
        $check(!array_key_exists('resets', $hero) && !array_key_exists('PrivateSecret', $hero), 'Missing optional roles stay absent and private fields are excluded.');
        $check($world->character('owner', 'Enemy') === null, 'Character lookup enforces account scope.');
        $check($world->characters("owner' OR 1=1 --") === [], 'Identity inputs are bound parameters.');
        $check($world->masterProgression('owner','Hero')['master_exp'] === '18446744073709551615', 'Master experience preserves exact bytes as text.');
        $check($world->masterProgression('owner','Enemy') === null && $world->gens('owner','Enemy') === null, 'Progression APIs reject another account character.');
        $check($world->gens('owner','Hero') === ['name'=>'Hero','family'=>1,'contribution'=>500], 'Gens does not invent an unavailable vendor rank.');
        $check($world->guild('Knights')['notice'] === 'hello' && count($world->guildMembers('Knights')) === 1, 'Guild reads use renamed semantic projections.');
        $check($world->vip('owner')['vip_type'] === 2 && $world->vip('missing') === null, 'VIP distinguishes missing row.');
        $cash = $world->cashShop('owner');
        $check($cash['wcoinc'] === '18446744073709551615' && $cash['goblin'] === 30 && $cash['ruud'] === 40 && $cash['at'] === 50, 'All discovered CashShop currencies are projected.');
        foreach (['', ' ', "bad\0name", str_repeat('a',129)] as $identity) {
            $before = count($calls);
            $throws(static function() use ($world,$identity): void { $world->characters($identity); }, 'Invalid identity rejected.', InvalidArgumentException::class);
            $check(count($calls) === $before, 'Invalid identity does not open a connection.');
        }
        foreach (['status','connection','table','schema','owner'] as $fault) {
            $bad = $mapping;
            if ($fault === 'owner') unset($bad['domains']['character']['columns']['account_id']);
            else $bad['domains']['character'][$fault] = $fault === 'status' ? 'ambiguous' : 'bad]; DROP TABLE x;--';
            $unsafe = new WorldData($provider,$bad); $before = count($calls);
            $check(!$unsafe->coverage()['characters']['supported'], 'Coverage rejects invalid '.$fault.' mapping.');
            $throws(static function() use ($unsafe): void { $unsafe->characters('owner'); }, 'Unsafe mapping fails closed.', DomainException::class);
            $check(count($calls) === $before, 'Mapping rejection precedes connection acquisition.');
        }
        $empty = new WorldData($provider, []);
        $check(!$empty->coverage()['account']['supported'], 'No discovery never falls back to global constants.');
        $disabled = new WorldData($provider,$mapping,new CapabilityRegistry(['flags'=>['gens'=>false,'master_progression'=>false]]));
        $check(!$disabled->coverage()['gens']['supported'] && !$disabled->coverage()['masterProgression']['supported'], 'Feature gates are respected.');
        $bad = $mapping; $bad['domains']['gens']['columns']['character_index'] = ['status'=>'matched','column'=>'IdentityIndex'];
        $check(!(new WorldData($provider,$bad))->coverage()['gens']['supported'], 'Index-backed identity does not silently fall back to name.');
        $bad = $mapping; unset($bad['domains']['cashshop']['columns']['wcoinc'],$bad['domains']['cashshop']['columns']['goblin'],$bad['domains']['cashshop']['columns']['ruud'],$bad['domains']['cashshop']['columns']['at']);
        $check(!(new WorldData($provider,$bad))->coverage()['cashShop']['supported'], 'CashShop needs an actual mapped balance.');
        $resolved = 0;
        $sdk = new UniversalSdk(static function(){throw new LogicException('unused');},static function(){throw new LogicException('unused');},null,static function() use ($world,&$resolved){++$resolved;return $world;});
        $check($resolved === 0 && $sdk->worldData() === $world && $sdk->worldData() === $world && $resolved === 1, 'World API resolves once and independently.');
        $invalid = new UniversalSdk(static function(){}, static function(){}, null, static function(){return new stdClass();});
        $throws(static function() use ($invalid): void {$invalid->worldData();}, 'Invalid typed factory rejected.', LogicException::class);
        $kernel = new Kernel($directory,$config);
        $data = new \WebEngine\Backend\Database\Universal\UniversalDataAccess($provider,$mapping,new CapabilityRegistry());
        $kernel->services()->replace('universal.db',static function() use ($data){return $data;});
        $check($kernel->universalSdk() instanceof \WebEngine\Backend\Database\Universal\UniversalSdkInterface, 'Production SDK composition remains lazy.');
        $production = $kernel->universalSdk()->worldData();
        $check($production instanceof \WebEngine\Backend\Database\Universal\WorldDataInterface && $production === $kernel->universalSdk()->worldData(), 'Production kernel exposes one typed world-data API.');
        $check($production->coverage() === $coverage, 'Production composition uses the authoritative gateway mappings.');
        // Exercise the index-aware adapter with renamed physical identifiers and no public ID projection.
        $db->executeOrFail('ALTER TABLE dbo.custom_character ADD COLUMN StableId TEXT');
        $db->executeOrFail('ALTER TABLE dbo.custom_master_level ADD COLUMN ProgressId TEXT');
        $db->executeOrFail('ALTER TABLE dbo.custom_master_level ADD COLUMN ProgressOwner TEXT');
        $db->executeOrFail('ALTER TABLE dbo.custom_gens ADD COLUMN GensId TEXT');
        $db->executeOrFail("UPDATE dbo.custom_character SET StableId = CASE renamed_name WHEN 'Hero' THEN '18446744073709551615' ELSE '2' END");
        $db->executeOrFail("UPDATE dbo.custom_master_level SET ProgressId = CASE renamed_name WHEN 'Hero' THEN '18446744073709551615' ELSE '2' END, ProgressOwner = CASE renamed_name WHEN 'Hero' THEN 'owner' ELSE 'other' END");
        $db->executeOrFail("UPDATE dbo.custom_gens SET GensId = '18446744073709551615'");
        $indexed = $mapping;
        $indexed['domains']['character']['columns']['character_index'] = ['status'=>'matched','column'=>'StableId'];
        $indexed['domains']['master_level']['columns']['character_index'] = ['status'=>'matched','column'=>'ProgressId'];
        $indexed['domains']['master_level']['columns']['account_id'] = ['status'=>'matched','column'=>'ProgressOwner'];
        $indexed['domains']['gens']['columns']['character_index'] = ['status'=>'matched','column'=>'GensId'];
        $indexed['domains']['master_level']['connection'] = 'Me_MuOnline';
        $indexedWorld = new WorldData($provider, $indexed);
        $before = count($calls);
        $check($indexedWorld->coverage()['masterProgression']['supported'] && $indexedWorld->coverage()['gens']['supported'] && count($calls) === $before, 'Indexed coverage validates mappings without database access.');
        $check(!in_array('character_index',$indexedWorld->coverage()['masterProgression']['fields'],true), 'Coverage excludes internal identity fields.');
        $check($indexedWorld->masterProgression('owner','Hero') === $world->masterProgression('owner','Hero'), 'Index-aware reads preserve the canonical public projection and bigint identity precision.');
        $calls = [];
        $indexedWorld->masterProgression('owner','Hero');
        $check($calls === ['MuOnline','Me_MuOnline'], 'Ownership and progression use their explicit separate logical connections.');
        $check(!array_key_exists('character_index',$indexedWorld->character('owner','Hero')), 'Internal character identity is never exposed by public character reads.');
        $nameScoped = $indexed;
        unset($nameScoped['domains']['master_level']['columns']['character_index']);
        $nameWorld = new WorldData($provider,$nameScoped);
        $db->executeOrFail("UPDATE dbo.custom_master_level SET ProgressOwner = 'wrong' WHERE renamed_name = 'Hero'");
        $check($nameWorld->masterProgression('owner','Hero') === null, 'Name-backed progression also enforces a mapped owner.');
        $db->executeOrFail("UPDATE dbo.custom_master_level SET ProgressOwner = 'owner' WHERE renamed_name = 'Hero'");
        $check($nameWorld->masterProgression('owner','Hero')['master_level'] === 900, 'Name-backed compatibility remains available without an index mapping.');
        $db->executeOrFail("INSERT INTO dbo.custom_character (renamed_account_id,renamed_name,renamed_class,renamed_level,StableId) VALUES ('other','Hero',0,10,'3')");
        $db->executeOrFail("INSERT INTO dbo.custom_master_level (renamed_name,renamed_master_level,ProgressId,ProgressOwner) VALUES ('Hero',55,'3','other')");
        $db->executeOrFail("INSERT INTO dbo.custom_gens (renamed_name,renamed_family,renamed_contribution,GensId) VALUES ('Hero',2,10,'3')");
        $check($indexedWorld->masterProgression('other','Hero')['master_level'] === 55 && $indexedWorld->masterProgression('owner','Hero')['master_level'] === 900, 'Same-name characters are isolated by owned stable identity.');
        $check($indexedWorld->gens('other','Hero')['family'] === 2 && $indexedWorld->gens('owner','Hero')['family'] === 1, 'Gens uses stable identity instead of same-name fallback.');
        $calls = [];
        $check($indexedWorld->masterProgression('stranger','Hero') === null && $calls === ['MuOnline'], 'Missing ownership never queries progression connection.');
        $calls = [];
        $check($indexedWorld->gens("owner' OR 1=1 --",'Hero') === null && $calls === ['MuOnline'], 'Indexed ownership queries bind account inputs.');
        $calls = [];
        $check($indexedWorld->masterProgression('owner',"Hero' OR 1=1 --") === null && $calls === ['MuOnline'], 'Indexed ownership queries bind character inputs.');
        $db->executeOrFail("UPDATE dbo.custom_master_level SET ProgressOwner = 'wrong' WHERE ProgressId = '18446744073709551615'");
        $check($indexedWorld->masterProgression('owner','Hero') === null, 'Mapped progression owner must also match.');
        $db->executeOrFail("UPDATE dbo.custom_master_level SET ProgressOwner = 'owner', ProgressId = '999' WHERE ProgressOwner = 'wrong'");
        $check($indexedWorld->masterProgression('owner','Hero') === null, 'Index mismatch does not fall back to matching name and owner.');
        $db->executeOrFail("UPDATE dbo.custom_master_level SET ProgressId = '18446744073709551615', renamed_name = 'StaleName' WHERE ProgressId = '999'");
        $check($indexedWorld->masterProgression('owner','Hero') === null, 'Mapped progression name must agree with stable identity.');
        $db->executeOrFail("UPDATE dbo.custom_master_level SET renamed_name = 'Hero' WHERE ProgressId = '18446744073709551615'");
        foreach ([null,'0','-1','1.5','1e3','bad',str_repeat('9',21)] as $identity) {
            $db->executeOrFail("UPDATE dbo.custom_character SET StableId = ? WHERE renamed_account_id = 'owner'",[$identity]);
            $calls = [];
            $throws(static function() use ($indexedWorld): void {$indexedWorld->masterProgression('owner','Hero');}, 'Malformed stored stable identity rejected.', DomainException::class);
            $check($calls === ['MuOnline'], 'Invalid identity never reaches progression query.');
        }
        $db->executeOrFail("UPDATE dbo.custom_character SET StableId = '18446744073709551615' WHERE renamed_account_id = 'owner'");
        foreach (['ambiguous','missing','invalid_identifier'] as $fault) {
            $bad = $indexed;
            if ($fault === 'invalid_identifier') $bad['domains']['character']['columns']['character_index']['column'] = 'bad];--';
            else $bad['domains']['character']['columns']['character_index']['status'] = $fault;
            $unsafe = new WorldData($provider,$bad); $calls = [];
            $check(!$unsafe->coverage()['masterProgression']['supported'], 'Coverage rejects unresolved owned identity: '.$fault);
            $throws(static function() use ($unsafe): void {$unsafe->masterProgression('owner','Hero');}, 'Index mapping fails closed before SQL.', DomainException::class);
            $check($calls === [], 'Invalid owned index mapping acquires no connections.');
        }
        foreach (['character_index','account_id'] as $role) {
            $bad = $indexed; $bad['domains']['master_level']['columns'][$role]['status'] = 'ambiguous';
            $unsafe = new WorldData($provider,$bad); $calls = [];
            $check(!$unsafe->coverage()['masterProgression']['supported'], 'Unresolved progression identity is not silently ignored.');
            $throws(static function() use ($unsafe): void {$unsafe->masterProgression('owner','Hero');}, 'Ambiguous progression identity fails closed.', DomainException::class);
            $check($calls === [], 'Ambiguous progression identity opens no connection.');
        }
        $specifications = \WebEngine\Backend\Database\Universal\SemanticMapper::domainSpecifications();
        foreach ($indexedWorld->coverage() as $operation => $evidence) {
            $domain = ['characters'=>'character','character'=>'character','masterProgression'=>'master_level','guildMembers'=>'guild_member','cashShop'=>'cashshop'][$operation] ?? $operation;
            foreach ($evidence['fields'] as $role) $check(isset($specifications[$domain]['columns'][$role]), 'Public read role exists in authoritative mapper: '.$domain.'.'.$role);
        }
        $db->executeOrFail("INSERT INTO dbo.custom_master_level (renamed_name,renamed_master_level,ProgressId,ProgressOwner) VALUES ('Hero',1,'18446744073709551615','owner')");
        $throws(static function() use ($indexedWorld): void {$indexedWorld->masterProgression('owner','Hero');}, 'Duplicate indexed progression rows are rejected.', DomainException::class);
        $db->executeOrFail("INSERT INTO dbo.custom_character (renamed_account_id,renamed_name,renamed_class,renamed_level,StableId) VALUES ('owner','Hero',0,1,'4')");
        $calls = [];
        $throws(static function() use ($indexedWorld): void {$indexedWorld->gens('owner','Hero');}, 'Duplicate account-owned character identities are rejected.', DomainException::class);
        $check($calls === ['MuOnline'], 'Ambiguous owned characters do not reach progression connection.');
        $db->executeOrFail("INSERT INTO dbo.custom_account VALUES ('owner','duplicate')");
        $throws(static function() use ($world): void {$world->account('owner');}, 'Duplicate identities fail closed.', DomainException::class);
        $db->executeOrFail('DROP TABLE dbo.custom_cashshop');
        $throws(static function() use ($world): void {$world->cashShop('owner');}, 'Transport failures must not become empty balances.');
    } finally {
        foreach (new DirectoryIterator($directory) as $file) if (!$file->isDot() && $file->isFile()) unlink($file->getPathname());
        rmdir($directory);
    }
};