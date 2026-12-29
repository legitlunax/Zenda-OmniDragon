<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Database\Universal\UniversalDataAccess;

return static function(callable $check, callable $throws): void {
    $directory = sys_get_temp_dir() . '/storage-safety-' . bin2hex(random_bytes(8));
    mkdir($directory, 0700, true);
    $db = new class extends \dB {
        public bool $inTx = false;
        public array $queries = [];
        public array $rows = [];
        public array $status = [['online' => 0, 'disconnected_seconds' => 60]];
        public array $accounts = [['account_id' => 'tester']];
        public array $activity = [];
        public int $commits = 0;
        public int $rollbacks = 0;
        public int $writes = 0;
        public int $failAt = 0;
        public int $affected = 1;
        public int $destinationAffected = 1;
        public bool $failRead = false;
        public bool $duplicate = false;
        public bool $allowReads = false;
        public function __construct() { $this->ok = true; }
        public function transaction(callable $operation) {
            if ($this->inTx) throw new LogicException('Caller owns transaction.');
            $snapshot = $this->rows;
            $this->inTx = true;
            $this->writes = 0;
            try { $result = $operation($this); ++$this->commits; return $result; }
            catch (Throwable $error) { $this->rows = $snapshot; ++$this->rollbacks; throw $error; }
            finally { $this->inTx = false; }
        }
        public function inTransaction(): bool { return $this->inTx; }
        public function fetchOneOrFail($sql, array $params = []) {
            if (!$this->allowReads) throw new LogicException('Storage writes must use locked unique reads.');
            $this->queries[]=[$sql,$params];
            $key=strpos($sql,'[Character]')!==false?'character':(strpos($sql,'[ExtWarehouse]')!==false?'extended':'warehouse');
            $row=$this->rows[$key]??null;
            if ($row!==null&&$row['account_id']!==end($params)) return null;
            return $row;
        }
        public function fetchAllOrFail($sql, array $params = []) {
            if (!$this->inTx) throw new LogicException('Read outside owning transaction.');
            $this->queries[] = [$sql, $params];
            if ($this->failRead) throw new RuntimeException('Synthetic read failure.');
            if (strpos($sql, ' AS online') !== false) return $this->status;
            if (strpos($sql, ' AS account_id') !== false) return $this->accounts;
            if (strpos($sql, ' AS active') !== false) return $this->activity;
            if (strpos($sql, ' AS [hex_blob]') !== false) {
                $key = strpos($sql, '[Character]') !== false ? 'character' : (strpos($sql, '[ExtWarehouse]') !== false ? 'extended' : 'warehouse');
                if (!isset($this->rows[$key])) return [];
                $row = $this->rows[$key];
                if ($row['account_id'] !== end($params) && $key === 'character') return [];
                return $this->duplicate ? [$row, $row] : [$row];
            }
            throw new RuntimeException('Unexpected storage query.');
        }
        public function executeOrFail($sql, array $params = []) {
            if (!$this->inTx) throw new LogicException('Write outside owning transaction.');
            $this->queries[] = [$sql, $params];
            ++$this->writes;
            if ($this->failAt === $this->writes) throw new RuntimeException('Synthetic destination failure.');
            $key = strpos($sql, '[Character]') !== false ? 'character' : (strpos($sql, '[ExtWarehouse]') !== false ? 'extended' : 'warehouse');
            $this->rows[$key]['hex_blob'] = $params[0];
            return $this->writes === 2 ? $this->destinationAffected : $this->affected;
        }
    };
    try {
        $config = new Repository($directory);
        $config->save('webengine', ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => '1433', 'SQL_DB_NAME' => 'GameFixture', 'SQL_USE_2_DB' => true, 'SQL_DB_2_NAME' => 'AccountFixture', 'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 2]);
        $handles = [];
        $provider = new ConnectionProvider($config, false, static function($logical) use ($db, &$handles) { $handles[] = $logical; return $db; });
        $column = static function(string $name, int $length = 0): array { return ['status' => 'matched', 'column' => $name, 'max_length' => $length]; };
        $mapping = ['adapter_family' => 'xteam', 'offline_systems' => [], 'domains' => [
            'account' => ['status' => 'matched', 'connection' => 'Me_MuOnline', 'table' => 'MEMB_INFO', 'columns' => ['username' => $column('memb___id')]],
            'online_status' => ['status' => 'matched', 'connection' => 'Me_MuOnline', 'table' => 'MEMB_STAT', 'columns' => ['account_id' => $column('memb___id'), 'connect_stat' => $column('ConnectStat'), 'disconnected_at' => $column('DisConnectTM')]],
            'character' => ['status' => 'matched', 'connection' => 'MuOnline', 'table' => 'Character', 'columns' => ['name' => $column('Name'), 'account_id' => $column('AccountID'), 'inventory' => $column('Inventory', 1728), 'zen' => $column('Money')]],
            'warehouse' => ['status' => 'matched', 'connection' => 'Me_MuOnline', 'table' => 'warehouse', 'columns' => ['account_id' => $column('AccountID'), 'items' => $column('Items', 1920), 'money' => $column('Money'), 'password' => $column('pw')]],
        ]];
        $capabilities = new CapabilityRegistry(['item_format' => ['item_bytes' => 16, 'codec_family' => 'muemu-16']]);
        $make = static function(array $map) use ($provider, $capabilities): UniversalDataAccess { return new UniversalDataAccess($provider, $map, $capabilities); };
        $dal = $make($mapping);
        $item = ['group' => 0, 'index' => 19, 'level' => 0, 'durability' => 255, 'serial' => '99887766', 'sockets' => [255,255,255,255,255]];
        $raw = $dal->encodeItem($item, 'muemu-16');
        $initial = [
            'character' => ['id_val' => 'Hero', 'account_id' => 'tester', 'hex_blob' => strtoupper(bin2hex($raw . str_repeat("\xFF", 1712))), 'money' => 0, 'vault_pw' => 0],
            'warehouse' => ['id_val' => 'tester', 'account_id' => 'tester', 'hex_blob' => str_repeat('FF', 1920), 'money' => 0, 'vault_pw' => 0],
        ];
        $move = static function() use ($dal): array { return $dal->moveItem('tester', ['type' => 'equipment', 'character' => 'Hero'], 0, ['type' => 'warehouse'], 0); };
        $db->rows = $initial;
        $db->status = [];
        $throws($move, 'Missing status rejects storage mutation', DomainException::class);
        $check($db->rows === $initial && $db->writes === 0, 'Unsafe status writes no item bytes');
        $db->status = [['online' => 0, 'disconnected_seconds' => 60]];
        $result = $move();
        $check($result['moved'] && $result['item']['serial'] === '99887766', 'Cross-database move preserves item serial');
        $check($db->commits === 1 && $db->writes === 2, 'Two containers commit in exactly one transaction');
        $check(substr($db->rows['warehouse']['hex_blob'], 0, 32) === strtoupper(bin2hex($raw)) && substr($db->rows['character']['hex_blob'], 0, 32) === str_repeat('FF', 16), 'Move conserves exact item bytes');
        $check(count(array_filter($handles, static function($name): bool { return $name !== 'MuOnline'; })) === 0, 'Cross-database move never opens destination or account session');
        foreach ($db->queries as $query) {
            if (strpos($query[0], ' AS [hex_blob]') !== false) $check(strpos($query[0], 'WITH (UPDLOCK,HOLDLOCK,ROWLOCK)') !== false, 'Container read is locked on owning transaction');
        }
        $db->rows = $initial;
        $db->failAt = 2;
        $throws($move, 'Destination failure rolls back source', RuntimeException::class);
        $check($db->rows === $initial && !$db->inTx && $db->commits === 1, 'No partial commit survives second write failure');
        $db->failAt = 0;
        $db->duplicate = true;
        $throws($move, 'Duplicate container ownership rejects move', DomainException::class);
        $db->duplicate = false;
        $db->rows['character']['account_id'] = 'other';
        $throws($move, 'Another account character cannot be moved', DomainException::class);
        $db->rows = $initial;
        $db->inTx = true;
        $throws($move, 'Storage preserves caller-owned transaction', LogicException::class);
        $check($db->inTx && $db->rows === $initial, 'Nested rejection does not rollback caller');
        $db->inTx = false;
        foreach ([0, 2] as $affected) {
            $db->affected = $affected;
            $throws($move, 'Storage CAS mismatch rejects move', RuntimeException::class);
            $check($db->rows === $initial && !$db->inTx, 'CAS failure restores original containers');
        }
        $db->affected = 1;
        $db->rows['warehouse']['vault_pw'] = 123;
        $throws($move, 'Password-locked destination blocks move', DomainException::class);
        $db->rows = $initial;
        $bad = $mapping;
        unset($bad['domains']['character']['columns']['account_id']);
        $badDal = $make($bad);
        $throws(static function() use ($badDal) { $badDal->removeItem('tester', ['type' => 'equipment', 'character' => 'Hero'], 0); }, 'Missing ownership mapping blocks removal', DomainException::class);
        $activity = $mapping;
        $activity['offline_systems'] = [['connection' => 'MuOnline', 'table' => 'OfflineAttack', 'key' => 'AccountID', 'owner' => 'account']];
        $activityDal = $make($activity);
        $db->activity = [['active' => 'tester']];
        $throws(static function() use ($activityDal, $item) { $activityDal->insertItem('tester', ['type' => 'warehouse'], $item, 0); }, 'Offline gameplay blocks insertion', DomainException::class);
        $db->activity = [];
        $check($dal->insertItem('tester', ['type' => 'warehouse'], $item, 0)['inserted'], 'Owned insertion succeeds');
        $check($dal->removeItem('tester', ['type' => 'warehouse'], 0, '99887766')['raw_binary'] === $raw, 'Removal preserves raw serial-bearing payload');
        $check($db->rows === $initial, 'Insert then remove restores exact warehouse bytes');
        foreach ([[['online' => 1]], [['online' => null]], [['online' => 0], ['online' => 0]], [['online' => 0, 'disconnected_seconds' => 1]]] as $status) {
            $db->status = $status;
            $throws($move, 'Unsafe online/grace evidence blocks storage writes', DomainException::class);
            $check($db->rows === $initial && !$db->inTx, 'Rejected safety evidence preserves containers');
        }
        $db->status = [['online' => 0, 'disconnected_seconds' => 60]];
        foreach ([[], [['account_id' => 'tester'], ['account_id' => 'tester']]] as $accounts) {
            $db->accounts = $accounts;
            $throws($move, 'Missing or duplicate account blocks storage', DomainException::class);
        }
        $db->accounts = [['account_id' => 'tester']];
        foreach (['', 'FF', str_repeat('GG', 1728), $initial['character']['hex_blob'] . 'FF'] as $hex) {
            $db->rows = $initial;
            $db->rows['character']['hex_blob'] = $hex;
            $throws($move, 'Malformed or wrong-length source blocks item writes', DomainException::class);
            $check($db->writes === 0, 'Invalid payload never reaches CAS');
        }
        $db->rows = $initial;
        $throws(static function() use ($dal) { $dal->removeItem('tester', ['type' => 'equipment', 'character' => 'Hero'], 0, '00000000'); }, 'Serial mismatch blocks removal', DomainException::class);
        $dal->moveItem('tester', ['type' => 'equipment', 'character' => 'Hero'], 0, ['type' => 'equipment', 'character' => 'Hero'], 1);
        $check($db->writes === 1 && substr($db->rows['character']['hex_blob'], 32, 32) === strtoupper(bin2hex($raw)), 'Same-container move writes one CAS and preserves bytes');
        $db->rows = $initial;
        $db->rows['warehouse']['vault_pw'] = null;
        $throws($move, 'Null warehouse lock evidence blocks writes', DomainException::class);
        $db->rows = $initial;
        $missingGrace = $mapping;
        unset($missingGrace['domains']['online_status']['columns']['disconnected_at']);
        $noGraceDal = $make($missingGrace);
        $throws(static function() use ($noGraceDal, $item) { $noGraceDal->insertItem('tester', ['type' => 'warehouse'], $item, 0); }, 'Storage propagates default disconnect grace policy', DomainException::class);
        $extMap = $mapping;
        $extMap['domains']['ext_warehouse'] = ['status' => 'matched', 'connection' => 'Me_MuOnline', 'table' => 'ExtWarehouse', 'columns' => ['account_id' => $column('AccountID'), 'items' => $column('Items', 1920), 'vault_number' => $column('Number')]];
        $extDal = $make($extMap);
        $db->rows['extended'] = $initial['warehouse'];
        $extDal->moveItem('tester', ['type' => 'equipment', 'character' => 'Hero'], 0, ['type' => 'ext_warehouse', 'vault_id' => 3], 0);
        $last = end($db->queries);
        $check(strpos($last[0], '[AccountFixture].[dbo].[ExtWarehouse]') !== false && strpos($last[0], '[Number] = ?') !== false && $last[1][2] === 3, 'Extended vault CAS binds qualified table and selected vault');
        $check(substr($db->rows['extended']['hex_blob'], 0, 32) === strtoupper(bin2hex($raw)), 'Extended vault receives exact bytes');
        $db->rows = $initial;
        $db->queries = [];
        $move();
        $updates = array_values(array_filter($db->queries, static function(array $q): bool { return strpos($q[0], 'UPDATE ') === 0; }));
        $check(strpos($updates[0][0], '[Name] = ? AND [AccountID] = ?') !== false && $updates[0][1][1] === 'Hero' && $updates[0][1][2] === 'tester', 'Source CAS binds character and account owner');
        $check(strpos($updates[1][0], '[AccountFixture].[dbo].[warehouse]') !== false && strpos($updates[1][0], '[pw] = 0') !== false, 'Destination CAS qualifies database and guards password lock');
        foreach ([0, 2] as $affected) {
            $db->rows = $initial;
            $db->destinationAffected = $affected;
            $throws($move, 'Destination CAS mismatch rolls back both containers', RuntimeException::class);
            $check($db->rows === $initial && !$db->inTx, 'Destination CAS failure leaves no source removal');
        }
        $db->destinationAffected = 1;
        $db->failRead = true;
        $throws($move, 'Storage SQL read failure fails closed', RuntimeException::class);
        $check($db->rows === $initial && !$db->inTx, 'Read failure releases transaction without writes');
        $db->failRead = false;
        $throws(static function() use ($dal, $item) { $dal->insertItem('tester', ['type' => 'typo'], $item, 0); }, 'Unknown container cannot silently target primary warehouse', InvalidArgumentException::class);
        foreach ([0, -1, '3'] as $vault) {
            $throws(static function() use ($extDal, $item, $vault) { $extDal->insertItem('tester', ['type' => 'ext_warehouse', 'vault_id' => $vault], $item, 0); }, 'Invalid vault cannot be silently coerced', InvalidArgumentException::class);
        }
        $numeric = $mapping;
        $numeric['domains']['warehouse']['columns']['account_id']['data_type'] = 'int';
        $numericDal = $make($numeric);
        $throws(static function() use ($numericDal, $item) { $numericDal->insertItem('tester', ['type' => 'warehouse'], $item, 0); }, 'Unreviewed numeric warehouse identity rejects writes', DomainException::class);
        $ambiguous = $mapping;
        $ambiguous['domains']['warehouse']['columns']['password']['status'] = 'ambiguous';
        $ambiguousDal = $make($ambiguous);
        $throws(static function() use ($ambiguousDal, $item) { $ambiguousDal->insertItem('tester', ['type' => 'warehouse'], $item, 0); }, 'Ambiguous warehouse password mapping blocks writes', DomainException::class);
        $db->rows = $initial;
        $db->rows['warehouse']['hex_blob'] = strtoupper(bin2hex($raw)) . substr($initial['warehouse']['hex_blob'], 32);
        $throws($move, 'Occupied destination rejects move', DomainException::class);
        $check($db->writes === 0, 'Placement failure occurs before either CAS');
        $inserted = $dal->insertItem('tester', ['type' => 'warehouse'], $item, null);
        $check($inserted['slot'] === 1 && substr($db->rows['warehouse']['hex_blob'], 0, 32) === strtoupper(bin2hex($raw)), 'Automatic placement skips anchor zero without overwriting its bytes');
        $db->rows = $initial;
        $extMap['domains']['ext_warehouse']['columns']['password'] = $column('pw');
        $lockedExtDal = $make($extMap);
        $db->rows['extended'] = $initial['warehouse'];
        $db->rows['extended']['vault_pw'] = 123;
        $throws(static function() use ($lockedExtDal, $item) { $lockedExtDal->insertItem('tester', ['type' => 'ext_warehouse', 'vault_id' => 3], $item, 0); }, 'Mapped extended warehouse password blocks writes', DomainException::class);

        $db->rows=$initial;$db->allowReads=true;
        $game=new \WebEngine\Backend\Database\Universal\GameData($dal->storage());
        $sdkCalls=0;
        $sdk=new \WebEngine\Backend\Database\Universal\UniversalSdk(static function()use($dal){return $dal;},static function()use($dal){return $dal;},static function()use($game,&$sdkCalls){++$sdkCalls;return $game;});
        $check($sdkCalls===0&&$sdk->gameData()===$game&&$sdk->gameData()===$game&&$sdkCalls===1,'SDK exposes one lazy typed game-data API.');
        $check($game->inventory('tester','Hero')['all_items'][0]['serial']==='99887766','Game-data inventory read decodes an owned character.');
        $check($game->inventory('other','Hero')===null,'Game-data inventory never returns another account character.');
        $check($game->warehouse('tester')['items']===[],'Game-data warehouse read returns decoded empty storage.');
        $check($game->item('tester',['type'=>'inventory','character'=>'Hero'],0)['serial']==='99887766','Game-data API reads a single serial-bearing item.');
        $throws(static function()use($game):void{$game->warehouse('tester',-1);},'Game-data rejects negative vault numbers.',InvalidArgumentException::class);
        $throws(static function()use($game):void{$game->item('tester',['type'=>'warehouse','account'=>'other'],0);},'Logical container cannot override its account.',InvalidArgumentException::class);
        $throws(static function()use($game):void{$game->item('tester',['type'=>'warehouse','table'=>'Injected'],0);},'Game-data API rejects physical table descriptors.',InvalidArgumentException::class);
        $unmapped=$mapping;$unmapped['domains']['character']['status']='ambiguous';
        $unmappedGame=new \WebEngine\Backend\Database\Universal\GameData($make($unmapped)->storage());
        $throws(static function()use($unmappedGame):void{$unmappedGame->inventory('tester','Hero');},'Game-data reads reject ambiguous ownership mappings.',DomainException::class);
        $unmapped=$mapping;unset($unmapped['domains']['character']['columns']['account_id']);
        $unmappedGame=new \WebEngine\Backend\Database\Universal\GameData($make($unmapped)->storage());
        $throws(static function()use($unmappedGame):void{$unmappedGame->inventory('tester','Hero');},'Game-data reads never guess missing owner columns.',DomainException::class);
        $dims=static function(array $item):array{return ['w'=>1,'h'=>1];};
        $commits=$db->commits;$handles=[];$escaped=null;
        $result=$game->transaction('tester',static function(\WebEngine\Backend\Database\Universal\GameDataWriterInterface $tx)use(&$escaped,$dims):array{
            $escaped=$tx;
            $removed=$tx->removeItem(['type'=>'equipment','character'=>'Hero'],0,'99887766');
            return $tx->addItem(['type'=>'warehouse'],$removed['raw_binary'],0,['w'=>1,'h'=>1],$dims);
        });
        $check($result['inserted']&&$db->commits===$commits+1&&$db->writes===2,'Remove and add compose into exactly one SDK transaction.');
        $check(substr($db->rows['warehouse']['hex_blob'],0,32)===strtoupper(bin2hex($raw)),'Composed game-data operation preserves exact item bytes.');
        $check(count(array_filter($handles,static function($name):bool{return $name!=='MuOnline';}))===0,'Game-data batch never opens independent account or destination sessions.');
        $throws(static function()use($escaped):void{$escaped->removeItem(['type'=>'warehouse'],0,'99887766');},'Escaped writer cannot mutate after commit.',LogicException::class);
        $db->rows=$initial;$commits=$db->commits;
        $throws(static function()use($game,$dims):void{
            $game->transaction('tester',static function($tx)use($dims):void{
                $removed=$tx->removeItem(['type'=>'equipment','character'=>'Hero'],0,'99887766');
                try{$tx->addItem(['type'=>'warehouse'],$removed['raw_binary'],999,['w'=>1,'h'=>1],$dims);}catch(\Throwable $ignored){}
            });
        },'Swallowed mutation failure still forces the entire batch to roll back.',LogicException::class);
        $check($db->rows===$initial&&$db->commits===$commits,'Failed composed game-data operation restores source bytes.');
        $db->failAt=2;
        $throws(static function()use($game,$dims):void{
            $game->transaction('tester',static function($tx)use($dims):void{
                $removed=$tx->removeItem(['type'=>'equipment','character'=>'Hero'],0,'99887766');
                $tx->addItem(['type'=>'warehouse'],$removed['raw_binary'],0,['w'=>1,'h'=>1],$dims);
            });
        },'Destination write failure rolls back a composed game-data batch.',RuntimeException::class);
        $check($db->rows===$initial&&$db->commits===$commits,'No item is lost when composed destination persistence fails.');
        $db->failAt=0;
        $throws(static function()use($game):void{$game->removeItem('tester',['type'=>'equipment','character'=>'Hero'],0,'wrong');},'Deletion requires the expected serial.',DomainException::class);
        $check($db->rows===$initial,'Wrong serial deletes nothing.');
        $game->moveItem('tester',['type'=>'equipment','character'=>'Hero'],0,['type'=>'warehouse'],0,['w'=>1,'h'=>1],$dims);
        $check(substr($db->rows['warehouse']['hex_blob'],0,32)===strtoupper(bin2hex($raw)),'Public SDK move API preserves item bytes.');
        $game->removeItem('tester',['type'=>'warehouse'],0,'99887766');
        $check($db->rows['warehouse']['hex_blob']===$initial['warehouse']['hex_blob'],'Public SDK remove API clears only the selected item anchor.');
        $game->addItem('tester',['type'=>'warehouse'],$raw,0,['w'=>1,'h'=>1],$dims);
        $throws(static function()use($game,$raw):void{$game->addItem('tester',['type'=>'warehouse'],$raw,2,['w'=>1,'h'=>1],static function(){return [];});},'Unknown existing-item dimensions fail closed.',DomainException::class);
        $db->rows=$initial;$db->status=[['online'=>1,'disconnected_seconds'=>0]];
        $throws(static function()use($game,$raw,$dims):void{$game->addItem('tester',['type'=>'warehouse'],$raw,0,['w'=>1,'h'=>1],$dims);},'Public game-data mutations retain in-transaction offline enforcement.',DomainException::class);
        $check($db->rows===$initial,'Online game-data operation mutates no bytes.');
    } finally {
        foreach (new DirectoryIterator($directory) as $file) if (!$file->isDot() && $file->isFile()) unlink($file->getPathname());
        rmdir($directory);
    }
};