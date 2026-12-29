<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Adapters\{AdapterFactory,MappingValidator,Presets};
use ZendaMod\CommerceCore\Contracts\SqlConnectionInterface;
use ZendaMod\CommerceCore\Domain\Diagnostics\SchemaDiagnosticService;

/**
 * Adversarial identity authorization suite.
 *
 * A commerce write is only safe when the native row it addresses is unique.
 * This suite proves the two halves of that statement separately:
 *
 * - The catalog rules decide which unique keys may authorize an identity, and
 *   they distinguish a write-backed entity from a read-only one.
 * - The money write binds the same identity the catalog verified, so a Zen
 *   change can never reach a row that belongs to another account or to a
 *   different vault.
 *
 * The connection is a synthetic double. No installed bootstrap, SQL server,
 * payment, delivery or migration is involved.
 */
return static function(callable $check,callable $throws):void {
    $make=static function(array $settings,array $options=[]):SqlConnectionInterface{
        return new class($settings,$options) implements SqlConnectionInterface {
            public array $settings;
            public array $options;
            public array $characters=[];
            public array $warehouses=[];
            public array $queries=[];
            public bool $active=false;
            /** Optional hook that models another writer changing the rows. */
            public $afterRead=null;
            /** Counts the native money reads, so a race can be placed exactly. */
            public int $moneyReads=0;
            /** A concurrent change belongs to another transaction and survives our rollback. */
            public bool $restoreOnError=true;
            public function __construct(array $settings,array $options){
                $this->settings=MappingValidator::validate($settings);
                $this->options=$options;
            }
            public function driver():string{return 'pdo_sqlsrv';}
            public function inTransaction():bool{return $this->active;}
            public function transaction(callable $operation){
                if($this->active)throw new LogicException('nested transaction');
                $snapshot=[$this->characters,$this->warehouses];$this->active=true;
                try{return $operation($this);}catch(Throwable $error){if($this->restoreOnError)[$this->characters,$this->warehouses]=$snapshot;throw $error;}finally{$this->active=false;}
            }
            public function execute(string $sql,array $params=[]):int{
                $this->queries[]=[$sql,$params];
                return $this->applyUpdate($sql,$params);
            }
            public function fetchOne(string $sql,array $params=[]):?array{
                $rows=$this->fetchAll($sql,$params);
                return $rows[0]??null;
            }
            public function fetchAll(string $sql,array $params=[]):array{
                $this->queries[]=[$sql,$params];
                if(strpos($sql,'SERVERPROPERTY')!==false)return [['engine_edition'=>3,'database_name'=>$this->settings['game_database']]];
                if(strpos($sql,'DB_ID')!==false)return [['db_id'=>1]];
                if(strpos($sql,'@@TRANCOUNT')!==false)return [['transaction_count'=>$this->active?1:0,'transaction_state'=>1]];
                if(strpos($sql,'sp_getapplock')!==false)return [['lock_result'=>0]];
                if(strpos($sql,'module_definition')!==false)return [['module_definition'=>'CREATE PROCEDURE dbo.WZ_GetItemSerial AS BEGIN UPDATE GameServerInfo SET @ItemSerial = ItemSerial = ItemSerial + 1; SELECT @ItemSerial AS ItemSerial; END']];
                if(strpos($sql,'.sys.')!==false){
                    $logical=strpos($sql,'['.$this->settings['account_database'].'].sys.')!==false?'account':'game';
                    if(strpos($sql,'procedure_name')!==false)return $this->procedures($logical);
                    if(strpos($sql,'key_ordinal')!==false)return $this->indexes($logical);
                    return $this->columns($logical);
                }
                if(strpos($sql,'AS account')!==false){
                    $account=(string)($params[0]??'');
                    if($account==='')return [];
                    return [['account'=>$account,'blocked'=>0,'personal_id'=>'1234567890123']];
                }
                if(strpos($sql,'AS online')!==false)return [['online'=>0,'disconnected_seconds'=>3600]];
                if(strpos($sql,'AS name')!==false&&stripos($sql,'[Character]')!==false){
                    $account=(string)($params[0]??'');$rows=[];
                    foreach($this->characters as $row){
                        if((string)$row['AccountID']!==$account)continue;
                        if((int)($row['CtlCode']??0)!==0)continue;
                        $rows[]=['name'=>$row['Name'],'balance'=>(int)($row['Money']??0)];
                    }
                    $this->moneyReads++;
                    if(is_callable($this->afterRead))($this->afterRead)($this);
                    return $rows;
                }
                if(strpos($sql,'AS balance')!==false){
                    $account=(string)($params[0]??'');$rows=[];
                    foreach($this->warehouses as $row){
                        if((string)$row['AccountID']!==$account)continue;
                        if(strpos($sql,'[Number]')!==false&&(int)($row['Number']??0)!==(int)($params[1]??0))continue;
                        $rows[]=['balance'=>(int)($row['Money']??0)];
                    }
                    $this->moneyReads++;
                    if(is_callable($this->afterRead))($this->afterRead)($this);
                    return array_slice($rows,0,2);
                }
                return [];
            }
            /** Synthetic catalog metadata. Index sets can be replaced per entity. */
            private function columns(string $logical):array{
                $rows=[];
                foreach($this->settings['mappings'] as $kind=>$map){
                    if($map['database']!==$logical)continue;
                    if($kind==='ext_warehouse'&&empty($map['enabled']))continue;
                    if($kind==='status'&&array_key_exists('status_columns',$this->options)&&!$this->options['status_columns'])continue;
                    foreach($map as $key=>$name){
                if(in_array($key,['database','schema','table','slots','width','height','offset','enabled','normal_slots'],true)||$name===null)continue;
                        $type=in_array($key,['key','owner','personal_id'],true)?'varchar':($key==='binary'?'varbinary':($key==='disconnected_at'?'datetime':'int'));
                        $rows[]=['schema_name'=>$map['schema'],'table_name'=>$map['table'],'column_name'=>$name,'data_type'=>$type,
                            'max_length'=>$key==='binary'?$map['slots']*$this->settings['item_bytes']:($key==='personal_id'?13:10),
                            'is_nullable'=>0,'is_identity'=>0,'is_computed'=>0,'precision'=>10,'scale'=>0];
                    }
                }
                foreach($this->settings['currencies'] as $code=>$currency){
                    if($code==='ZEN'||($currency['database']??'game')!==$logical)continue;
                    $rows[]=['schema_name'=>$currency['schema'],'table_name'=>$currency['table'],'column_name'=>$currency['key'],'data_type'=>'varchar',
                        'max_length'=>10,'is_nullable'=>0,'is_identity'=>0,'is_computed'=>0,'precision'=>10,'scale'=>0];
                    $rows[]=['schema_name'=>$currency['schema'],'table_name'=>$currency['table'],'column_name'=>$currency['column'],'data_type'=>'int',
                        'max_length'=>4,'is_nullable'=>0,'is_identity'=>0,'is_computed'=>0,'precision'=>10,'scale'=>0];
                }
                return $rows;
            }
            private function indexes(string $logical):array{
                $rows=[];
                foreach($this->settings['mappings'] as $kind=>$map){
                    if($map['database']!==$logical)continue;
                    if($kind==='ext_warehouse'&&empty($map['enabled']))continue;
                    $override=$this->options['indexes'][$kind]??null;
                    $keys=$override??[$map['key']];
                    if($kind==='ext_warehouse'&&$override===null)$keys[]=$map['number'];
                    foreach($keys as $ordinal=>$name)$rows[]=['schema_name'=>$map['schema'],'table_name'=>$map['table'],'column_name'=>$name,'index_id'=>1,'key_ordinal'=>$ordinal+1];
                }
                foreach($this->settings['currencies'] as $code=>$currency){
                    if($code==='ZEN'||($currency['database']??'game')!==$logical)continue;
                    $keys=$this->options['currency_indexes'][$code]??[$currency['key']];
                    foreach($keys as $ordinal=>$name)$rows[]=['schema_name'=>$currency['schema'],'table_name'=>$currency['table'],'column_name'=>$name,'index_id'=>1,'key_ordinal'=>$ordinal+1];
                }
                return $rows;
            }
            private function procedures(string $logical):array{
                $rows=[];
                foreach(['serial'=>'game','disconnect_procedure'=>'account'] as $key=>$target){
                    if($target!==$logical)continue;
                    if(($this->options['procedures'][$key]??true)===false)continue;
                    $rows[]=['schema_name'=>$this->settings[$key]['schema'],'procedure_name'=>$this->settings[$key]['procedure']];
                }
                return $rows;
            }
            /** Applies a modelled money update to the in-memory rows. */
            private function applyUpdate(string $sql,array $params):int{
                if(!preg_match('/^UPDATE\s+(.+?)\s+WITH\s+\(ROWLOCK\)\s+SET\s+\[(\w+)\]=\[(\w+)\]([+-])\?\s+WHERE\s+(.+)$/i',$sql,$m))return 0;
                $table=$m[1];$column=$m[2];$operator=$m[4];$where=$m[5];
                $amount=(float)($params[0]??0);$rest=array_slice($params,1);
                $rows=stripos($table,'[Character]')!==false?$this->characters:$this->warehouses;
                $affected=0;
                foreach($rows as $index=>$row){
                    if(!$this->matches($row,$where,$rest))continue;
                    $value=(float)($row[$column]??0);
                    $rows[$index][$column]=(int)($operator==='-'?$value-$amount:$value+$amount);
                    $affected++;
                }
                if(stripos($table,'[Character]')!==false)$this->characters=$rows;else $this->warehouses=$rows;
                return $affected;
            }
            private function matches(array $row,string $where,array $params):bool{
                $index=0;
                foreach(preg_split('/\s+AND\s+/i',$where) as $condition){
                    $condition=trim($condition);
                    if(preg_match('/^\[(\w+)\]=(.*)$/',$condition,$m)){
                        $expected=$m[2]==='?'?($params[$index]??null):$m[2];
                        if($m[2]==='?')$index++;
                        if((string)($row[$m[1]]??'')!==(string)$expected)return false;
                        continue;
                    }
                    if(preg_match('/^\[(\w+)\]>=(.*)$/',$condition,$m)){
                        $expected=(float)($params[$index]??0);$index++;
                        if(!is_numeric($row[$m[1]]??null)||(float)$row[$m[1]]<$expected)return false;
                        continue;
                    }
                    if(preg_match('/^\[(\w+)\]<=(.*)$/',$condition,$m)){
                        $expected=(float)($params[$index]??0);$index++;
                        if(!is_numeric($row[$m[1]]??null)||(float)$row[$m[1]]>$expected)return false;
                        continue;
                    }
                    if(preg_match('/^\(\[(\w+)\]=0 OR \[(\w+)\] IS NULL\)$/i',$condition,$m)){
                        $value=$row[$m[1]]??null;
                        if(!($value===null||(int)$value===0))return false;
                        continue;
                    }
                    return false;
                }
                return true;
            }
        };
    };
    $base=Presets::defaults('kayito97k');
    $base['game_database']='SyntheticGame';$base['account_database']='SyntheticAccount';
    $base['enabled']=true;$base['format_verified']=true;
    $base['format_evidence']='Synthetic ten-byte layout verified against the fixture inventory column width.';
    $base['currencies']=['ZEN'=>['database'=>'game','schema'=>'dbo','table'=>'Ignored','key'=>'AccountID','column'=>'Money','active'=>true,'maximum'=>2000000000]];
    $codeOf=static function(array $report,string $code):?array{
        foreach($report['checks'] as $check)if($check['code']===$code)return $check;
        return null;
    };
    $advisoryOf=static function(array $report,string $code):bool{
        foreach($report['advisories'] as $advisory)if($advisory['code']===$code)return true;
        return false;
    };

    // -- Catalog identity rules ------------------------------------------------
    $unrelated=$make($base,['indexes'=>['character'=>['cLevel']]]);
    $report=(new SchemaDiagnosticService($unrelated,$unrelated->settings))->inspect();
    $check($codeOf($report,'character.unique')!==null&&!$codeOf($report,'character.unique')['ok'],'A unique key outside the identity predicate does not authorize the character identity');
    $check(!$report['ok'],'A write-backed identity without a covering unique key makes the schema read-only');
    $check($report['read_only'],'An unverifiable schema is reported as read-only');
    $throws(static function()use($unrelated){
        $adapter=AdapterFactory::create($unrelated,$unrelated->settings);
        $unrelated->transaction(static function()use($adapter){$adapter->assertWritable();});
    },'A commerce write is refused while the character identity is not uniquely indexed',DomainException::class);

    $perAccount=$make($base,['indexes'=>['character'=>['AccountID','Name']]]);
    $report=(new SchemaDiagnosticService($perAccount,$perAccount->settings))->inspect();
    $check($codeOf($report,'character.unique')['ok'],'A unique key over the whole identity predicate authorizes the character identity');
    $check($report['ok'],'A per-account unique character key is structurally compatible');

    $ownerOnly=$make($base,['indexes'=>['character'=>['AccountID']]]);
    $report=(new SchemaDiagnosticService($ownerOnly,$ownerOnly->settings))->inspect();
    $check($codeOf($report,'character.unique')['ok'],'A unique key over a bound subset of the predicate still proves the identity');
    $check($advisoryOf($report,'character.identity_key_not_indexed'),'A covering unique key that omits the identity column is reported');

    $unrelatedAccount=$make($base,['indexes'=>['account'=>['sno__numb']]]);
    $report=(new SchemaDiagnosticService($unrelatedAccount,$unrelatedAccount->settings))->inspect();
    $check($codeOf($report,'account.unique')['ok'],'A read-only identity stays compatible without a catalog unique key');
    $check($advisoryOf($report,'account.identity_runtime'),'A read-only identity without a catalog unique key is reported as runtime guarded');

    $unrelatedStatus=$make($base,['indexes'=>['status'=>['DisConnectTM']]]);
    $report=(new SchemaDiagnosticService($unrelatedStatus,$unrelatedStatus->settings))->inspect();
    $check($codeOf($report,'status.unique')['ok'],'The status identity stays compatible without a catalog unique key');
    $check($advisoryOf($report,'status.identity_runtime'),'A status identity without a catalog unique key is reported as runtime guarded');

    $weakEvidence=$make(array_replace($base,['format_evidence'=>'test']));
    $report=(new SchemaDiagnosticService($weakEvidence,$weakEvidence->settings))->inspect();
    $check($advisoryOf($report,'format.evidence_weak'),'A placeholder format evidence is reported instead of being hidden behind a saved switch');
    $check($codeOf($report,'format.verified')['ok'],'A weak evidence note does not silently revoke an approval the operator already saved');

    $currencySettings=$base;
    $currencySettings['currencies']=['CREDITS'=>['database'=>'game','schema'=>'dbo','table'=>'Wallet','key'=>'AccountID','column'=>'Balance','active'=>true,'maximum'=>2000000000]];
    $currencyDb=$make($currencySettings);
    $report=(new SchemaDiagnosticService($currencyDb,$currencyDb->settings))->inspect();
    $check($codeOf($report,'currency.CREDITS.owner')['ok'],'A currency owner needs a unique key over exactly its owner column');
    $check($report['ok'],'A currency with an exact owner key stays compatible');
    $currencyWithExtra=$make($currencySettings,['currency_indexes'=>['CREDITS'=>['AccountID','Level']]]);
    $report=(new SchemaDiagnosticService($currencyWithExtra,$currencyWithExtra->settings))->inspect();
    $check(!$codeOf($report,'currency.CREDITS.owner')['ok'],'A unique key with an extra column does not authorize a currency owner');
    $check(!$report['ok'],'A currency without an exact owner key makes the schema read-only');

    // -- Offline evidence is the status table, and only the status table --------
    // `disconnect_procedure` is a configured mapping that the diagnostic accepts
    // as an alternative to the status table and that no adapter ever executes.
    // These checks pin both halves: it must not become a requirement, and it must
    // never become an authorization path.
    $noProcedure=$make($base,['procedures'=>['disconnect_procedure'=>false]]);
    $report=(new SchemaDiagnosticService($noProcedure,$noProcedure->settings))->inspect();
    $check($codeOf($report,'procedure.disconnect_procedure')['ok'],'The status table alone satisfies offline evidence when the native procedure is absent');
    $check($report['ok'],'A deployment without the configured native disconnect procedure stays compatible');

    $noEvidence=$make($base,['procedures'=>['disconnect_procedure'=>false],'status_columns'=>false]);
    $report=(new SchemaDiagnosticService($noEvidence,$noEvidence->settings))->inspect();
    $check(!$codeOf($report,'procedure.disconnect_procedure')['ok'],'Neither offline evidence source is optional');

    $procedureOnly=$make($base,['status_columns'=>false]);
    $report=(new SchemaDiagnosticService($procedureOnly,$procedureOnly->settings))->inspect();
    $check($codeOf($report,'procedure.disconnect_procedure')['ok'],'The presence of the configured native procedure satisfies its own check');
    $check(!$report['ok'],'The configured native procedure cannot stand in for the online status table');
    $throws(static function()use($procedureOnly){
        $adapter=AdapterFactory::create($procedureOnly,$procedureOnly->settings);
        $procedureOnly->transaction(static function()use($adapter){$adapter->assertWritable();});
    },'A commerce write is refused when only the native disconnect procedure exists',DomainException::class);

    $procedureName=(string)$noProcedure->settings['disconnect_procedure']['procedure'];
    $settled=$make($base);
    $settled->characters=[['AccountID'=>'Tester','Name'=>'Hero','Money'=>100,'CtlCode'=>0]];
    $settled->warehouses=[['AccountID'=>'Tester','Money'=>0]];
    $settledAdapter=AdapterFactory::create($settled,$settled->settings);
    $settled->transaction(static function()use($settledAdapter){$settledAdapter->currencies()->adjust('ZEN','Tester',50,'Hero');});
    $executed=false;
    foreach($settled->queries as $query)if(stripos($query[0],$procedureName)!==false)$executed=true;
    $check(!$executed,'The configured native disconnect procedure is never executed; offline evidence is read from the status table');

    // -- Write identity ---------------------------------------------------------
    $zen=$make($base);
    $zen->characters=[['AccountID'=>'Tester','Name'=>'Hero','Money'=>100,'CtlCode'=>0],['AccountID'=>'Other','Name'=>'Hero','Money'=>100,'CtlCode'=>0]];
    $zen->warehouses=[['AccountID'=>'Tester','Money'=>0]];
    $adapter=AdapterFactory::create($zen,$zen->settings);
    $zen->transaction(static function()use($adapter){$adapter->currencies()->adjust('ZEN','Tester',50,'Hero');});
    $check($zen->characters[0]['Money']===150,'A Zen credit reaches the character of the paying account');
    $check($zen->characters[1]['Money']===100,'A Zen credit cannot reach a same-named character of another account');
    $moneyUpdate=null;
    foreach($zen->queries as $query)if(stripos($query[0],'UPDATE')===0&&stripos($query[0],'[Character]')!==false)$moneyUpdate=$query;
    $check($moneyUpdate!==null,'The character money write is issued');
    $check(stripos($moneyUpdate[0],'[AccountID]')!==false,'The character money write binds the account that owns the character');
    $check(in_array('Tester',$moneyUpdate[1],true),'The character money write carries the owning account as a bound value');

    $numbered=$base;
    $numbered['mappings']['warehouse']['number']='Number';
    $vaults=$make($numbered,['indexes'=>['warehouse'=>['AccountID','Number']]]);
    $vaults->characters=[];
    $vaults->warehouses=[['AccountID'=>'Tester','Number'=>0,'Money'=>500],['AccountID'=>'Tester','Number'=>1,'Money'=>400]];
    $vaultAdapter=AdapterFactory::create($vaults,$vaults->settings);
    $vaults->transaction(static function()use($vaultAdapter){$vaultAdapter->currencies()->adjust('ZEN','Tester',50);});
    $check($vaults->warehouses[0]['Money']===550,'A Zen credit reaches the primary vault of the paying account');
    $check($vaults->warehouses[1]['Money']===400,'A Zen credit cannot reach another vault of the same account');

    $debit=$make($base);
    $debit->characters=[['AccountID'=>'Tester','Name'=>'Hero','Money'=>100,'CtlCode'=>0],['AccountID'=>'Other','Name'=>'Hero','Money'=>100,'CtlCode'=>0]];
    $debit->warehouses=[['AccountID'=>'Tester','Money'=>0]];
    $debitAdapter=AdapterFactory::create($debit,$debit->settings);
    $debit->transaction(static function()use($debitAdapter){$debitAdapter->currencies()->adjust('ZEN','Tester',-40,'Hero');});
    $check($debit->characters[0]['Money']===60,'A Zen debit is taken from the character of the paying account');
    $check($debit->characters[1]['Money']===100,'A Zen debit cannot reach a same-named character of another account');

    // A balance that moves between the read and the write must fail the change
    // instead of leaving the ledger believing that the money moved.
    $raced=$make($base);
    $raced->characters=[['AccountID'=>'Tester','Name'=>'Hero','Money'=>100,'CtlCode'=>0]];
    $raced->warehouses=[['AccountID'=>'Tester','Money'=>0]];
    $raced->restoreOnError=false;
    // The race starts once the ledger has decided what to change and before it
    // writes. The fourth money read is the character list the write is based
    // on: the balance read and the write-time re-read of the vault and of the
    // characters come first.
    $raced->afterRead=static function($db){if($db->moneyReads>=4)$db->characters[0]['Money']=10;};
    $racedAdapter=AdapterFactory::create($raced,$raced->settings);
    $throws(static function()use($raced,$racedAdapter){
        $raced->transaction(static function()use($racedAdapter){$racedAdapter->currencies()->adjust('ZEN','Tester',-40,'Hero');});
    },'A Zen debit that reaches no native row fails the operation',RuntimeException::class);
    $check($raced->characters[0]['Money']===10,'A failed Zen debit leaves the native balance exactly as the other writer left it');

    // A credit that reaches no native row must fail too, or the ledger would
    // report money that was never given.
    $renamed=$make($base);
    $renamed->characters=[['AccountID'=>'Tester','Name'=>'Hero','Money'=>0,'CtlCode'=>0]];
    $renamed->warehouses=[['AccountID'=>'Tester','Money'=>0]];
    $renamed->restoreOnError=false;
    $renamed->afterRead=static function($db){if($db->moneyReads>=4)$db->characters[0]['Name']='Renamed';};
    $renamedAdapter=AdapterFactory::create($renamed,$renamed->settings);
    $throws(static function()use($renamed,$renamedAdapter){
        $renamed->transaction(static function()use($renamedAdapter){$renamedAdapter->currencies()->adjust('ZEN','Tester',50,'Hero');});
    },'A Zen credit that reaches no native row fails the operation',RuntimeException::class);
    $check($renamed->characters[0]['Money']===0,'A failed Zen credit does not report a balance that was never granted');
};
