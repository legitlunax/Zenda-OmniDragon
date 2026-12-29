<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Real PDO scalar binding and transaction facade over SQLite :memory: only. No configuration or MSSQL. */
require dirname(__DIR__,2).'/includes/classes/class.database.php';
$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;};
$pdo=new PDO('sqlite::memory:');$db=dB::fromPdo($pdo);
$row=$db->fetchOneTypedOrFail('SELECT typeof(?) AS integer_type,typeof(?) AS string_type,typeof(?) AS null_type,typeof(?) AS boolean_type',[7,'seven',null,true]);
$check($row===['integer_type'=>'integer','string_type'=>'text','null_type'=>'null','boolean_type'=>'integer'],'Explicit scalar types survive the actual PDO boundary');
$row=$db->fetchOneTypedOrFail('SELECT :number AS amount,:label AS label',['number'=>7,'label'=>"Quoted ' reward"]);
$check((int)$row['amount']===7&&$row['label']==="Quoted ' reward",'Named parameters retain types and quoted text safely');
$check($db->fetchOneOrFail('SELECT typeof(?) AS integer_type',[7])['integer_type']==='text','Legacy execute-array binding remains unchanged');
$check($db->fetchOneTypedOrFail('SELECT 1 WHERE 1=0')===null&&$db->fetchAllTypedOrFail('SELECT 1 WHERE 1=0')===[],'Typed empty read contracts remain null and empty list');
$db->executeTypedOrFail('CREATE TABLE Awards(id INTEGER PRIMARY KEY,status TEXT,claimed_at INTEGER)');
$check($db->executeTypedOrFail('INSERT INTO Awards VALUES(?,?,?)',[1,'available',null])===1,'Typed insert returns the actual affected row count');
$db->transaction(static function()use($db,$check):void{
    $check($db->db->inTransaction(),'Typed operations retain their owning transaction');
    $check($db->executeTypedOrFail('UPDATE Awards SET status=?,claimed_at=? WHERE id=?',['claimed',1791741600,1])===1,'Typed claim marker and epoch persist on the owner connection');
});
$saved=$db->fetchOneTypedOrFail('SELECT status,claimed_at FROM Awards WHERE id=?',[1]);
$check($saved['status']==='claimed'&&(int)$saved['claimed_at']===1791741600,'Typed transaction commits the complete marker');
try{$db->transaction(static function()use($db):void{
    $db->executeTypedOrFail('UPDATE Awards SET status=? WHERE id=?',['available',1]);
    try{$db->fetchAllTypedOrFail('SELECT MissingColumn FROM Awards');}catch(RuntimeException $expected){}
});throw new LogicException('Failed typed operation committed.');}
catch(RuntimeException $expected){$check(!$db->db->inTransaction()&&$db->fetchOneTypedOrFail('SELECT status FROM Awards WHERE id=?',[1])['status']==='claimed','Caught typed SQL failure still forces full owner rollback');}
try{$db->fetchAllTypedOrFail('SELECT ?',[['unexpected-array']]);throw new LogicException('Array binding accepted.');}
catch(InvalidArgumentException $expected){$check((int)$db->fetchOneTypedOrFail('SELECT 1 AS ready')['ready']===1,'Invalid binding is rejected without leaving an unusable cursor');}
$check($db->executeTypedOrFail('UPDATE Awards SET status=? WHERE id=?',['available',2])===0,'Silent zero-row writes remain observable by the repository');
echo "PASS: $checks typed database binding and rollback checks. SQLite memory only; no MSSQL, accounts or configuration.\n";
