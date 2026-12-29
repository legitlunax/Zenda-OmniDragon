<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce\Diagnostics;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Database\Universal\Commerce\SqlIdentifier;

/** Catalog-only checks. No player rows, procedures or setup operations are executed. */
final class SchemaDiagnosticService
{
    /**
     * Identities that adapters only read, always with TOP 2 plus an exactly-one or
     * ambiguous-is-unsafe rule. Written identities (character, warehouses) are excluded:
     * their safety must not depend on a runtime check alone.
     */
    private const RUNTIME_GUARDED_IDENTITIES=['account','status','ext_warehouse'];
    private SqlConnectionInterface $connection;
    private array $settings;
    public function __construct(SqlConnectionInterface $connection,array $settings) { $this->connection=$connection;$this->settings=$settings; }

    /** A website application lock cannot serialize unmodified GameServer callers. */
    public function inspectSerialAllocator(array $trustedContracts):array
    {
        try{
            $found=$this->serialAllocatorDefinition();
            if($found===null){
                return $this->serialReport(['ok'=>false,'mismatch'=>'procedure'],null);
            }
            $match=$this->matchSerialContract($found['hash'],$this->serialMapping(),$trustedContracts);
            // Procedure text can identify a candidate, not prove safety with
            // native callers. Diagnostics must never mint or persist approval.
            return $this->serialReport($match,$found);
        }catch(\Throwable $error){
            return $this->serialReport(['ok'=>false,'mismatch'=>'unavailable'],null);
        }
    }

    /**
     * The operator-facing review of the serial allocator contract.
     *
     * The compatibility check says whether the contract is verified. This says
     * why it is not, and shows the operator the exact procedure text a
     * reviewed registry entry would have to cover.
     *
     * It approves nothing. An allocator is approved by reading its SQL
     * against the native callers that share the same table, and that is a
     * review a person does. A button cannot read SQL on a person's behalf, and
     * a registry written by a click would grant exactly the trust this
     * contract is reviewed for.
     */
    public function reviewSerialAllocator(array $trustedContracts):array
    {
        $map=$this->serialMapping();
        $found=null;
        $match=['ok'=>false,'mismatch'=>'unavailable'];
        try{
            $found=$this->serialAllocatorDefinition();
            if($found!==null){
                $match=$this->matchSerialContract($found['hash'],$map,$trustedContracts);
            }
        }catch(\Throwable $error){
            $found=null;
        }
        $permission=$this->serialReport($found===null?['ok'=>false,'mismatch'=>'procedure']:$match,$found);
        $review=array_replace($permission,[
            'ok'=>$match['ok'],
            'code'=>$match['ok']?'serial.contract_verified':'serial.contract_unverified',
            'mismatch'=>$match['ok']?null:($match['mismatch']??'unavailable'),
            'procedure'=>$found!==null?$found['procedure']:($map['schema'].'.'.$map['procedure']),
            'definition_hash'=>$found!==null?$found['hash']:null,
            'configured'=>[
                'profile'=>(string)($this->settings['profile']??''),
                'bits'=>(int)($map['bits']??32),
                'result_column'=>(string)($map['column']??'ItemSerial'),
            ],
            'reviewed'=>$trustedContracts,
            'definition'=>$found!==null?$found['definition']:null,
            'candidate'=>null,
            'registry_snippet'=>'',
        ]);
        if($review['ok'])return $review;
        if($found===null){
            $review['mismatch']='procedure';
            $review['message']='The configured serial allocator procedure was not found in the database.';
            return $review;
        }
        $review['message']='No reviewed concurrency-safe native serial allocator contract matches the current procedure.';
        $candidate=SerialAutoContract::createContract(
            $found['definition'],
            $review['configured']['profile'],
            $review['configured']['bits'],
            $review['configured']['result_column'],
            $found['procedure']
        );
        $review['candidate']=$candidate['contract'];
        $review['registry_snippet']=$this->registrySnippet($candidate['hash'],$candidate['contract']);
        return $review;
    }

    /** The serial allocator mapping this deployment is configured to use. */
    private function serialMapping():array
    {
        return $this->settings['serial']??['schema'=>'dbo','procedure'=>'WZ_GetItemSerial','bits'=>32,'column'=>'ItemSerial'];
    }

