<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);require_once $root.'/includes/backend/autoload.php';
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Security\AdminPolicy;
define('access','admincp');define('__PATH_ADMINCP_MODULES__',$root.'/admincp/modules/');
$fixture=sys_get_temp_dir().'/webengine-ranking-settings-'.bin2hex(random_bytes(8));
if(!mkdir($fixture))throw new RuntimeException('Cannot create isolated settings fixture.');
$fixtureResolved=realpath($fixture);$repository=new Repository($fixture);$checks=0;$messages=[];$csrfValid=true;
$admins=['owner'=>100,'administrator'=>50,'moderator'=>1];$_SESSION=['username'=>'owner'];
$GLOBALS['admin_module_workspace_rendering']=true;
function backend(){return new class{public function config(){return $GLOBALS['repository'];}};}
function admincp_allowed($module){return AdminPolicy::allows($GLOBALS['admins'],(string)($_SESSION['username']??''),$module,$_SERVER['REQUEST_METHOD']??'GET');}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="isolated-fixture">';}
function csrf_validate(){return $GLOBALS['csrfValid'];}
function message($type,$text){$GLOBALS['messages'][]=[$type,$text];echo '<p data-message="'.htmlspecialchars($type,ENT_QUOTES).'">'.htmlspecialchars($text,ENT_QUOTES).'</p>';}
function rankingSettingsCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
function rankingSettingsDom(string $html):DOMXPath{$dom=new DOMDocument();$old=libxml_use_internal_errors(true);$dom->loadHTML('<!doctype html><meta charset="utf-8">'.$html);libxml_clear_errors();libxml_use_internal_errors($old);return new DOMXPath($dom);}
function rankingSettingsRender(string $module,array $post=[]):string{
 $_POST=$post;$_SERVER['REQUEST_METHOD']=$post?'POST':'GET';$GLOBALS['messages']=[];
 ob_start();try{require dirname(__DIR__,2).'/admincp/modules/'.($module==='guilds'?'':'mconfig/').$module.'.php';return ob_get_clean();}catch(Throwable $error){ob_end_clean();throw $error;}
}
try{
 require_once $root.'/admincp/inc/module-workspace.php';
 foreach(['halloffame','hallofhonor'] as $module){
  $html=rankingSettingsRender($module);$dom=rankingSettingsDom($html);
  rankingSettingsCheck(!is_file($fixture.'/'.$module.'.json'),'GET does not create '.$module.' configuration.');
  foreach(['active','show_in_rankings'] as $key)rankingSettingsCheck($dom->query('//select[@name="'.$key.'"]/option[@selected and @value="1"]')->length===1,'Missing '.$module.' defaults to enabled '.$key.'.');
  rankingSettingsCheck($dom->query('//form[not(.//input[@name="csrf_token"])]')->length===0,'Hall settings form retains CSRF.');
  rankingSettingsCheck(adminmodules_status(adminmodules_catalog()[$module])==='Enabled','Module card uses enabled fallback without creating configuration.');
  $preserved=['base_currency'=>'USD','currency_rates'=>['USD'=>1,'EUR'=>1.25],'cache_seconds'=>17,'page_size'=>31,'extension'=>['keep'=>'fixture-only']];
  $repository->save($module,array_replace($preserved,['active'=>false,'show_in_rankings'=>true]));
  $dom=rankingSettingsDom(rankingSettingsRender($module));rankingSettingsCheck($dom->query('//select[@name="active"]/option[@selected and @value="0"]')->length===1,'Existing disabled '.$module.' state is respected.');
  foreach([[false,false],[true,false],[false,true],[true,true]] as [$active,$visible]){
   rankingSettingsRender($module,['save_ranking_hall'=>'1','active'=>$active?'1':'0','show_in_rankings'=>$visible?'1':'0']);$saved=$repository->json($module);
   rankingSettingsCheck($saved['active']===$active&&$saved['show_in_rankings']===$visible,'Hall availability and rankings visibility save independently.');
   rankingSettingsCheck(array_diff_key($saved,['active'=>true,'show_in_rankings'=>true])===$preserved,'Hall conversion, caching, pagination and extension settings are preserved.');
  }
  $before=file_get_contents($fixture.'/'.$module.'.json');$post=['save_ranking_hall'=>'1','active'=>'0','show_in_rankings'=>'0'];
  foreach([['active'=>'false'],['show_in_rankings'=>['0']],['show_in_rankings'=>'2']] as $invalid){rankingSettingsRender($module,array_replace($post,$invalid));rankingSettingsCheck(file_get_contents($fixture.'/'.$module.'.json')===$before,'Malformed Hall switch is rejected without changing configuration.');}
  rankingSettingsRender($module,['save_ranking_hall'=>'1','active'=>'0']);rankingSettingsCheck(file_get_contents($fixture.'/'.$module.'.json')===$before,'Missing Hall switch cannot silently overwrite configuration.');
  $csrfValid=false;rankingSettingsRender($module,$post);rankingSettingsCheck(file_get_contents($fixture.'/'.$module.'.json')===$before,'Invalid Hall CSRF leaves configuration unchanged.');$csrfValid=true;
  foreach(['administrator','moderator'] as $role){$_SESSION['username']=$role;$html=rankingSettingsRender($module,$post);rankingSettingsCheck(strpos($html,'Access denied.')!==false&&strpos($html,'<form')===false&&file_get_contents($fixture.'/'.$module.'.json')===$before,'Lower role cannot bypass owner-only Hall controller.');}
  $_SESSION['username']='owner';
 }
 $guildBase=['active'=>true,'creation_enabled'=>true,'recruitment_enabled'=>false,'native_writes_enabled'=>true,'dataserver_restart_required'=>true,'min_create_level'=>100,'max_members'=>40,'extension'=>['keep'=>'fixture']];
 $repository->save('guilds',$guildBase);$dom=rankingSettingsDom(rankingSettingsRender('guilds'));
 rankingSettingsCheck($dom->query('//select[@name="show_in_rankings"]/option[@selected and @value="1"]')->length===1,'Existing Guild configurations default to visible rankings.');
 rankingSettingsCheck($repository->json('guilds')===$guildBase,'Rendering Guild settings does not rewrite legacy configuration.');
 foreach([false,true] as $visible){rankingSettingsRender('guilds',['save_guilds'=>'1','creation_enabled'=>'1','recruitment_enabled'=>'0','show_in_rankings'=>$visible?'1':'0']);$saved=$repository->json('guilds');rankingSettingsCheck($saved['show_in_rankings']===$visible,'Guild ranking visibility saves independently.');rankingSettingsCheck(array_diff_key($saved,['show_in_rankings'=>true])===$guildBase,'Guild native/recruitment settings are preserved.');}
 rankingSettingsRender('guilds',['save_guilds'=>'1','creation_enabled'=>'1','recruitment_enabled'=>'0','show_in_rankings'=>'0']);
 rankingSettingsRender('guilds',['save_guilds'=>'1','creation_enabled'=>'1','recruitment_enabled'=>'0']);rankingSettingsCheck($repository->json('guilds')['show_in_rankings']===false,'An older form omitting the new switch preserves saved hidden Guild rankings.');
 $before=file_get_contents($fixture.'/guilds.json');$post=['save_guilds'=>'1','creation_enabled'=>'1','recruitment_enabled'=>'0','show_in_rankings'=>'1'];
 rankingSettingsRender('guilds',array_replace($post,['show_in_rankings'=>'false']));rankingSettingsCheck(file_get_contents($fixture.'/guilds.json')===$before,'Malformed Guild presentation flag cannot save.');
 $csrfValid=false;rankingSettingsRender('guilds',$post);rankingSettingsCheck(file_get_contents($fixture.'/guilds.json')===$before,'Guild visibility save retains CSRF protection.');$csrfValid=true;
 foreach(['administrator','moderator'] as $role){$_SESSION['username']=$role;$html=rankingSettingsRender('guilds',$post);rankingSettingsCheck(strpos($html,'Access denied.')!==false&&file_get_contents($fixture.'/guilds.json')===$before,'Lower role cannot change Guild ranking visibility.');}
 $_SESSION['username']='owner';$catalog=adminmodules_available();rankingSettingsCheck(isset($catalog['halloffame'],$catalog['hallofhonor'],$catalog['guilds']),'Owner module catalog includes both Halls and Guild settings.');
 $_SESSION['username']='administrator';$catalog=adminmodules_available();rankingSettingsCheck(!isset($catalog['halloffame'],$catalog['hallofhonor'],$catalog['guilds']),'Administrator catalog hides owner-only ranking settings.');
 echo 'Ranking module Admin settings passed: '.$checks." isolated checks. No installed configuration or SQL accessed.\n";
}finally{
 if(realpath($fixture)!==$fixtureResolved)throw new RuntimeException('Fixture cleanup target changed.');
 foreach(glob($fixture.'/*')?:[] as $path)if(is_file($path))unlink($path);rmdir($fixture);
}
