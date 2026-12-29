<?php
declare(strict_types=1);
/** Shared SDK storage safety remains tested after alternate HTML forms are removed. */
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__,2).'/includes/backend/autoload.php';
use WebEngine\Backend\Database\Universal\StorageInterface;
use WebEngine\Backend\Omniversal\PlayerStorage;
$checks=0;
function storageCheck(bool $ok,string $label):void { global $checks;if(!$ok)throw new RuntimeException($label);++$checks; }
$data=new class implements StorageInterface {
    public array $calls=[];
    public function getCharacterInventory(string $character,?string $account=null):?array { $this->calls[]=['inventory',$character,$account];return ['all_items'=>[12=>['serial'=>'42']],'write_ready'=>false,'write_block_reason'=>'Unverified layout']; }
    public function getCharacterEquipment(string $character,?string $account=null):?array { $this->calls[]=['equipment',$character,$account];return null; }
    public function getAccountWarehouse(string $account):?array { $this->calls[]=['warehouse',$account];return null; }
    public function getExtendedWarehouse(string $account,int $vaultId=1):?array { $this->calls[]=['ext',$account,$vaultId];return null; }
    public function insertItem(string $account,array $targetSpec,$itemOrRaw,?int $targetSlot=null,array $dimensions=['w'=>1,'h'=>1],?callable $dimensionResolver=null):array { $this->calls[]=['insert',$account,$targetSpec,$itemOrRaw,$targetSlot,$dimensions];return ['inserted'=>true]; }
    public function replaceItem(string $account,array $targetSpec,int $slot,$itemOrRaw,array $dimensions=['w'=>1,'h'=>1],?callable $dimensionResolver=null):array { $this->calls[]=['replace',$account,$targetSpec,$slot,$itemOrRaw,$dimensions];return ['replaced'=>true]; }
    public function removeItem(string $account,array $sourceSpec,int $sourceSlot,?string $expectedSerial=null):array { $this->calls[]=['remove',$account,$sourceSpec,$sourceSlot,$expectedSerial];return ['removed'=>true]; }
    public function moveItem(string $account,array $sourceSpec,int $sourceSlot,array $targetSpec,?int $targetSlot=null,array $dimensions=['w'=>1,'h'=>1],?callable $dimensionResolver=null):array { $this->calls[]=['move',$account,$sourceSpec,$sourceSlot,$targetSpec,$targetSlot];return ['moved'=>true]; }
};
$gateway=new PlayerStorage($data,static function(array $item):array{return ['w'=>2,'h'=>3];});
$read=$gateway->read('inventory','Alpha','Hero');
storageCheck($data->calls[0]===['inventory','Hero','Alpha'],'Exact account/character scope delegated');
storageCheck($gateway->items($read)===[12=>['serial'=>'42']],'Absolute item slots preserved');
storageCheck(!$gateway->writable($read)&&$gateway->refusal($read)==='Unverified layout','Authority refusal preserved');
storageCheck($gateway->read('warehouse','Alpha')===null&&$gateway->items(null)===[],'Unpublished container stays null');
$gateway->read('equipment','Alpha','Hero');$gateway->read('ext_warehouse','Alpha','',3);
storageCheck(end($data->calls)===['ext','Alpha',3],'Extended vault scope preserved');
$gateway->insert('Alpha','inventory','Hero',1,['group'=>0,'index'=>1],14);
$call=end($data->calls);storageCheck($call[2]===['type'=>'inventory','account'=>'Alpha','character'=>'Hero']&&$call[4]===14&&$call[5]===['w'=>2,'h'=>3],'Insert delegated with exact target and catalog dimensions');
$gateway->remove('Alpha','inventory','Hero',1,14,'42');$call=end($data->calls);
storageCheck($call[3]===14&&$call[4]==='42','Removal retains expected serial');
$gateway->move('Alpha','inventory','Hero',1,14,'ext_warehouse','',3,20);$call=end($data->calls);
storageCheck($call[4]===['type'=>'ext_warehouse','account'=>'Alpha','vault_id'=>3]&&$call[5]===20,'Move retains target container/vault/slot');
storageCheck(!is_file(dirname(__DIR__,2).'/admincp/inc/omnidragon-editor-inventory.php'),'Alternate text-based storage forms removed');
echo 'PASS: '.$checks." SDK storage delegation checks. Fixture authority only.\n";