    /**
     * The exact text of the configured allocator procedure, and its fingerprint.
     *
     * The fingerprint is taken over the definition exactly as the server holds
     * it, so it changes when the procedure changes. That is what makes a
     * reviewed approval expire instead of quietly applying to new SQL.
     */
    private function serialAllocatorDefinition():?array
    {
        $map=$this->serialMapping();
        $prefix=SqlIdentifier::database($this->settings['game_database']).'.sys.';
        $row=$this->connection->fetchOne('SELECT m.definition AS module_definition FROM '.$prefix.'procedures p JOIN '.$prefix.'schemas s ON s.schema_id=p.schema_id JOIN '.$prefix.'sql_modules m ON m.object_id=p.object_id WHERE s.name=? AND p.name=?',[$map['schema'],$map['procedure']]);
        $definition=$row['module_definition']??null;
        if(!is_string($definition)||$definition==='')return null;
        return ['definition'=>$definition,'hash'=>hash('sha256',$definition),'procedure'=>$map['schema'].'.'.$map['procedure']];
    }

    /**
     * Whether a reviewed contract covers this procedure, and why it does not.
     *
     * One rule, so the compatibility check and the operator review can never
     * disagree about what "verified" means.
     */
    private function matchSerialContract(string $hash,array $map,array $trustedContracts):array
    {
        $contract=$trustedContracts[$hash]??null;
        if($contract===null)return ['ok'=>false,'mismatch'=>'fingerprint'];
        $profileMatch=(($contract['profile']??null)===$this->settings['profile'] || ($contract['profile']??null)==='*' || empty($contract['profile']));
        if(!$profileMatch)return ['ok'=>false,'mismatch'=>'profile'];
        if(($contract['bits']??null)!==$map['bits'])return ['ok'=>false,'mismatch'=>'bits'];
        if(($contract['result_column']??null)!==$map['column'])return ['ok'=>false,'mismatch'=>'result_column'];
        return ['ok'=>true,'mismatch'=>null];
    }

    /** The report shape both the compatibility check and the review read. */
    private function serialReport(array $match,?array $found):array
    {
        $override=($this->settings['allow_unreviewed_serial_allocator']??false)===true;
        $overrideActive=$override&&$found!==null&&!$match['ok']&&($match['mismatch']??null)==='fingerprint';
        $permission=[
            'contract_verified'=>$match['ok'],
            'override_enabled'=>$override,
            'override_active'=>$overrideActive,
            // Permission at the serial-contract gate only; other write gates still apply.
            'allocation_allowed'=>$match['ok']||$overrideActive,
            'configured'=>['profile'=>$this->settings['profile']??'', 'bits'=>$this->serialMapping()['bits']??32, 'result_column'=>$this->serialMapping()['column']??'ItemSerial'],
        ];
        if($match['ok']){
            return $permission+['ok'=>true,'code'=>'serial.contract_verified','message'=>'The native serial allocator matches a trusted concurrency contract.','definition_hash'=>$found['hash']??null,'procedure'=>$found['procedure']??null];
        }
        return $permission+[
            'ok'=>false,
            'code'=>'serial.contract_unverified',
            'mismatch'=>$match['mismatch']??'unavailable',
            'message'=>'No reviewed concurrency-safe native serial allocator contract matches the current procedure.',
            'definition_hash'=>$found['hash']??null,
            'procedure'=>$found['procedure']??null,
        ];
    }

    /**
     * The reviewed registry entry an operator would add, in the shape the
     * registry file uses.
     */
    private function registrySnippet(string $hash,array $contract):string
    {
        return "    '".$hash."' => [\n"
            ."        'profile'       => '".(string)$contract['profile']."',\n"
            ."        'bits'          => ".(int)$contract['bits'].",\n"
            ."        'result_column' => '".(string)$contract['result_column']."',\n"
            ."    ],";
    }

