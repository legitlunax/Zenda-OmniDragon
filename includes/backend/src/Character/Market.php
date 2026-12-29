<?php
declare(strict_types=1);
namespace WebEngine\Backend\Character;

use WebEngine\Backend\Commerce\CreditCurrencies;

/** Listings retain their currency and commission. Purchases own one transaction. */
final class Market
{
    private $db;
    private CreditCurrencies $wallet;
    private ServiceRepository $records;
    private array $config;
    private array $adapter = [];
    private $snapshotFormat;
    private bool $schemaChecked = false;
    public function __construct($db,CreditCurrencies $wallet,array $config,?array $adapter=null,?callable $snapshotFormat=null){$this->db=$db;$this->wallet=$wallet;$this->config=$config;$this->adapter=$adapter??[];$this->records=new ServiceRepository($db,$wallet,$adapter);$this->snapshotFormat=$snapshotFormat;}
    private static function map(string $key,string $fallback):string{return ServiceRepository::mapping($key,$fallback);}
    private static function id(string $name):string{return ServiceRepository::id($name);}
    private function listings():string{return $this->records->table('ZendaWeb_CHARACTER_MARKET_V2');}
    private function transaction(callable $operation)
    {
        return $this->records->transaction(function()use($operation){
            // SQL Server requires these session options for the unique active-listing index.
            $this->db->executeOrFail('SET ANSI_NULLS ON; SET QUOTED_IDENTIFIER ON; SET ANSI_PADDING ON; SET ANSI_WARNINGS ON; SET CONCAT_NULL_YIELDS_NULL ON; SET ARITHABORT ON; SET NUMERIC_ROUNDABORT OFF;');
            return $operation();
        });
    }
    public function enabled():bool{return !empty($this->config['active']);}
    public function config():array{return $this->config;}
    public function installed():bool{$row=$this->db->fetchOneOrFail('SELECT OBJECT_ID(?,?) AS object_id',[$this->listings(),'U']);return !empty($row['object_id']);}
    private function ready():void
    {
        if(!$this->enabled())throw new \DomainException('The character market is disabled.');
        if(!$this->installed())throw new \DomainException('The character market is not installed yet. Contact the administrator.');
        if(!$this->schemaChecked&&isset($this->db->db)&&$this->db->db instanceof \PDO){
            $this->schemaChecked=true;
            $table=$this->listings();
            foreach(['inventory_snapshot'=>'varchar(max) NULL','inventory_sha256'=>'char(64) NULL','snapshot_metadata'=>'varchar(max) NULL'] as $col=>$def){
                $check=$this->db->fetchOneOrFail('SELECT COL_LENGTH(?,?) AS col_len',[$table,$col]);
                if(empty($check['col_len']))$this->db->executeOrFail('ALTER TABLE '.$table.' ADD '.self::id($col).' '.$def);
                elseif($col==='snapshot_metadata'&&(int)$check['col_len']===-2)$this->db->executeOrFail('ALTER TABLE '.$table.' ALTER COLUMN [snapshot_metadata] varchar(max) NULL');
            }
        }
    }
    public function currency():array
    {
        $reference=$this->config['credit_config']??'';
        if($reference===''){
            $matches=[];$legacyTable=$this->wallet->qualifiedTable('MuOnline',(string)($this->config['tabla_moneda']??''));
            foreach($this->wallet->catalog() as $id=>$row)if($row['config_database']==='MuOnline'&&strcasecmp($this->wallet->qualifiedTable('MuOnline',$row['config_table']),$legacyTable)===0&&strcasecmp($row['config_credits_col'],trim((string)($this->config['moneda']??''),'[]'))===0)$matches[]=CreditCurrencies::reference((int)$id);
            if(count($matches)!==1)throw new \DomainException('Select a marketplace currency in AdminCP Character Services.');$reference=$matches[0];
        }
        $currency=$this->wallet->inspect($reference);
        if($currency['owner_type']==='character')throw new \DomainException('The market requires an account currency.');
        return $currency;
    }
    private static function number($value,int $min=1,int $max=2000000000):int
    {
        if(!is_scalar($value)||!preg_match('/^[0-9]+$/D',(string)$value)||(float)$value<$min||(float)$value>$max)throw new \DomainException('Enter a valid price or listing reference.');return (int)$value;
    }
    private function inventoryHex(string $name,string $owner):string
    {
        $row=$this->db->fetchOneOrFail('SELECT CONVERT(varchar(max),'.self::id(self::map('_CLMN_CHR_INV_','Inventory')).',2) AS inventory_hex FROM '.$this->records->table(self::map('_TBL_CHR_','Character')).' WITH (UPDLOCK,HOLDLOCK) WHERE '.self::id(self::map('_CLMN_CHR_NAME_','Name')).'=? AND '.self::id(self::map('_CLMN_CHR_ACCID_','AccountID')).'=?',[$name,$owner]);
        return InventorySnapshot::normalizeHex($row['inventory_hex']??null);
    }
    private function snapshotMetadata(array $character):string
    {
        $stats=[];
        foreach(['Class'=>['_CLMN_CHR_CLASS_','Class'],'cLevel'=>['_CLMN_CHR_LVL_','cLevel'],'ResetCount'=>['_CLMN_CHR_RSTS_','ResetCount'],'MasterResetCount'=>['_CLMN_CHR_GRSTS_','MasterResetCount'],'Strength'=>['_CLMN_CHR_STAT_STR_','Strength'],'Dexterity'=>['_CLMN_CHR_STAT_AGI_','Dexterity'],'Vitality'=>['_CLMN_CHR_STAT_VIT_','Vitality'],'Energy'=>['_CLMN_CHR_STAT_ENE_','Energy'],'Leadership'=>['_CLMN_CHR_STAT_CMD_','Leadership']] as $alias=>$map)$stats[$alias]=(int)($character[self::map($map[0],$map[1])]??0);
        $metadata=$this->snapshotFormat?($this->snapshotFormat)():Armory::runtimeMetadata($this->adapter);$metadata['stats']=$stats;
        return json_encode($metadata,JSON_THROW_ON_ERROR);
    }
    public function inspection($id):array
    {
        $this->ready();$id=self::number($id);
        $row=$this->db->fetchOneOrFail('SELECT * FROM '.$this->listings().' WHERE id=? AND state=?',[$id,'listed']);
        if(!$row)throw new \DomainException('This listing is no longer available.');
        if(isset($row['snapshot_metadata'])&&is_string($row['snapshot_metadata']))$row['snapshot_metadata']=str_replace("\0",'',$row['snapshot_metadata']);
        InventorySnapshot::assertMatches($row,(string)($row['inventory_snapshot']??''));
        return $row;
    }
    public function telemetry():array
    {
        $this->ready();
        return ['active'=>$this->db->fetchOneOrFail('SELECT COUNT(*) AS total FROM '.$this->listings().' WHERE state=?',['listed'])['total']??0,
            'volume'=>$this->db->fetchAllOrFail('SELECT credit_reference,currency_title,SUM(CAST(price AS bigint)) AS total FROM '.$this->listings().' WHERE state=? AND completed_at>=DATEADD(hour,-24,SYSUTCDATETIME()) GROUP BY credit_reference,currency_title',['sold'])];
    }
    public function browse(string $account,string $query='',int $page=1,array $filters=[]):array
    {
        $this->ready();if(strlen($query)>10||!preg_match('/^[A-Za-z0-9_]*$/D',$query))throw new \DomainException('Search using up to ten letters, numbers or underscores.');
        $page=max(1,min(10000,$page));$skip=($page-1)*12;
        $name=self::id(self::map('_CLMN_CHR_NAME_','Name'));$owner=self::id(self::map('_CLMN_CHR_ACCID_','AccountID'));
        // The website and game databases can carry different default collations.
        // Comparing their columns directly raises SQL Server error 468, so both
        // sides of the join are pinned to this connection's collation.
        $cross=' COLLATE DATABASE_DEFAULT';
        $fields=[];foreach(['Class'=>['_CLMN_CHR_CLASS_','Class'],'cLevel'=>['_CLMN_CHR_LVL_','cLevel'],'ResetCount'=>['_CLMN_CHR_RSTS_','ResetCount'],'MasterResetCount'=>['_CLMN_CHR_GRSTS_','MasterResetCount'],'Strength'=>['_CLMN_CHR_STAT_STR_','Strength'],'Dexterity'=>['_CLMN_CHR_STAT_AGI_','Dexterity'],'Vitality'=>['_CLMN_CHR_STAT_VIT_','Vitality'],'Energy'=>['_CLMN_CHR_STAT_ENE_','Energy'],'Leadership'=>['_CLMN_CHR_STAT_CMD_','Leadership'],'Money'=>['_CLMN_CHR_ZEN_','Money']] as $alias=>$map)$fields[]=($alias==='Leadership'&&!$this->records->supports('leadership')?'0':'c.'.self::id(self::map($map[0],$map[1]))).' AS '.self::id($alias);
        // Legacy ODBC can describe subquery parameters as text. Cast bound strings;
        // pagination uses integers bounded above, as in the player directory.
        $where='';$args=['listed',str_replace('_','!_',$query).'%'];
        if(isset($filters['class'])&&$filters['class']!==''){
            $class=self::number($filters['class'],0,255);
            // Validated bounded integers are literals, like pagination. Legacy PDO_ODBC
            // binds numeric parameters as binary/text even inside CAST expressions.
            $where.=' AND (c.'.self::id(self::map('_CLMN_CHR_CLASS_','Class')).' & 240)='.$class;
        }
        foreach(['min_resets'=>'>=','max_resets'=>'<='] as $key=>$operator)if(isset($filters[$key])&&$filters[$key]!==''){
            $where.=' AND c.'.self::id(self::map('_CLMN_CHR_RSTS_','ResetCount')).$operator.self::number($filters[$key],0);
        }
        if(!empty($filters['currency'])){
            if(!is_string($filters['currency'])||strlen($filters['currency'])>32)throw new \DomainException('Invalid currency filter.');
            $where.=' AND m.credit_reference=CAST(? AS varchar(32))';$args[]=$filters['currency'];
        }
        $sort=$filters['sort']??'newest';
        if(!is_string($sort)||!in_array($sort,['newest','price','resets'],true))throw new \DomainException('Invalid sort order.');
        $order=['newest'=>'m.id DESC','price'=>'m.price ASC,m.id DESC','resets'=>'c.'.self::id(self::map('_CLMN_CHR_RSTS_','ResetCount')).' DESC,m.id DESC'][$sort];
        $rows=$this->db->fetchAllOrFail('SELECT * FROM (SELECT m.*,'.implode(',',$fields).',ROW_NUMBER() OVER(ORDER BY '.$order.') AS row_number FROM '.$this->listings().' m JOIN '.$this->records->table(self::map('_TBL_CHR_','Character')).' c ON c.'.$name.$cross.'=m.character_name'.$cross.' AND c.'.$owner.$cross.'=m.seller'.$cross.' WHERE m.state=CAST(? AS varchar(12)) AND m.character_name LIKE CAST(? AS varchar(21)) ESCAPE \'!\''.$where.') listings WHERE row_number>'.$skip.' AND row_number<='.($skip+13).' ORDER BY row_number',$args);
        foreach($rows as &$r)if(isset($r['snapshot_metadata'])&&is_string($r['snapshot_metadata']))$r['snapshot_metadata']=str_replace("\0",'',$r['snapshot_metadata']);unset($r);
        $more=count($rows)>12;if($more)array_pop($rows);return ['rows'=>$rows,'page'=>$page,'has_more'=>$more,'query'=>$query];
    }
    public function owned(string $account):array
    {
        $this->ready();return $this->db->fetchAllOrFail('SELECT TOP 100 * FROM '.$this->listings().' WHERE seller=? ORDER BY id DESC',[$account]);
    }
    public function purchases(string $account):array
    {
        $this->ready();return $this->db->fetchAllOrFail('SELECT TOP 20 * FROM '.$this->listings().' WHERE buyer=? AND state=? ORDER BY id DESC',[$account,'sold']);
    }
    public function selected(string $account,string $name):?array
    {
        $this->ready();$rows=$this->db->fetchAllOrFail('SELECT TOP 2 * FROM '.$this->listings().' WHERE seller=? AND character_name=? AND state=?',[$account,$name,'listed']);
        if(count($rows)>1)throw new \DomainException('This character has ambiguous listings. Contact support.');return $rows[0]??null;
    }
    private function notGuildMember(string $name):void
    {
        $table=self::map('_TBL_GUILDMEMB_','GuildMember');$column=self::map('_CLMN_GUILDMEMB_CHAR_','Name');
        if(!isset($this->records->columns($table)[$column]))throw new \DomainException('Guild membership cannot be verified.');
        if($this->db->fetchOneOrFail('SELECT TOP 1 '.self::id($column).' FROM '.$this->records->table($table).' WITH (UPDLOCK,HOLDLOCK) WHERE '.self::id($column).'=?',[$name]))throw new \DomainException('Leave your guild before listing or transferring this character.');
    }
    private function accountSlots(string $account):array
    {
        $table=self::map('_TBL_AC_','AccountCharacter');$columns=$this->records->columns($table);$slots=[];
        $selected=self::selectedColumn($columns);
        foreach($columns as $column=>$metadata)if(preg_match('/^GameID([1-9][0-9]{0,2})$/Di',$column,$match)){
            $number=(int)$match[1];
            if(isset($slots[$number]))throw new \DomainException('Character slot mappings are ambiguous.');
            if(!in_array(strtolower((string)($metadata['DATA_TYPE']??'')),['char','varchar','nchar','nvarchar'],true))throw new \DomainException('Character slots require text columns.');
            $slots[$number]=$column;
        }
        foreach(get_defined_constants() as $key=>$mapped){
            if(!preg_match('/^_CLMN_AC_GAMEID_([1-9][0-9]{0,2})_$/D',$key,$match))continue;
            $number=(int)$match[1];$mapped=(string)$mapped;
            if(!isset($columns[$mapped]))throw new \DomainException('A mapped character slot is unavailable.');
            if(!in_array(strtolower((string)($columns[$mapped]['DATA_TYPE']??'')),['char','varchar','nchar','nvarchar'],true))throw new \DomainException('Character slots require text columns.');
            $slots[$number]=$mapped;
        }
        if(count(array_unique(array_values($slots)))!==count($slots))throw new \DomainException('Character slot mappings are ambiguous.');
        foreach($slots as $column)if(strcasecmp($column,$selected)===0)throw new \DomainException('Character slots overlap the selected character.');
        if(!$slots)throw new \DomainException('Character slots are not mapped for this server.');ksort($slots,SORT_NUMERIC);
        $rows=$this->db->fetchAllOrFail('SELECT TOP 2 * FROM '.$this->records->table($table).' WITH (UPDLOCK,HOLDLOCK) WHERE '.self::id(self::map('_CLMN_AC_ID_','Id')).'=?',[$account]);
        if(count($rows)!==1)throw new \DomainException('Log into the game once to initialize your character slots.');
        return [$table,$columns,$slots,$rows[0]];
    }
    private static function selectedColumn(array $columns):string
    {
        $mapped=self::map('_CLMN_GAMEIDC_','GameIDC');$found=null;
        foreach($columns as $column=>$metadata)if(strcasecmp($column,$mapped)===0){
            if($found!==null)throw new \DomainException('The selected character mapping is ambiguous.');$found=$column;
        }
        if($found===null)throw new \DomainException('The selected character column is unavailable.');return $found;
    }
    private function stableIndex(array $character):?string
    {
        $column=self::map('_CLMN_CHR_CHARIDX_','CharacterIndex');
        if(!defined('_CLMN_CHR_CHARIDX_')&&!isset($this->records->columns(self::map('_TBL_CHR_','Character'))[$column]))return null;
        return self::nativeIndex($character[$column]??null,'The character index is unavailable.');
    }
    private static function nativeIndex($index,string $message):string
    {
        if(!is_scalar($index)||!preg_match('/^[1-9][0-9]{0,18}$/D',(string)$index)||(strlen((string)$index)===19&&strcmp((string)$index,'9223372036854775807')>0))throw new \DomainException($message);
        return (string)$index;
    }
    private static function slotIndex(int $number):string{return self::map('_CLMN_AC_CHARIDX_'.$number.'_','CharacterIndex_'.$number);}
    private static function emptySlot(array $columns,string $column)
    {
        return strtoupper((string)($columns[$column]['IS_NULLABLE']??''))==='YES'?null:'';
    }
    private static function emptyIndex($value):bool{return in_array($value,[null,0,'0','',-1,'-1'],true);}
    private static function emptyIndexValue(array $columns,string $column):int
    {
        $default=(string)($columns[$column]['COLUMN_DEFAULT']??'');
        return preg_match('/^\s*\(*\s*(-1|0)\s*\)*\s*$/D',$default,$match)?(int)$match[1]:0;
    }
    private function sellerSlot(array $slots,array $row,array $columns,string $name,?string $index):int
    {
        $found=null;
        foreach($slots as $number=>$column)if(strcasecmp(trim((string)$row[$column]),$name)===0){if($found!==null)throw new \DomainException('Seller character slots are ambiguous.');$found=$number;}
        if($found===null)throw new \DomainException('The seller character slot is missing.');
        $column=self::slotIndex($found);
        if($index===null&&isset($columns[$column]))throw new \DomainException('The character index mapping is required for this server.');
        if($index!==null&&(!isset($columns[$column])||(string)$row[$column]!==$index))throw new \DomainException('Character-index slot mapping does not match the listing.');
        return $found;
    }
    public function listCharacter(string $account,string $name,$rawPrice,string $request):int
    {
        $this->ready();$price=self::number($rawPrice,max(1,(int)($this->config['precio_min']??1)));
        if(!preg_match('/^[a-f0-9]{48}$/D',$request))throw new \DomainException('Invalid request. Reload the page.');
        $currency=$this->currency();if($price>$currency['maximum'])throw new \DomainException('The price exceeds the currency balance limit.');
        $commission=!empty($this->config['comission'])?self::number($this->config['comission_porc']??0,0,100):0;
        // Integer rounding: seller receives price minus the truncated commission.
        $net=$price-(int)floor($price*$commission/100);
        return $this->transaction(function()use($account,$name,$price,$currency,$commission,$net,$request):int{
            $this->records->offline($account);$character=$this->records->character($name,$account);$index=$this->stableIndex($character);
            if((int)$character[self::map('_CLMN_CHR_BLOCK_','CtlCode')]!==0)throw new \DomainException('This character is blocked or already listed.');
            foreach(['precio_level'=>['_CLMN_CHR_LVL_','cLevel'],'precio_reset'=>['_CLMN_CHR_RSTS_','ResetCount'],'precio_mreset'=>['_CLMN_CHR_GRSTS_','MasterResetCount']] as $key=>$map)if((int)($character[self::map($map[0],$map[1])]??0)<(int)($this->config[$key]??0))throw new \DomainException('This character does not meet the market level or reset requirements.');
            $this->notGuildMember($name);
            [$unused,$slotColumns,$slots,$slotRow]=$this->accountSlots($account);$this->sellerSlot($slots,$slotRow,$slotColumns,$name,$index);
            if($this->db->fetchOneOrFail('SELECT id FROM '.$this->listings().' WITH (UPDLOCK,HOLDLOCK) WHERE (character_name=? AND state=?) OR request_id=?',[$name,'listed',$request]))throw new \DomainException('This listing was already submitted.');
            $inventory=$this->inventoryHex($name,$account);$metadata=$this->snapshotMetadata($character);
            // Reject unknown layouts before accepting a sale, not only when rendering it.
            $snapshot=json_decode($metadata,true,32,JSON_THROW_ON_ERROR);
            Armory::validateSnapshot($inventory,$snapshot);
            $this->db->executeOrFail('INSERT INTO '.$this->listings().' (request_id,character_name,character_index,seller,price,credit_reference,currency_title,commission_percent,seller_amount,inventory_snapshot,inventory_sha256,snapshot_metadata) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',[$request,$name,$index,$account,$price,$currency['reference'],$currency['title'],$commission,$net,$inventory,InventorySnapshot::digest($inventory),$metadata]);
            $this->records->updateCharacter($name,$account,[self::map('_CLMN_CHR_BLOCK_','CtlCode')=>1]);
            $check=$this->records->character($name,$account);$listing=$this->db->fetchOneOrFail('SELECT * FROM '.$this->listings().' WHERE request_id=?',[$request]);
            if(!$listing||(int)$check[self::map('_CLMN_CHR_BLOCK_','CtlCode')]!==1)throw new \RuntimeException('The character listing was not saved.');
            if(isset($listing['snapshot_metadata'])&&is_string($listing['snapshot_metadata']))$listing['snapshot_metadata']=str_replace("\0",'',$listing['snapshot_metadata']);
            InventorySnapshot::assertMatches($listing,$inventory);
            $listingMeta=isset($listing['snapshot_metadata'])?trim((string)$listing['snapshot_metadata']):null;$expectedMeta=trim((string)$metadata);
            if($listingMeta!==$expectedMeta&&json_decode((string)$listingMeta,true)!==json_decode($expectedMeta,true))throw new \RuntimeException('The listing metadata was not saved.');
            return (int)$listing['id'];
        });
    }
    private function lockedListing(int $id):array
    {
        $row=$this->db->fetchOneOrFail('SELECT * FROM '.$this->listings().' WITH (UPDLOCK,HOLDLOCK) WHERE id=?',[$id]);
        if(!$row||$row['state']!=='listed')throw new \DomainException('This listing is no longer available.');
        if(isset($row['snapshot_metadata'])&&is_string($row['snapshot_metadata']))$row['snapshot_metadata']=str_replace("\0",'',$row['snapshot_metadata']);
        return $row;
    }
    public function cancel(string $account,$rawId):void
    {
        $this->ready();$id=self::number($rawId,1,2147483647);
        $this->transaction(function()use($account,$id){
            $listing=$this->lockedListing($id);
            if(strcasecmp($listing['seller'],$account)!==0)throw new \DomainException('This listing does not belong to your account.');
            $this->records->offline($account);$character=$this->records->character($listing['character_name'],$account);
            if($this->stableIndex($character)!==$listing['character_index']||(int)$character[self::map('_CLMN_CHR_BLOCK_','CtlCode')]!==1)throw new \DomainException('This listing requires administrator review.');
            $this->records->updateCharacter($listing['character_name'],$account,[self::map('_CLMN_CHR_BLOCK_','CtlCode')=>0]);
            $this->db->executeOrFail('UPDATE '.$this->listings().' SET state=?,completed_at=SYSUTCDATETIME() WHERE id=? AND state=?',['cancelled',$id,'listed']);
            $this->verifyCompletion($id,'cancelled',$listing['character_name'],$account);
        });
    }
    public function buy(string $buyer,$rawId,bool $confirmed):string
    {
        $this->ready();$id=self::number($rawId,1,2147483647);
        if(!$confirmed)throw new \DomainException('Confirm the purchase before continuing.');
        return $this->transaction(function()use($buyer,$id):string{
            $listing=$this->lockedListing($id);$seller=(string)$listing['seller'];$name=(string)$listing['character_name'];
            if(strcasecmp($seller,$buyer)===0)throw new \DomainException('You cannot buy your own character.');
            $accounts=[$seller,$buyer];sort($accounts,SORT_STRING);foreach($accounts as $account)$this->records->offline($account);
            $character=$this->records->character($name,$seller);
            if($this->stableIndex($character)!==$listing['character_index']||(int)$character[self::map('_CLMN_CHR_BLOCK_','CtlCode')]!==1)throw new \DomainException('The listed character has changed. Contact support.');
            InventorySnapshot::assertMatches($listing,$this->inventoryHex($name,$seller));
            $saved=json_decode((string)($listing['snapshot_metadata']??''),true,32,JSON_THROW_ON_ERROR);
            $current=json_decode($this->snapshotMetadata($character),true,32,JSON_THROW_ON_ERROR);
            if(!is_array($saved)||($saved['stats']??null)!==$current['stats'])throw new \DomainException('The listed character stats have changed. Purchase blocked; contact support.');
            $this->notGuildMember($name);
            [$sellerTable,$sellerColumns,$sellerSlots,$sellerRow]=$this->accountSlots($seller);
            [$buyerTable,$buyerColumns,$buyerSlots,$buyerRow]=$this->accountSlots($buyer);
            $index=$listing['character_index'];
            $source=$this->sellerSlot($sellerSlots,$sellerRow,$sellerColumns,$name,$index);$destination=null;
            foreach($buyerSlots as $number=>$column){
                if(strcasecmp(trim((string)$buyerRow[$column]),$name)===0)throw new \DomainException('The buyer already has a slot with this character name.');
                $indexColumn=self::slotIndex($number);
                $empty=trim((string)$buyerRow[$column])===''&&(!isset($buyerColumns[$indexColumn])||self::emptyIndex($buyerRow[$indexColumn]));
                if($destination===null&&$empty)$destination=$number;
            }
            if($destination===null)throw new \DomainException('Your account has no empty character slots.');
            $sourceIndex=self::slotIndex($source);$destinationIndex=self::slotIndex($destination);
            if($index!==null&&(!isset($sellerColumns[$sourceIndex],$buyerColumns[$destinationIndex])||(string)$sellerRow[$sourceIndex]!==$index))throw new \DomainException('Character-index slot mapping does not match the listing.');
            // Price, currency and commission come exclusively from the locked listing.
            $currency=$this->wallet->inspect($listing['credit_reference']);if($currency['owner_type']==='character')throw new \DomainException('This listing has an unsupported currency.');
            $price=self::number($listing['price']);$net=self::number($listing['seller_amount'],0);
            $commission=self::number($listing['commission_percent'],0,100);
            if($net!==$price-(int)floor($price*$commission/100))throw new \DomainException('This listing has an invalid commission. Contact support.');
            $this->wallet->adjust($listing['credit_reference'],$buyer,-$price,'character-market');
            if($net>0)$this->wallet->adjust($listing['credit_reference'],$seller,$net,'character-market');
            $sellerValues=[$sellerSlots[$source]=>self::emptySlot($sellerColumns,$sellerSlots[$source])];$buyerValues=[$buyerSlots[$destination]=>$name];
            if($index!==null){$sellerValues[$sourceIndex]=self::emptyIndexValue($sellerColumns,$sourceIndex);$buyerValues[$destinationIndex]=$index;}
            $selected=self::selectedColumn($sellerColumns);if(strcasecmp(trim((string)$sellerRow[$selected]),$name)===0)$sellerValues[$selected]=self::emptySlot($sellerColumns,$selected);
            $this->updateSlots($sellerTable,$seller,$sellerValues);$this->updateSlots($buyerTable,$buyer,$buyerValues);
            $changes=[self::map('_CLMN_CHR_ACCID_','AccountID')=>$buyer,self::map('_CLMN_CHR_BLOCK_','CtlCode')=>0];
            $accountIndexColumn=self::map('_CLMN_CHR_ACCIDX_','AccountIndex');
            if(isset($this->records->columns(self::map('_TBL_CHR_','Character'))[$accountIndexColumn])){
                $changes[$accountIndexColumn]=self::nativeIndex($buyerRow[self::map('_CLMN_AC_ACCIDX_','AccountIndex')]??null,'The buyer account index is unavailable.');
            }
            if(isset($this->records->columns(self::map('_TBL_CHR_','Character'))['PrecioPJ']))$changes['PrecioPJ']=0;
            $this->records->transferMasterOwner($name,$seller,$buyer,$index);
            $this->records->updateCharacter($name,$seller,$changes);
            $this->db->executeOrFail('UPDATE '.$this->listings().' SET state=?,buyer=?,completed_at=SYSUTCDATETIME() WHERE id=? AND state=?',['sold',$buyer,$id,'listed']);
            $this->verifyCompletion($id,'sold',$name,$buyer);
            $transferred=$this->records->character($name,$buyer);
            if($this->stableIndex($transferred)!==$index||(isset($changes[$accountIndexColumn])&&(string)$transferred[$accountIndexColumn]!==$changes[$accountIndexColumn]))throw new \RuntimeException('The character indexes were not transferred.');
            [$unused,$unusedColumns,$unusedSlots,$newSeller]=$this->accountSlots($seller);[$unused,$unusedColumns,$unusedSlots,$newBuyer]=$this->accountSlots($buyer);
            if(trim((string)$newSeller[$sellerSlots[$source]])!==''||trim((string)$newBuyer[$buyerSlots[$destination]])!==$name||($index!==null&&((string)$newBuyer[$destinationIndex]!==$index||(string)$newSeller[$sourceIndex]!== (string)$sellerValues[$sourceIndex])))throw new \RuntimeException('The character slots were not transferred.');
            return $name;
        });
    }
    private function updateSlots(string $table,string $account,array $values):void
    {
        $sets=[];$args=[];foreach($values as $column=>$value){$sets[]=self::id($column).'=?';$args[]=$value;}$args[]=$account;
        $this->db->executeOrFail('UPDATE '.$this->records->table($table).' SET '.implode(',',$sets).' WHERE '.self::id(self::map('_CLMN_AC_ID_','Id')).'=?',$args);
    }
    private function verifyCompletion(int $id,string $state,string $name,string $owner):void
    {
        $listing=$this->db->fetchOneOrFail('SELECT state FROM '.$this->listings().' WHERE id=?',[$id]);$character=$this->records->character($name,$owner);
        if(!$listing||$listing['state']!==$state||(int)$character[self::map('_CLMN_CHR_BLOCK_','CtlCode')]!==0)throw new \RuntimeException('The market operation was not saved.');
    }
}
