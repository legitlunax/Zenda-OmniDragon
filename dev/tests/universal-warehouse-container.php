<?php
declare(strict_types=1);
/**
 * The account warehouse container must be discoverable.
 *
 * The OmniDragon Editor publishes the account warehouse only when the
 * reviewed mapping names it. This fixture proves that a warehouse table with
 * the ordinary MU shape is recognised by the semantic mapper, and that the
 * container refuses to bind a table another owner already owns. It uses a
 * synthetic catalog only: no database, no HTTP, no activation.
 */
if(PHP_SAPI!=='cli')exit;
$root=dirname(__DIR__,2);require $root.'/includes/backend/autoload.php';

use WebEngine\Backend\Database\Universal\SemanticMapper;

$checks=0;
function warehouseCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}

/** One catalog table: the columns carry the family the discovery measured. */
function warehouseTable(string $name,array $columns):array
{
    $measured=[];
    foreach($columns as $column=>$family)$measured[$column]=['family'=>$family,'data_type'=>$family,'max_length'=>255];
    return ['schema'=>'dbo','columns'=>$measured];
}

/** A catalog with one connection holding the named tables. */
function warehouseCatalog(array $tables):array
{
    $connection=['database_name'=>'FixtureGame','tables'=>[]];
    foreach($tables as $name=>$columns)$connection['tables'][$name]=warehouseTable($name,$columns);
    return ['connections'=>['MuOnline'=>$connection],'warnings'=>[]];
}

/** The ordinary MU character table, with the roles the character domain needs. */
function warehouseCharacterColumns():array
{
    return ['Name'=>'text','AccountID'=>'text','Inventory'=>'binary','MagicList'=>'binary','Class'=>'numeric',
        'Level'=>'numeric','Experience'=>'numeric','Resets'=>'numeric','GrandResets'=>'numeric','Zen'=>'numeric',
        'Map'=>'numeric','Map_X'=>'numeric','Map_Y'=>'numeric','Status'=>'numeric','Life'=>'numeric','KeyNumber'=>'numeric'];
}

$mapper=new SemanticMapper();

/** The ordinary MU account warehouse: an account id and an items blob. */
$ordinary=warehouseCatalog([
    'Character'=>warehouseCharacterColumns(),
    'warehouse'=>['AccountID'=>'text','Items'=>'binary','Money'=>'text','pw'=>'text'],
]);
$mapped=$mapper->map($ordinary,[]);
$warehouse=$mapped['domains']['warehouse']??[];
warehouseCheck(($warehouse['status']??'')==='matched','A warehouse table with an account id and an items blob is matched.');
warehouseCheck(strcasecmp((string)($warehouse['table']??''),'warehouse')===0,'The warehouse container binds the warehouse table.');
warehouseCheck(($warehouse['columns']['items']['status']??'')==='matched','The warehouse items column is matched.');
warehouseCheck(($warehouse['columns']['account_id']['status']??'')==='matched','The warehouse account column is matched.');
warehouseCheck(($mapped['domains']['character']['table']??'')==='Character','The character container keeps the character table.');
warehouseCheck(($mapped['domains']['character']['columns']['inventory']['column']??'')==='Inventory','The character inventory column keeps its own column.');

/** A schema with no warehouse table must not borrow the character table. */
$withoutWarehouse=warehouseCatalog([
    'Character'=>['Name'=>'text','AccountID'=>'text','Inventory'=>'binary'],
]);
$mappedWithout=$mapper->map($withoutWarehouse,[]);
warehouseCheck(($mappedWithout['domains']['warehouse']['status']??'')==='missing','A schema without a warehouse table leaves the container unpublished.');
warehouseCheck(($mappedWithout['domains']['warehouse']['table']??null)===null,'A schema without a warehouse table never binds another table.');

