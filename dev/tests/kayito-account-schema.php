<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
/** Reviewable WebEngine-only schema plans; no connections or installed writes. */
$root=dirname(__DIR__,2);require $root.'/includes/backend/autoload.php';
use WebEngine\Backend\Game\KayitoAccountSchema;
$snapshot=json_decode(file_get_contents($root.'/dev/fixtures/kayito97k-live-schema.json'),true,512,JSON_THROW_ON_ERROR);
$checks=0;
$check=static function(bool $value,string $message)use(&$checks):void{if(!$value)throw new RuntimeException('FAIL: '.$message);++$checks;};
$reject=static function(callable $call,string $message)use($check):void{try{$call();}catch(DomainException $error){$check(true,$message);return;}throw new RuntimeException('FAIL: '.$message);};
$plan=KayitoAccountSchema::plan($snapshot);$batches=array_column($plan['batches'],null,'id');
$check($plan['database']==='MuOnline97k'&&$plan['source_database']==='MuOnline97k'&&count($batches)===8,'Account objects share the existing native database');
$all=implode("\n",array_column($plan['batches'],'sql'));
$check(!preg_match('/\b(?:CREATE|DROP)\s+DATABASE\b/i',$all),'Plan never creates or removes a database');
foreach($plan['batches'] as $batch){
    $check($batch['database']==='MuOnline97k'&&strpos($batch['sql'],'USE [MuOnline97k];')===0,'Every batch targets only the selected database');
    preg_match_all('/\b(?:CREATE(?:\s+OR\s+ALTER)?|ALTER|DROP)\s+(?:TABLE|VIEW|TRIGGER|PROCEDURE)\s+dbo\.\[?([A-Za-z_][A-Za-z0-9_]*)/i',$batch['sql'],$objects);
    foreach($objects[1] as $object)$check(strpos($object,'ZendaWeb_')===0,'DDL names belong exclusively to WebEngine');
}
$view=$batches['webengine-account-view']['sql'];
$check(strpos($view,'CREATE OR ALTER VIEW dbo.[ZendaWeb_KAYITO_ACCOUNTS]')!==false&&strpos($view,'FROM [MuOnline97k].[dbo].[MEMB_INFO] n LEFT JOIN dbo.[ZendaWeb_KAYITO_ACCOUNT_IDS]')!==false,'Website view reads native accounts without replacing their table');
foreach($snapshot['columns'] as $column)if($column['table_name']==='MEMB_INFO')$check(strpos($view,'n.['.$column['column_name'].']')!==false,'Native account field is projected unchanged');
$check(strpos($view,'w.[MemberID] AS [memb_guid]')!==false,'Numeric identity exists only in the website projection');
$identity=$batches['website-account-identities']['sql'];
$check(strpos($identity,'[MemberID] int IDENTITY(1,1)')!==false&&strpos($identity,'[UQ_ZendaWeb_KAYITO_ACCOUNT_IDS] UNIQUE')!==false,'Website IDs are stable and account names unique');
$check(strpos($identity,$snapshot['collation'])!==false,'Identity names use the native account collation');
$check(strpos($identity,'FROM [MuOnline97k]')===false,'Setup never imports existing account rows');
$ensure=$batches['ensure-account-identity']['sql'];
$check(strpos($ensure,'SET NOCOUNT ON')!==false&&strpos($ensure,'SELECT @MemberID AS [memb_guid]')!==false,'Ensure returns one bounded identity result');
$check(strpos($ensure,'IF @@TRANCOUNT=0')!==false&&strpos($ensure,'IF @OwnTransaction=1 COMMIT')!==false,'Ensure preserves the caller transaction');
$check(strpos($ensure,'SELECT TOP 2 [memb___id]')!==false&&strpos($ensure,'WITH (UPDLOCK,HOLDLOCK)')!==false,'Native account ambiguity and identity allocation are locked');
$insert=$batches['account-insert-trigger']['sql'];$update=$batches['account-update-trigger']['sql'];$delete=$batches['account-delete-trigger']['sql'];
foreach([$insert,$update,$delete] as $sql){
    $check(strpos($sql,'ON dbo.[ZendaWeb_KAYITO_ACCOUNTS] INSTEAD OF')!==false,'Triggers attach only to the website view');
    $check(strpos($sql,'COMMIT TRANSACTION')===false&&strpos($sql,'ROLLBACK TRANSACTION')===false,'Account writes preserve their owning transaction');
}
$check(strpos($insert,'COALESCE(i.[AccountLevel],((0)))')!==false&&strpos($insert,'COALESCE(i.[AccountExpireDate],(getdate()))')!==false,'Native creation defaults are retained');
foreach(['memb__pwd','mail_addr','bloc_code','AccountLevel','AccountExpireDate','Bloc_Expire'] as $column)$check(strpos($update,'IF UPDATE(['.$column.']) UPDATE n SET ['.$column.']=i.['.$column.']')!==false,'Unrequested native field updates cannot overwrite concurrent values');
$check(strpos($update,'IF UPDATE([memb___id]) OR UPDATE([memb_guid])')!==false,'Native account names and website IDs are immutable');
$check(strpos($delete,'DELETE w FROM dbo.[ZendaWeb_KAYITO_ACCOUNT_IDS]')!==false,'Explicit website deletion retires its website identity');
$check(KayitoAccountSchema::plan($snapshot)===$plan,'The reviewed plan is deterministic');
foreach(['master','tempdb','OtherNative','MuOnline97k;DROP TABLE X','../MuOnline97k'] as $source)$reject(static function()use($snapshot,$source){KayitoAccountSchema::plan($snapshot,$source);},'Reject unsafe or unrelated source');
foreach(['duplicate','unsafe-default','native-id','bad-collation','missing-default'] as $case){
    $bad=$snapshot;$index=0;foreach($bad['columns'] as $i=>$column)if($column['table_name']==='MEMB_INFO'&&$column['column_name']==='memb___id'){$index=$i;break;}
    if($case==='duplicate')$bad['columns'][]=$bad['columns'][$index];
    elseif($case==='unsafe-default')$bad['columns'][$index]['default_definition']='(0);DROP TABLE MEMB_INFO';
    elseif($case==='native-id'){$row=$bad['columns'][$index];$row['column_name']='memb_guid';$bad['columns'][]=$row;}
    elseif($case==='bad-collation')$bad['columns'][$index]['collation_name']='x;DROP DATABASE X';
    else unset($bad['columns'][$index]['default_definition']);
    $reject(static function()use($bad){KayitoAccountSchema::plan($bad);},'Reject unreviewed account schema');
}
echo 'PASS: '.$checks.' Kayito WebEngine-only account schema checks. No SQL or native writes.'.PHP_EOL;
