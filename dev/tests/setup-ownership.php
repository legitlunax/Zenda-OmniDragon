<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require_once dirname(__DIR__, 2).'/install/lib/SetupAccess.php';
$root=sys_get_temp_dir().'/setup-ownership-'.bin2hex(random_bytes(8));
mkdir($root.'/includes/config',0700,true);
$checks=0;
function ownershipCheck(bool $ok,string $label):void { if(!$ok)throw new RuntimeException($label);++$GLOBALS['checks']; }
function ownershipDenied(callable $work,string $label):void { try{$work();}catch(RuntimeException $e){ownershipCheck(true,$label);return;}throw new RuntimeException($label); }
try {
    $access=new SetupAccess($root,null,true);
    $path=$root.'/includes/config/'.SetupAccess::OWNERSHIP_FILENAME;
    $a=$access->ownershipChallenge();$b=$access->ownershipChallenge();
    ownershipCheck($a['token']!==$b['token']&&strlen($a['token'])===64,'independent random browser challenges');
    ownershipCheck(!$access->authorized(null),'public challenge does not authorize');
    ownershipDenied(fn()=>$access->unlock($a['token']),'key bypass denied');
    ownershipDenied(fn()=>$access->verifyOwnership($a),'missing file denied');
    file_put_contents($path,$access->ownershipDocument($b));
    ownershipDenied(fn()=>$access->verifyOwnership($a),'different browser proof denied');
    ownershipCheck(is_file($path),'failed verification preserves file');
    $expired=$a;$expired['expires']=time();
    ownershipDenied(fn()=>$access->verifyOwnership($expired),'expired challenge denied');
    file_put_contents($path,$access->ownershipDocument($a).'extra');
    ownershipDenied(fn()=>$access->verifyOwnership($a),'oversized proof denied');
    file_put_contents($path,$access->ownershipDocument($a));
    $grant=$access->verifyOwnership($a);
    ownershipCheck($access->authorized($grant)&&!file_exists($path),'proof consumed and grant authorized');
    ownershipCheck(strpos(file_get_contents($root.'/includes/config/setup-access.json'),$a['token'])===false,'only proof hash stored in access state');
    $idle=$grant;$idle['last_seen']=time()-1800;
    ownershipCheck(!$access->authorized($idle),'idle session denied');
    $lease=$access->beginOperation($grant);
    ownershipDenied(fn()=>$access->beginOperation($grant),'mutations serialized');
    $access->consumeOperation($lease,$grant['hash']);flock($lease,LOCK_UN);fclose($lease);
    ownershipCheck(!$access->authorized($grant),'completion revokes grant');
    file_put_contents($path,$access->ownershipDocument($a));
    ownershipDenied(fn()=>$access->verifyOwnership($a),'consumed proof cannot be replayed');
    file_put_contents($path,$access->ownershipDocument($b));$next=$access->verifyOwnership($b);
    ownershipCheck($access->authorized($next),'fresh proof permits another installation');
    $access->close($next);ownershipCheck(!$access->authorized($next),'lock revokes grant');
    $access->disable();file_put_contents($path,$access->ownershipDocument($access->ownershipChallenge()));
    ownershipDenied(fn()=>$access->verifyOwnership($access->ownershipChallenge()),'server disable respected');
    $access->enableOwnership();$c=$access->ownershipChallenge();file_put_contents($path,$access->ownershipDocument($c));
    $last=$access->verifyOwnership($c);ownershipCheck($access->authorized($last),'explicit server re-enable works');
    $access->disable();ownershipCheck(!$access->authorized($last),'server disable invalidates active grant');
    unlink($root.'/includes/config/setup-file-access.disabled');
    ownershipCheck(!$access->authorized($last),'removing disable marker does not resurrect revoked grant');
    $commercial=new SetupAccess($root,str_repeat('a',64),true);
    ownershipCheck($commercial->state()===null,'commercial context isolated');
    $c=$commercial->ownershipChallenge();file_put_contents($path,$commercial->ownershipDocument($c));
    $licensed=$commercial->verifyOwnership($c);ownershipCheck($commercial->authorized($licensed),'commercial context also uses server ownership rather than license upload');
} finally {
    foreach(glob($root.'/includes/config/*') as $file)unlink($file);
    rmdir($root.'/includes/config');rmdir($root.'/includes');rmdir($root);
}
echo "PASS: $checks isolated filesystem ownership checks; no installed files or database touched.\n";