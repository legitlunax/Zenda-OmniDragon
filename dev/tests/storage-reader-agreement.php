<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;

/**
 * The player and the administrator read the same vault.
 *
 * The player warehouse page reads a container through the commerce container,
 * and the OmniDragon Editor reads the same container through the SDK storage
 * engine. They are two readers on purpose - the player's reader applies the
 * extension entitlement and the vault lock, the administrator's reader shows
 * the physical container - but they must never disagree about the bytes, the
 * cells or the items.
 *
 * This fixture proves that agreement on one table set: the same contract, the
 * same row, the same bytes, the same cell layout, the same codec and the same
 * item in every occupied cell. It is synthetic only: no database, no HTTP, no
 * activation and no installed configuration.
 */
$root=dirname(__DIR__,2);
// The fixture loads the SDK on its own terms and refuses the legacy package,
// so the agreement it proves cannot lean on a historical class.
$backendLegacyMap=require $root.'/includes/backend/legacy-map.php';
spl_autoload_register(static function(string $class)use($root,$backendLegacyMap):void{
    if(strpos($class,'ZendaMod\\CommerceCore\\')===0)throw new LogicException('Legacy execution dependency refused: '.$class);
    $prefix='WebEngine\\Backend\\';
    if(strpos($class,$prefix)===0){
        $relative=substr($class,strlen($prefix));
        if(!preg_match('/^[A-Za-z0-9_\\\\]+$/D',$relative))return;
        $file=$root.'/includes/backend/src/'.str_replace('\\','/',$relative).'.php';
        if(is_file($file))require_once $file;
        return;
    }
    $key=strtolower($class);
    if(!isset($backendLegacyMap[$key]))return;
    $file=$root.'/includes/classes/'.$backendLegacyMap[$key];
    if(is_file($file))require_once $file;
});
require $root.'/dev/tests/Support/DraftAuthority.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Database\Universal\ItemCodecFramework;
use WebEngine\Backend\Database\Universal\UniversalDataAccess;
use WebEngine\Backend\Database\Universal\UniversalStorageEngine;
use WebEngine\Backend\Commerce\ItemCommerceRuntime;

$checks=0;
function agreementCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}

$legacyRefused=false;
try { class_exists('ZendaMod\\CommerceCore\\Api\\InventoryGateway'); }
catch (LogicException $refusal) { $legacyRefused=true; }
agreementCheck($legacyRefused,'The fixture refuses the legacy package, so the agreement cannot lean on it.');

// ---------------------------------------------------------------------------
// The vault: 120 sixteen byte cells, two of them occupied.
// ---------------------------------------------------------------------------
$framework=new ItemCodecFramework();
$slots=120;
$itemBytes=16;
$sword=$framework->encodeItem(['group'=>12,'index'=>0,'level'=>8,'durability'=>100,'serial'=>'12345',
    'skill'=>false,'luck'=>false,'additional'=>0,'excellent'=>2,'ancient'=>3,'harmony'=>1,
    'option380'=>false,'sockets'=>[]],'muemu-16');
$shield=$framework->encodeItem(['group'=>12,'index'=>6,'level'=>11,'durability'=>80,'serial'=>'54321',
    'skill'=>false,'luck'=>true,'additional'=>0,'excellent'=>1,'ancient'=>0,'harmony'=>0,
    'option380'=>false,'sockets'=>[]],'muemu-16');
agreementCheck(strlen($sword)===16&&strlen($shield)===16,'The codec produces one cell per item.');

$blob=str_repeat("\xFF",$slots*$itemBytes);
$blob=substr_replace($blob,$sword,5*$itemBytes,$itemBytes);
$blob=substr_replace($blob,$shield,40*$itemBytes,$itemBytes);
$hex=strtoupper(bin2hex($blob));