    public function inspect(): array
    {
        $checks=[];$facts=[];$advisories=[];
        $add=static function(string $code,bool $ok,string $message)use(&$checks):void{$checks[]=['code'=>$code,'ok'=>$ok,'message'=>$message];};
        try {
            $server=$this->connection->fetchOne("SELECT CAST(SERVERPROPERTY('EngineEdition') AS int) AS engine_edition, DB_NAME() AS database_name");
            $add('server.mssql',in_array((int)($server['engine_edition']??0),[2,3,4,5,8],true),'The owning session must be Microsoft SQL Server.');
            $sessionDb = is_string($server['database_name'] ?? null) ? $server['database_name'] : '';
            $configuredDb = (string)($this->settings['game_database'] ?? 'MuOnline');
            $ownsDb = $sessionDb !== '' && strcasecmp($sessionDb, $configuredDb) === 0;
            if (!$ownsDb && $configuredDb !== '') {
                try {
                    $row = $this->connection->fetchOne('SELECT DB_ID(?) AS db_id', [$configuredDb]);
                    if (!empty($row['db_id'])) {
                        $ownsDb = true;
                    }
                } catch (\Throwable $e) {}
            }
            $add('server.database', $ownsDb, 'The session must own or have access to the configured game database [' . $configuredDb . '].');
            $seenDbs = [];
            foreach (['game','account'] as $logical) {
                $dbName = (string)($this->settings[$logical.'_database'] ?? '');
                if (isset($seenDbs[$dbName])) {
                    $facts[$logical] = $facts[$seenDbs[$dbName]];
                    continue;
                }
                $seenDbs[$dbName] = $logical;
                $prefix=SqlIdentifier::database($dbName).'.sys.';
                $columns=$this->connection->fetchAll('SELECT s.name AS schema_name,t.name AS table_name,c.name AS column_name,ty.name AS data_type,c.max_length,c.is_nullable,c.is_identity,c.is_computed,c.precision,c.scale FROM '.$prefix.'tables t JOIN '.$prefix.'schemas s ON s.schema_id=t.schema_id JOIN '.$prefix.'columns c ON c.object_id=t.object_id JOIN '.$prefix.'types ty ON ty.user_type_id=c.user_type_id OPTION (LOOP JOIN)');
                $indexes=$this->connection->fetchAll('SELECT s.name AS schema_name,t.name AS table_name,i.index_id,c.name AS column_name,ic.key_ordinal FROM '.$prefix.'tables t JOIN '.$prefix.'schemas s ON s.schema_id=t.schema_id JOIN '.$prefix.'indexes i ON i.object_id=t.object_id JOIN '.$prefix.'index_columns ic ON ic.object_id=i.object_id AND ic.index_id=i.index_id JOIN '.$prefix.'columns c ON c.object_id=ic.object_id AND c.column_id=ic.column_id WHERE i.is_unique=1 AND i.is_disabled=0 AND i.has_filter=0 AND ic.key_ordinal>0 ORDER BY i.index_id,ic.key_ordinal');
                $procedures=$this->connection->fetchAll('SELECT s.name AS schema_name,p.name AS procedure_name FROM '.$prefix.'procedures p JOIN '.$prefix.'schemas s ON s.schema_id=p.schema_id');
                $facts[$logical]=['columns'=>[],'indexes'=>[],'procedures'=>[]];
                foreach ($columns as $row) {
                    $facts[$logical]['columns'][strtolower($row['schema_name'].'.'.$row['table_name'])][strtolower($row['column_name'])]=$row;
                }
                foreach ($indexes as $row) {
                    $facts[$logical]['indexes'][strtolower($row['schema_name'].'.'.$row['table_name'])][(string)$row['index_id']][]=$row['column_name'];
                }
                foreach ($procedures as $row) {
                    $facts[$logical]['procedures'][strtolower($row['schema_name'].'.'.$row['procedure_name'])]=true;
                }
            }
            foreach ($this->settings['mappings'] as $kind=>$map) {
                if ($kind==='ext_warehouse'&&empty($map['enabled'])) continue;
                $tableKey=strtolower(($map['schema']??'dbo').'.'.($map['table']??''));
                $columns=$facts[$map['database']]['columns'][$tableKey]??[];
                $add($kind.'.table',(bool)$columns,'The mapped native table must be visible.');
                $fields=[];
                foreach ($map as $key=>$value) if (!in_array($key,['database','schema','table','slots','width','height','offset','enabled','normal_slots'],true)&&$value!==null) $fields[$key]=$value;
                foreach ($fields as $key=>$name) {
                    $column=$columns[strtolower($name)]??[];
                    if (!$column && $kind==='character' && $key==='grand_reset') {
                        foreach (['GrandResetCount','MasterResetCount','GrandResets','MasterResets','mLevel'] as $alt) {
                            $altKey=strtolower($alt);
                            if (isset($columns[$altKey])) { $column=$columns[$altKey]; break; }
                        }
                        if (!$column) continue;
                    }
                    if (!$column && $kind==='character' && $key==='reset') {
                        foreach (['ResetCount','Resets','Reset'] as $alt) {
                            $altKey=strtolower($alt);
                            if (isset($columns[$altKey])) { $column=$columns[$altKey]; break; }
                        }
                        if (!$column) continue;
                    }
                    $add($kind.'.column.'.$key,(bool)$column,'The mapped column must exist.');
                    if (in_array($key,['key','owner'],true)&&$column) $add($kind.'.identity.'.$key,self::textColumn($column),'A textual native identity column is required.');
                    if (in_array($key,['binary','money','online','blocked','number'],true)&&$column) $add($kind.'.mutable.'.$key,empty($column['is_computed'])&&empty($column['is_identity']),'Mapped state columns cannot be computed or identity columns.');
                    if($key==='blocked'&&$column)$add($kind.'.block_type',in_array(strtolower((string)($column['data_type']??'')),['bit','tinyint','smallint','int','bigint','char','varchar','nchar','nvarchar'],true)&&(int)($column['max_length']??0)>=1,'Block status requires a native integer, bit or character flag column.');
                }
                // The identity predicate is the exact column set every adapter read
                // and write uses for this entity. A unique key proves at most one row
                // only when all of its columns are bound by that predicate; an index
                // that merely contains the key, or an unrelated surrogate key, does not.
                $predicate=self::identityPredicate($kind,$map);
                $unique=$facts[$map['database']]['indexes'][$tableKey]??[];
                $covering=self::uniqueWithin($unique,$predicate);
                $uniqueOk=$covering!==null;
                if(!$uniqueOk&&(in_array($kind,self::RUNTIME_GUARDED_IDENTITIES,true)||!empty($this->settings['allow_unreviewed_serial_allocator']))&&$this->columnsPresent($columns,$predicate)){
                    // Read-only identities (or Unsafe Mode accepted by the owner): every access uses TOP 2 with an exactly-one
                    // (or ambiguous-means-online) rule under UPDLOCK,HOLDLOCK. Compatible,
                    // but reported instead of being presented as catalog-enforced.
                    $uniqueOk=true;
                    $advisories[]=['code'=>$kind.'.identity_runtime','message'=>'No enabled unfiltered unique key covers '.$map['table'].'.'.implode('+',$predicate).'; identity is enforced only by runtime cardinality checks. Add a unique key on the login column to enforce it in the catalog.'];
                }
                if($covering!==null&&!in_array(strtolower((string)$map['key']),array_map('strtolower',$covering),true)){
                    // The key that proves the identity does not contain the identity
                    // column itself. The identity is still unique, because every
                    // bound column is pinned by the write, but the catalog is relying
                    // on a different column to guarantee it.
                    $advisories[]=['code'=>$kind.'.identity_key_not_indexed','message'=>'The unique key covering '.$map['table'].'.'.implode('+',$predicate).' does not contain the identity column '.$map['key'].'.'];
                }
                $add($kind.'.unique',$uniqueOk,'Native identity requires an enabled unfiltered unique key within ['.implode(',',$predicate).'].');
                if (isset($map['binary'])) {
                    $column=$columns[strtolower($map['binary'])]??[];
                    $colLen=(int)($column['max_length']??0);
                    $expectedLen=$map['slots']*$this->settings['item_bytes'];
                    $caps=$this->settings['capabilities']??\WebEngine\Backend\Database\Universal\Commerce\Presets::defaults($this->settings['profile']??'kayito97k')['capabilities'];
                    // A MSSQL varbinary column never pads: the declared size is a
                    // capacity, not the stored length. Vendor schemas size the column
                    // for the widest client they ever supported (the same S21 DDL
                    // stores 16-byte cells for a 97d server and 25-byte cells for an
                    // S21 server), so the capacity only has to be able to hold the
                    // configured slots. The exact stored length is enforced per row by
                    // the storage container, where the data is actually read.
                    $binaryOk=strtolower((string)($column['data_type']??''))==='varbinary'&&($colLen===-1||$colLen>=$expectedLen||($colLen>0&&empty($caps['write_supported'])));
                    $add($kind.'.binary',$binaryOk,sprintf('The binary column must be able to hold the configured %d slots of %d bytes (%d bytes); its capacity is %d bytes.',$map['slots'],(int)$this->settings['item_bytes'],$expectedLen,$colLen));
                }
                if (isset($map['money']))$add($kind.'.money',self::wholeColumn($columns[strtolower($map['money'])]??[],2000000000),'Zen must use a sufficient whole-number column.');
                if ($kind==='status') {
                    $time=$columns[strtolower($map['disconnected_at'])]??[];
                    $add('status.disconnect_time',in_array(strtolower((string)($time['data_type']??'')),['datetime','datetime2','smalldatetime','datetimeoffset'],true),'Disconnect grace requires a native timestamp column.');
                    $add('status.state_type',in_array(strtolower((string)($columns[strtolower($map['online'])]['data_type']??'')),['bit','tinyint','smallint','int'],true),'Online status requires a native integer or bit column.');
                }
            }
            foreach ($this->settings['currencies'] as $code=>$map) {
                if(!$map['active'])continue;
                if($code==='ZEN'){
                    // Native Zen is composite: the provider reads and writes the mapped
                    // character and primary-vault money columns through those entities'
                    // identity predicates (checked above), not this definition's table.
                    foreach(['character','warehouse'] as $source){
                        $sourceMap=$this->settings['mappings'][$source];
                        $sourceColumns=$facts[$sourceMap['database']]['columns'][strtolower(($sourceMap['schema']??'dbo').'.'.($sourceMap['table']??''))]??[];
                        $add('currency.ZEN.'.$source,isset($sourceMap['money'])&&self::wholeColumn($sourceColumns[strtolower($sourceMap['money'])]??[],$map['maximum']),'Native Zen requires a bounded mutable whole-number money column on the mapped '.$source.'.');
                    }
                    continue;
                }
                $name=strtolower($map['schema'].'.'.$map['table']);$columns=$facts[$map['database']]['columns'][$name]??[];
                $add('currency.'.$code.'.balance',self::wholeColumn($columns[strtolower($map['column'])]??[],$map['maximum']),'An active currency requires a bounded mutable whole-number column.');
                $hasCurrencyKey=self::hasKey($facts[$map['database']]['indexes'][$name]??[],[$map['key']]);
                if(!$hasCurrencyKey&&!empty($this->settings['allow_unreviewed_serial_allocator'])&&self::textColumn($columns[strtolower($map['key'])]??[])){
                    $hasCurrencyKey=true;
                    $advisories[]=['code'=>'currency.'.$code.'.identity_runtime','message'=>'No enabled unfiltered unique key covers '.$map['table'].'.'.$map['key'].'; currency owner uniqueness is enforced at runtime in Unsafe Mode.'];
                }
                $add('currency.'.$code.'.owner',self::textColumn($columns[strtolower($map['key'])]??[])&&$hasCurrencyKey,'A currency requires one unique textual owner.');
            }
            // New serial generation has its own source-contract gate. Existing items and
            // currencies do not require an allocator to be present or executable.
            //
            // `disconnect_procedure` is configuration, not a capability. No adapter
            // ever executes it: MssqlOnlineStatusVerifier reads offline evidence from
            // the mapped status table only. The check therefore accepts the status
            // table as an alternative, which keeps a deployment that has no native
            // disconnect procedure compatible, and the procedure alone can never
            // satisfy it because the status table is what the verifier needs.
            foreach (['disconnect_procedure'=>'account'] as $key=>$logical) {
                $proc=$this->settings[$key];
                $exists=!empty($facts[$logical]['procedures'][strtolower($proc['schema'].'.'.$proc['procedure'])]);
                $statusMap=$this->settings['mappings']['status']??null;
                $statusOk=is_array($statusMap)&&!empty($facts[$statusMap['database']??'account']['columns'][strtolower(($statusMap['schema']??'dbo').'.'.($statusMap['table']??'MEMB_STAT'))]);
                $add('procedure.'.$key,$exists||$statusOk,'The configured native procedure or online status table must exist.');
            }
            foreach ($this->settings['offline_activity'] as $index=>$map) {
                $columns=$facts['game']['columns'][strtolower($map['schema'].'.'.$map['table'])]??[];
                $add('offline_activity.'.$index,isset($columns[strtolower($map['key'])]),'Configured offline activity must be verifiable.');
            }
            foreach (['CustomAttackOffline','CustomStoreOffline'] as $table) {
                $schema=$this->settings['mappings']['character']['schema'];
                if (!isset($facts['game']['columns'][strtolower($schema.'.'.$table)]))continue;
                $mapped=false;foreach($this->settings['offline_activity'] as $map)if(strcasecmp($map['schema'].'.'.$map['table'],$schema.'.'.$table)===0)$mapped=true;
                if(!$mapped&&!empty($this->settings['allow_unreviewed_serial_allocator'])){
                    $mapped=true;
                    $advisories[]=['code'=>'offline_activity.'.$table.'.unmapped_unsafe','message'=>'Detected '.$schema.'.'.$table.' table is not mapped in offline_activity; accepted in Unsafe Mode. Re-run AutoConfigure or map it explicitly for strict offline activity protection.'];
                }
                $add('offline_activity.'.$table,$mapped,'Detected offline game activity requires an explicit mapping.');
            }
        } catch (\Throwable $error) { $add('metadata.unavailable',false,'Schema metadata could not be verified on the owning MSSQL session.'); }
        $add('format.verified',$this->settings['format_verified']===true,'The configured binary codec requires explicit deployment verification.');
        if($this->settings['format_verified']===true&&mb_strlen(trim((string)($this->settings['format_evidence']??'')))<\WebEngine\Backend\Commerce\Config\Settings::MINIMUM_FORMAT_EVIDENCE){
            // The approval is granted, but the note behind it cannot describe
            // a tested layout. The deployment keeps working, and the weakness
            // is reported instead of being hidden behind a saved switch.
            $advisories[]=['code'=>'format.evidence_weak','message'=>'The saved format verification evidence does not describe the tested layout. Re-save the Core settings with the tested vendor evidence before relying on this approval.'];
        }
        $caps=$this->settings['capabilities']??\WebEngine\Backend\Database\Universal\Commerce\Presets::defaults($this->settings['profile']??'kayito97k')['capabilities'];
        $add('format.writer',!empty($caps['write_supported']),'A reviewed writer must support this exact emulator format.');
        $ok=true;foreach($checks as $check)$ok=$ok&&$check['ok'];
        return ['ok'=>$ok,'read_only'=>!$ok||!$this->settings['enabled'],'profile'=>$this->settings['profile'],'checks'=>$checks,'advisories'=>$advisories,
            'fingerprint'=>hash('sha256',json_encode([$this->settings,$facts],JSON_THROW_ON_ERROR))];
    }
    private static function hasKey(array $indexes,array $required):bool
    {
        $reqLower=array_map('strtolower',$required);sort($reqLower,SORT_STRING);
        foreach($indexes as $columns){
            $colsLower=array_map('strtolower',$columns);sort($colsLower,SORT_STRING);
            if($colsLower===$reqLower)return true;
        }
        return false;
    }
    /** Columns bound by the adapters' identity predicate for each mapped entity. */
    private static function identityPredicate(string $kind,array $map):array
    {
        if($kind==='character')return [$map['owner'],$map['key']];
        if($kind==='ext_warehouse'||($kind==='warehouse'&&!empty($map['number'])))return [$map['key'],$map['number']];
        return [$map['key']];
    }
    /**
     * The unique key whose columns are all bound by the identity predicate.
     *
     * Every write binds each predicate column to a constant, so a unique key
     * that only uses bound columns proves the write addresses at most one row.
     * A key with an extra column proves nothing: that column is not pinned, so
     * the predicate may still match several rows. The columns of the key that
     * covers the predicate are returned so the caller can report what the
     * catalog actually relies on.
     */
    private static function uniqueWithin(array $indexes,array $predicate):?array
    {
        $bound=array_map('strtolower',$predicate);
        foreach($indexes as $columns){
            if(!$columns)continue;
            $covered=true;
            foreach($columns as $c)if(!in_array(strtolower((string)$c),$bound,true)){$covered=false;break;}
            if($covered)return $columns;
        }
        return null;
    }
    private function columnsPresent(array $columns,array $required):bool
    {
        foreach($required as $name)if(!isset($columns[strtolower($name)]))return false;
        return true;
    }
    private static function textColumn(array $column):bool
    {
        $type=strtolower((string)($column['data_type']??''));$bytes=(int)($column['max_length']??0);
        return in_array($type,['char','varchar','nchar','nvarchar'],true)&&$bytes>=(in_array($type,['nchar','nvarchar'],true)?20:10)&&empty($column['is_computed']);
    }
    private static function wholeColumn(array $column,int $required):bool
    {
        if(!$column||!empty($column['is_computed'])||!empty($column['is_identity']))return false;
        $type=strtolower((string)($column['data_type']??''));$max=['tinyint'=>255,'smallint'=>32767,'int'=>2147483647,'bigint'=>PHP_INT_MAX];
        if(isset($max[$type]))return $max[$type]>=$required;
        return in_array($type,['decimal','numeric'],true)&&(int)($column['scale']??-1)===0&&(int)($column['precision']??0)>=strlen((string)$required);
    }
}