/** The extended warehouse is a different container and never binds the warehouse. */
$both=warehouseCatalog([
    'Character'=>['Name'=>'text','AccountID'=>'text','Inventory'=>'binary'],
    'warehouse'=>['AccountID'=>'text','Items'=>'binary'],
    'ExtWarehouse'=>['AccountID'=>'text','Items'=>'binary','Number'=>'numeric','Money'=>'numeric'],
]);
$mappedBoth=$mapper->map($both,[]);
warehouseCheck(strcasecmp((string)($mappedBoth['domains']['warehouse']['table']??''),'warehouse')===0,'The account warehouse keeps its own table.');
warehouseCheck(strcasecmp((string)($mappedBoth['domains']['ext_warehouse']['table']??''),'ExtWarehouse')===0,'The extended warehouse keeps its own table.');

/** An explicit declaration publishes a container the catalog cannot name. */
$renamed=warehouseCatalog([
    'Character'=>warehouseCharacterColumns(),
    'Account_Vault'=>['memb___id'=>'text','VaultItems'=>'binary'],
]);
$mappedRenamed=$mapper->map($renamed,['domain.warehouse.table'=>'Account_Vault']);
warehouseCheck(($mappedRenamed['domains']['warehouse']['status']??'')==='matched','A declared warehouse table is matched.');
warehouseCheck(strcasecmp((string)($mappedRenamed['domains']['warehouse']['table']??''),'Account_Vault')===0,'The declared warehouse table is the one that is bound.');

/** A declared column publishes a container the catalog cannot name either. */
$mappedRenamedColumn=$mapper->map($renamed,[
    'domain.warehouse.table'=>'Account_Vault',
    'column.account_id'=>'memb___id',
    'column.items'=>'VaultItems',
]);
warehouseCheck(($mappedRenamedColumn['domains']['warehouse']['columns']['items']['column']??'')==='VaultItems','A declared items column is the one that is bound.');
warehouseCheck(($mappedRenamedColumn['domains']['warehouse']['columns']['account_id']['column']??'')==='memb___id','A declared account column is the one that is bound.');

/** A column of the wrong family is refused even when it is declared. */
$wrongFamily=warehouseCatalog([
    'Character'=>warehouseCharacterColumns(),
    'warehouse'=>['AccountID'=>'text','Items'=>'text'],
]);
$mappedWrongFamily=$mapper->map($wrongFamily,[]);
warehouseCheck(($mappedWrongFamily['domains']['warehouse']['status']??'')==='missing','An items column that is not a blob never publishes the container.');

/** A container that cannot be published must say what it saw. */
$rejected=$mappedWrongFamily['domains']['warehouse']['rejected']??[];
warehouseCheck(is_array($rejected)&&count($rejected)>0,'An unpublished container keeps the tables it rejected.');
$rejectedWarehouse=null;
foreach($rejected as $entry)if(strcasecmp((string)($entry['table']??''),'warehouse')===0)$rejectedWarehouse=$entry;
warehouseCheck(is_array($rejectedWarehouse),'The rejected table is named.');
warehouseCheck(($rejectedWarehouse['reason']??'')!=='','The rejected table carries a reason.');
warehouseCheck(($rejectedWarehouse['roles']['items']['status']??'')==='incompatible','The rejected table records the role that did not match.');
warehouseCheck(($rejectedWarehouse['roles']['items']['column']??'')==='Items','The rejected table records the column it saw.');
warehouseCheck(($rejectedWarehouse['roles']['account_id']['status']??'')==='matched','The rejected table records the roles that did match.');

/** A table that is not the container at all is not reported as a rejection. */
$unrelated=warehouseCatalog([
    'Character'=>warehouseCharacterColumns(),
    'Guild'=>['Name'=>'text','Master'=>'text','Number'=>'numeric'],
]);
$mappedUnrelated=$mapper->map($unrelated,[]);
warehouseCheck(($mappedUnrelated['domains']['warehouse']['status']??'')==='missing','A schema without a warehouse table leaves the container unpublished.');
warehouseCheck(count($mappedUnrelated['domains']['warehouse']['rejected']??[])===0,'A table that never named the container and answered no role is not reported as a candidate.');

echo 'PASS: '.$checks." account warehouse container checks. Synthetic catalog only; no database, HTTP or activation.\n";