// ---------------------------------------------------------------------------
// The commerce reader: the container the player warehouse page reads.
// ---------------------------------------------------------------------------
$commerceConnection=new class($hex,$slots*$itemBytes) implements \WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface {
    public array $reads=[];
    public function __construct(private string $hex,private int $bytes){}
    public function driver():string{return 'pdo_sqlsrv';}
    public function inTransaction():bool{return false;}
    public function transaction(callable $operation){return $operation($this);}
    public function execute(string $sql,array $params=[]):int{throw new LogicException('No write is authorized by this fixture.');}
    public function fetchOne(string $sql,array $params=[]):?array{$rows=$this->fetchAll($sql,$params);return $rows[0]??null;}
    public function fetchAll(string $sql,array $params=[]):array{
        $this->reads[]=$sql;
        if(strpos($sql,'AS binary_hex')===false)return [];
        return [['binary_hex'=>$this->hex,'binary_length'=>$this->bytes,'money'=>1234,'vault_password'=>0]];
    }
};

$directory=sys_get_temp_dir().'/sdk-reader-agreement-'.bin2hex(random_bytes(8));
mkdir($directory,0700);
try {
    $configuration=new Repository($directory);
    $configuration->save('webengine',['SQL_DB_NAME'=>'SyntheticGame','SQL_USE_2_DB'=>false,
        'SQL_DB_HOST'=>'fixture.invalid','SQL_DB_PORT'=>'1433','SQL_DB_USER'=>'fixture',
        'SQL_DB_PASS'=>'fixture','SQL_PDO_DRIVER'=>'sqlsrv']);
    CommerceCoreDraftAuthority::activate($configuration);

    $runtime=new ItemCommerceRuntime($configuration,static function()use($commerceConnection){return $commerceConnection;},$root,'dbo',null,[],static function(\WebEngine\Backend\Commerce\Api\CommerceCoreAPI $api):void{});
    $adapter=$runtime->adapter();
    $commerceRead=$adapter->storage('warehouse')->read('Tester');
    agreementCheck($commerceRead['binary']===$blob,'The commerce reader returns the bytes of the row.');
    agreementCheck($commerceRead['locked']===false,'The commerce reader reports the vault lock of the row.');

    $commerceLayout=$adapter->storage('warehouse')->layout();
    agreementCheck($commerceLayout['slots']===$slots&&$commerceLayout['item_bytes']===$itemBytes,
        'The commerce reader addresses the cell layout the contract declares.');
    agreementCheck($commerceLayout['width']===8&&$commerceLayout['height']===15&&$commerceLayout['offset']===0,
        'The commerce reader addresses the grid the contract declares.');

    // The commerce side decodes with its own codec instance.
    $commerceCodec=$runtime->codec();
    $commerceCells=[];
    for($slot=0;$slot<$slots;++$slot){
        $decoded=$commerceCodec->decode(substr($commerceRead['binary'],$slot*$itemBytes,$itemBytes));
        if($decoded!==null)$commerceCells[$slot]=$decoded;
    }
    agreementCheck(array_keys($commerceCells)===[5,40],'The commerce reader finds exactly the occupied cells.');

    // ---------------------------------------------------------------------------
    // The SDK reader: the container the OmniDragon Editor reads.
    // ---------------------------------------------------------------------------
    $mapping=[
        'adapter_family'=>'muemu',
        'domains'=>[
            'warehouse'=>[
                'connection'=>'MuOnline','table'=>'Vaults','status'=>'matched',
                'columns'=>[
                    'account_id'=>['column'=>'AccountID','status'=>'matched'],
                    'items'=>['column'=>'Items','status'=>'matched','max_length'=>$slots*$itemBytes],
                    'money'=>['column'=>'Money','status'=>'matched'],
                    'password'=>['column'=>'pw','status'=>'matched'],
                ],
            ],
        ],
    ];
    $registry=new CapabilityRegistry([
        'item_format'=>['item_bytes'=>$itemBytes,'codec'=>'muemu-16','codec_family'=>'extended_16byte','status'=>'verified'],
        'storage_readiness'=>[
            'warehouse'=>['table'=>'Vaults','binary_column'=>'Items','item_bytes'=>$itemBytes,
                'column_bytes'=>$slots*$itemBytes,'slots'=>$slots,'normal_slots'=>$slots,'width'=>8,'height'=>15,
                'read_ready'=>true,'write_ready'=>true,'status'=>'verified'],
        ],
    ]);

    $gameConnection=new class($hex) extends \dB {
        public array $reads=[];
        public function __construct(private string $hex){$this->dead=false;$this->ok=true;}
        public function fetchAllOrFail($sql,array $params=array()){return $this->fetchAllOrFailRows($sql,$params);}
        public function fetchAllOrFailRows($sql,array $params=array()):array{
            $this->reads[]=$sql;
            if(strpos($sql,'AS [hex_blob]')===false)return [];
            return [['id_val'=>'Tester','account_id'=>'Tester','hex_blob'=>$this->hex,'money'=>1234,'vault_pw'=>0]];
        }
        public function fetchOneOrFail($sql,array $params=array()){$rows=$this->fetchAllOrFailRows($sql,$params);return $rows[0]??null;}
        public function query($sql,$params=[]){throw new LogicException('No write is authorized by this fixture.');}
        public function query_fetch($sql,$params=[]){return [];}
        public function query_fetch_single($sql,$params=[]){return null;}
        public function prepare($sql){throw new LogicException('No write is authorized by this fixture.');}
        public function exec($sql){throw new LogicException('No write is authorized by this fixture.');}
    };

    $connections=new ConnectionProvider($configuration,false,static function(string $logical,array $settings)use($gameConnection){return $gameConnection;});
    $dataAccess=new UniversalDataAccess($connections,$mapping,$registry);
    $engine=new UniversalStorageEngine($connections,$dataAccess,$framework);
    $sdkRead=$engine->getAccountWarehouse('Tester');

    agreementCheck($sdkRead!==null,'The SDK reader finds the warehouse row.');
    agreementCheck($sdkRead['items_hex']===$hex,'The SDK reader returns the same bytes as the commerce reader.');

    $sdkGeometry=$sdkRead['geometry'];
    agreementCheck((int)$sdkGeometry['slots']===$slots&&(int)$sdkGeometry['width']===8&&(int)$sdkGeometry['height']===15&&(int)$sdkGeometry['offset']===0,
        'The SDK reader measures the same grid the commerce reader declares.');
    agreementCheck((int)$sdkGeometry['item_bytes']===$itemBytes,'Both readers use the same cell width.');

    $sdkCells=[];
    foreach($sdkRead['items'] as $slot=>$item)$sdkCells[(int)$slot]=$item;
    agreementCheck(array_keys($sdkCells)===[5,40],'The SDK reader finds exactly the occupied cells.');
    agreementCheck(array_keys($sdkCells)===array_keys($commerceCells),'Both readers report the same occupied cells.');

    foreach($commerceCells as $slot=>$item){
        $other=$sdkCells[$slot]??null;
        agreementCheck($other!==null,'The SDK reader sees the item the commerce reader found at slot '.$slot.'.');
        agreementCheck((int)$other['group']===(int)$item['group']&&(int)$other['index']===(int)$item['index'],
            'Both readers decode the same item at slot '.$slot.'.');
        agreementCheck((int)$other['level']===(int)$item['level']&&(string)$other['serial']===(string)$item['serial'],
            'Both readers decode the same level and serial at slot '.$slot.'.');
        agreementCheck(strtoupper(bin2hex((string)$item['raw']))===strtoupper((string)$other['raw_hex']),
            'Both readers hold the same bytes for the item at slot '.$slot.'.');
    }

    // The readers address the same table set: one contract, one column.
    $commerceSql=implode("\n",$commerceConnection->reads);
    $sdkSql=implode("\n",$gameConnection->reads);
    agreementCheck(strpos($commerceSql,'[Vaults]')!==false,'The commerce reader addresses the contracted vault table.');
    agreementCheck(strpos($sdkSql,'[Vaults]')!==false,'The SDK reader addresses the contracted vault table.');
    agreementCheck(strpos($commerceSql,'[Items]')!==false,'The commerce reader addresses the contracted items column.');
    agreementCheck(strpos($sdkSql,'[Items]')!==false,'The SDK reader addresses the contracted items column.');

    echo 'PASS: '.$checks.' storage reader agreement checks. One contract, one table set, two readers; synthetic only.'.PHP_EOL;
} finally {
    foreach(scandir($directory) as $entry){if($entry!=='.'&&$entry!=='..')unlink($directory.'/'.$entry);}
    rmdir($directory);
}
