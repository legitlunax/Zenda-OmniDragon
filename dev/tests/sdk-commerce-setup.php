<?php
declare(strict_types=1);
/**
 * The universal draft owns the commerce contract.
 *
 * The commerce contract is imported, prepared, reviewed, staged, checked and
 * activated in the universal draft. The commerce setup view reports the
 * readiness of that contract and keeps no second copy of the staging actions.
 * This fixture records both halves and the shared handler's refusals.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('access', 'admincp');
$root=dirname(__DIR__,2);
require $root.'/includes/backend/autoload.php';
require_once __DIR__ . '/Support/DraftAuthority.php';
require $root.'/admincp/inc/configuration.php';
require $root.'/admincp/inc/server-mode.php';
require $root.'/admincp/inc/autodraft.php';
$checks=0;
function setupCheck(bool $ok,string $label):void { global $checks; if(!$ok)throw new RuntimeException($label);++$checks; }
function config($key,$return=true){ return ['owner'=>100,'moderator'=>1]; }
function message($kind,$text):void { echo '<p>'.$text.'</p>'; }
function csrf_field():string { return '<input name="csrf_token" value="'.str_repeat('a',64).'">'; }
function admincp_base($path):string { return '?module='.$path; }
function backend(){ ++$GLOBALS['resolutions']; return $GLOBALS['fixture']; }
$GLOBALS['resolutions']=0;
$GLOBALS['fixture']=new class {    public function omniversalSdk(){return $this;}
    public function serverModes(){return $this;}
    public function commerceSetup():array{return ['draft_authority'=>true,'active'=>'missing','draft'=>'configured','commerce'=>['label'=>'</textarea><script>secret</script>'],'revision'=>str_repeat('b',64)];}
    public function services(){throw new RuntimeException('Legacy core must not resolve.');}
    public function stageCommerce(array $commerce,string $revision):array {throw new DomainException('Fixture mapping refused.');}
    public function autoDraft(){return new class{
        public function enabled():bool{return true;}
        public function revision():string{return str_repeat('b',64);}
    };}
    public function config(){return new class{
        public function json(string $name):array{
            return ['game_autodraft'=>['draft'=>['version'=>1,'target'=>'fixture','mappings'=>[],'catalog'=>[],
                'commerce'=>['label'=>'</textarea><script>secret</script>']]]];
        }
    };}
};
// The reviewed stub is restored after the template render, which swaps it.
$GLOBALS['fixtureOriginal']=$GLOBALS['fixture'];
$_SERVER=['REQUEST_METHOD'=>'GET'];
$_SESSION=['username'=>'moderator'];
ob_start();admin_server_mode_commerce_sections();$html=ob_get_clean();
setupCheck($GLOBALS['resolutions']===0,'Role rejection precedes SDK resolution');
setupCheck(strpos($html,'<form')===false,'Denied role receives no form');
$_SESSION=['username'=>'owner','valid'=>true,'userid'=>1,'admincp_verified_at'=>time(),'admincp_verified_user'=>'owner','csrf_token'=>str_repeat('a',64)];

// 1. The commerce setup view is a read-only readiness report.
ob_start();admin_server_mode_commerce_sections();$html=ob_get_clean();
setupCheck(strpos($html,'sdk-commerce-setup')!==false,'Missing active mapping has SDK recovery UI without legacy core');
setupCheck(strpos($html,'<form')===false,'The commerce setup view keeps no staging form of its own');
setupCheck(strpos($html,'value="commerce_review"')===false,'The commerce setup view keeps no staging action of its own');
setupCheck(strpos($html,'#universal-draft')!==false,'The commerce setup view points at the universal draft');
setupCheck(strpos($html,'not certified')!==false,'Readiness does not claim SQL or write health');
setupCheck(strpos($html,'approve_serial_contract')===false && strpos($html,'install_serial_procedure')===false,'SDK never offers legacy approval or DDL actions');

// 2. The universal draft fuses all commerce setup into a single AutoConfigure button.
$_POST=[];
ob_start();admin_autodraft_render();$draftHtml=ob_get_clean();
setupCheck(strpos($draftHtml,'Easy Setup / AutoConfigure')!==false,'The universal draft carries the easy setup step');
setupCheck(strpos($draftHtml,'value="autoconfigure"')!==false,'The universal draft carries the single autoconfigure button');
setupCheck(strpos($draftHtml,'value="commerce"')===false,'No separate legacy commerce import button garbles the view');
setupCheck(strpos($draftHtml,'value="commerce_prepare"')===false,'No separate commerce candidate button garbles the view');
setupCheck(strpos($draftHtml,'value="commerce_setup"')===false,'No separate commerce setup button garbles the view');
setupCheck(strpos($draftHtml,'value="commerce_serial"')===false,'No separate commerce serial review button garbles the view');
setupCheck(strpos($draftHtml,'value="commerce_review"')===false,'No separate commerce contract staging button garbles the view');
setupCheck(strpos($draftHtml,'value="commerce_diagnose"')===false,'The universal draft keeps no commerce diagnostics action');
setupCheck(strpos($draftHtml,'value="activate"')!==false && strpos($draftHtml,'autodraft_confirm')!==false,'The universal draft keeps the explicit activation review');
setupCheck(strpos($draftHtml,'<script>secret')===false && strpos($draftHtml,'&lt;/textarea&gt;')!==false,'Contract JSON is escaped');

// 3. One single button handles both universal mappings and commerce setup together.
setupCheck(strpos($draftHtml,'name="commerce_complete"')!==false,'The form carries the mutation completeness guard marker');
$GLOBALS['fixture']=$GLOBALS['fixtureOriginal'];

// 4. The shared handler keeps every refusal.
// 4. The shared handler keeps every refusal. The read-only view resolves the
//    SDK readiness on every render, so the baseline is captured per call.
$_SERVER['REQUEST_METHOD']='POST';
$input=['autodraft_action'=>'commerce_review','commerce_complete'=>'1','commerce_json'=>'{}','revision'=>str_repeat('b',64),'csrf_token'=>'bad'];
$before=$GLOBALS['resolutions'];
try {admin_autodraft_submit($input);throw new RuntimeException('Invalid token accepted');}catch(DomainException $expected){}
setupCheck($GLOBALS['resolutions']===$before,'CSRF rejection precedes SDK resolution');
foreach (['commerce_prepare','commerce_setup','commerce_diagnose','commerce_serial'] as $action) {
    $denied=$input;$denied['autodraft_action']=$action;
    $before=$GLOBALS['resolutions'];
    try {admin_autodraft_submit($denied);throw new RuntimeException('Invalid token accepted');}catch(DomainException $expected){}
    setupCheck($GLOBALS['resolutions']===$before,'CSRF rejection precedes SDK '.$action);
}
$_POST=$input;
ob_start();admin_server_mode_commerce_sections();$html=ob_get_clean();
// The view is read-only, so a rejected POST renders exactly what a GET
// renders: the readiness, and no replacement action.
setupCheck(strpos($html,'<form')===false && strpos($html,'value="commerce_review"')===false,'Rejected POST rendering exposes no replacement form');
$_POST=[];
$input['csrf_token']=str_repeat('a',64);$input['commerce_json']='bad JSON';
$before=$GLOBALS['resolutions'];
try {admin_autodraft_submit($input);throw new RuntimeException('Malformed JSON accepted');}catch(DomainException $expected){}
setupCheck($GLOBALS['resolutions']===$before,'Malformed JSON does not resolve SDK');
$input['commerce_json']='{}';$_SESSION['username']='moderator';
$before=$GLOBALS['resolutions'];
try {admin_autodraft_submit($input);throw new RuntimeException('Denied role accepted');}catch(DomainException $expected){}
setupCheck($GLOBALS['resolutions']===$before,'Denied staging role never resolves SDK');
$_SESSION['username']='owner';
$input['commerce_json']='{}';
try {admin_autodraft_submit($input);throw new RuntimeException('Invalid mappings accepted');}catch(DomainException $expected){setupCheck($expected->getMessage()==='Fixture mapping refused.','Mapping refusal is returned without legacy fallback');}
$GLOBALS['fixture']=new class {public function omniversalSdk(){throw new RuntimeException('SQL password must never render');}};
foreach (['commerce_prepare','commerce_setup','commerce_diagnose','commerce_serial'] as $action) {
    $request=$input;$request['autodraft_action']=$action;
    try {admin_autodraft_submit($request);throw new RuntimeException('Unavailable operation accepted');}
    catch(DomainException $expected){setupCheck(strpos($expected->getMessage(),'unavailable')!==false && strpos($expected->getMessage(),'SQL password')===false,'Unavailable '.$action.' mutation is safely reported');}
}
ob_start();admin_server_mode_commerce_sections();$html=ob_get_clean();
setupCheck(strpos($html,'unavailable')!==false && strpos($html,'SQL password')===false && strpos($html,'<form')===false,'Unavailable SDK returns safe refusal without disclosure or form');
$GLOBALS['fixture']=new class {
    public array $calls=[];
    public function omniversalSdk(){return $this;}
    public function serverModes(){return $this;}
    public function logger(){return $this;}
    public function audit($action,$actor,$target):void{$this->calls[]=$action;}
    public function setupCommerce(string $revision):array{$this->calls[]='setup';return ['message'=>'Inactive setup staged.','saved'=>true,'active_changed'=>false];}
    public function prepareCommerce(string $revision):array{$this->calls[]='prepare';return ['message'=>'Unsaved candidate.','saved'=>false,'active_changed'=>false,'scope'=>'candidate','revision'=>$revision,'commerce'=>['label'=>'</textarea><script>candidate</script>']];}
    public function diagnoseCommerce(string $revision):array{$this->calls[]='diagnose';return ['saved'=>false,'active_changed'=>false];}
    public function prepareSerialContract(string $revision):array{$this->calls[]='serial';return ['message'=>'Serial review only.','saved'=>false,'active_changed'=>false];}
    public function commerceSetup():array{return ['draft_authority'=>false,'active'=>'absent','draft'=>'absent','commerce'=>[],'revision'=>str_repeat('b',64)];}
    public function services(){throw new RuntimeException('Legacy facade is retired from setup.');}
    public function autoDraft(){return new class{public function enabled():bool{return false;}public function revision():string{return str_repeat('b',64);}};}
    public function config(){return new class{public function json(string $name):array{return [];}};}
};
foreach (['commerce_prepare'=>'prepare','commerce_setup'=>'setup','commerce_diagnose'=>'diagnose','commerce_serial'=>'serial'] as $action=>$operation) {
    $request=$input;$request['autodraft_action']=$action;
    $outcome=admin_autodraft_submit($request);
    setupCheck(isset($outcome['notice']) && in_array($operation,$GLOBALS['fixture']->calls,true),'Authorized '.$action.' routes to its SDK operation');
    setupCheck(in_array('autodraft.'.$action,$GLOBALS['fixture']->calls,true),'Authorized '.$action.' is audited');
}
$_SERVER['REQUEST_METHOD']='GET';$_POST=[];
ob_start();admin_server_mode_commerce_sections();$html=ob_get_clean();
setupCheck(strpos($html,'sdk-commerce-setup')!==false && strpos($html,'commerce_review')===false,'Legacy installations receive SDK draft guidance, not legacy setup or an unusable form');
ob_start();admin_autodraft_render();$draftHtml=ob_get_clean();
setupCheck(strpos($draftHtml,'#universal-draft')!==false || strpos($draftHtml,'id="universal-draft"')!==false,'The universal draft remains the owner of the commerce contract');
echo 'PASS: '.$checks." SDK commerce setup administration checks. Synthetic only.\n";
