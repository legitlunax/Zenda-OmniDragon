<?php
declare(strict_types=1);
/** The actual homepage widget with synthetic config/cache and no CMS, SQL or scheduler. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);require $root.'/includes/config/xteam.tables.php';
define('__BASE_URL__','https://fixture.invalid/');
$checks=0;$widgetEnabled=true;$widgetSettings=['active'=>true,'show_widget'=>true];
$widgetCache=['castle'=>['_unused'=>'',_CLMN_MCD_GUILD_OWNER_=>'Winner',_CLMN_GUILD_MASTER_=>'Master',_CLMN_GUILD_LOGO_=>str_repeat('1',64)]];
function loadModuleConfigs($module){throw new LogicException('Widget must not depend on obsolete Castle Siege XML.');}
function mconfig($name){throw new LogicException('Widget must not read obsolete Castle Siege XML.');}
function loadConfig($name){if($name!=='castlesiege')throw new LogicException('Unexpected config.');return $GLOBALS['widgetSettings'];}
function loadCache($name){if($name!=='castle_siege.cache')throw new LogicException('Unexpected cache.');return $GLOBALS['widgetCache'];}
function backend(){return new class{public function legacyEnabled($name){if($name!=='castlesiege')throw new LogicException('Unexpected module.');return $GLOBALS['widgetEnabled'];}};}
function config($name,$return=false){return in_array($name,['guild_profiles','player_profiles'],true);}
function returnGuildLogo($mark,$size){return '<img src="/fixture-mark.png" width="'.$size.'" alt="">';}
function cs_CalculateTimeLeft(){return 90061;}
function sec_to_dhms($seconds){return [1,1,1,1];}
function lang($key,$return=false){return $key;}
require $root.'/templates/default/inc/template.functions.php';
function widgetRender():string{ob_start();try{templateDisplayCSBanner();}finally{$html=ob_get_clean();}return $html;}
function widgetCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
$html=widgetRender();widgetCheck(strpos($html,'castle-siege-banner')!==false&&strpos($html,'Winner')!==false&&strpos($html,'Master')!==false,'JSON module/widget switches display the real cached owner without XML dependency');
foreach([['active'=>false,'show_widget'=>true],['active'=>true,'show_widget'=>false],['active'=>'0','show_widget'=>'1']] as $settings){$widgetSettings=$settings;widgetCheck(widgetRender()==='','Each module/widget disable state suppresses the banner');}
$widgetSettings=['active'=>true,'show_widget'=>true];$widgetEnabled=false;widgetCheck(widgetRender()==='','Backend module switch also suppresses the widget');$widgetEnabled=true;
$widgetSettings=['active'=>'1'];widgetCheck(strpos(widgetRender(),'castle-siege-banner')!==false,'Existing legacy JSON without show_widget retains its default visibility');
$widgetSettings=['active'=>true,'show_widget'=>true];$widgetCache['castle'][_CLMN_MCD_GUILD_OWNER_]='<script>'; $widgetCache['castle'][_CLMN_GUILD_MASTER_]='<img>';
$html=widgetRender();widgetCheck(strpos($html,'&lt;script&gt;')!==false&&strpos($html,'&lt;img&gt;')!==false&&strpos($html,'<script>')===false,'Native guild and master labels are escaped');
widgetCheck(substr_count($html,'rel="noopener"')===2&&strpos($html,'%3Cscript%3E')!==false,'Existing profile links keep safe targets and encoded native names');
$widgetCache=[];widgetCheck(strpos(widgetRender(),'castle-siege-banner')!==false,'An empty cache uses the existing placeholder banner');
echo 'PASS: '.$checks." isolated Castle Siege widget checks; no installed config, cache, SQL or HTTP.\n";
