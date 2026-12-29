<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$root=dirname(__DIR__,2);
require_once $root.'/includes/backend/autoload.php';
define('access','admincp');
define('__BASE_URL__','https://example.test/subfolder/');
require_once $root.'/admincp/inc/configuration.php';
use WebEngine\Backend\Config\Repository;
$temporary=sys_get_temp_dir().'/brand-admin-'.bin2hex(random_bytes(8));mkdir($temporary,0700,true);
file_put_contents($temporary.'/webengine.json',json_encode(['server_name'=>'Synthetic Owner','custom'=>'preserve']));
$brandTestRepo=new Repository($temporary);$checks=0;$brandPolicy=true;$brandCsrf=true;
function backend(){return new class {public function config(){return $GLOBALS['brandTestRepo'];}public function logger(){return new class {public function audit(...$args){$GLOBALS['auditEvents'][]=$args;}};}};}
function config($key,$return=true){return $GLOBALS['brandTestRepo']->legacy()[$key]??null;}
function admincp_allowed($module,$method='GET'){return $GLOBALS['brandPolicy']&&$module==='website_settings';}
function csrf_validate(){return $GLOBALS['brandCsrf'];}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture-token">';}
function message($type,$text){echo '<p class="'.htmlspecialchars($type).'">'.$text.'</p>';}
function baCheck(bool $value,string $label){if(!$value)throw new RuntimeException($label);++$GLOBALS['checks'];}
function baRender(array $post=[]):string {
    $_SERVER['REQUEST_METHOD']=$post?'POST':'GET';$_POST=$post;$_FILES=[];$_SESSION=['username'=>'FixtureOwner','language_display'=>'en'];
    ob_start();try{include $GLOBALS['root'].'/admincp/modules/website_branding.php';}finally{$html=(string)ob_get_clean();}return $html;
}
try {
    $html=baRender();baCheck(strpos($html,'Brand assets &amp; accent')!==false,'real workspace renders');
    $dom=new DOMDocument();@$dom->loadHTML($html);$xpath=new DOMXPath($dom);
    baCheck($xpath->query('//input[@type="file"]')->length===3,'three purpose-labelled file inputs');
    baCheck($xpath->query('//form/input[@name="csrf_token"]')->length===2,'both forms carry CSRF token');
    baCheck($xpath->query('//input[@name="confirm_brand_reset" and @required]')->length===1,'reset confirmation rendered');
    baCheck($xpath->query('//section[@id="website-branding" and contains(@class,"website-settings-panel")]')->length===1,'branding uses the existing settings panel');
    baCheck($xpath->query('//form[@enctype="multipart/form-data"]/div[contains(@class,"admin-config-grid") and contains(@class,"website-settings-fields")]')->length===1,'upload fields use the existing responsive settings grid');
    baCheck($xpath->query('//fieldset[contains(@class,"website-branding-asset")]')->length===3,'each asset is a bounded field group');
    baCheck($xpath->query('//input[@type="file" and contains(@class,"form-control")]')->length===3,'file inputs use existing control styling');
    baCheck($xpath->query('//form//form')->length===0,'branding forms are not nested');
    baCheck($xpath->query('//div[contains(@class,"website-branding-actions")]/button')->length===2,'publish and preview share wrapping actions');
    $settingsSource=file_get_contents($root.'/admincp/modules/website_settings.php');
    baCheck(strpos($settingsSource,'href="#website-branding"')!==false,'settings sidebar links to branding');
    $columnStart=strpos($settingsSource,'<div class="website-settings-content">');
    $mainFormEnd=strpos($settingsSource,'</footer></form>');
    $brandingInclude=strpos($settingsSource,"require __DIR__.'/website_branding.php';");
    $columnEnd=strpos($settingsSource,"echo '</div></div>';",$brandingInclude);
    baCheck($columnStart!==false&&$columnStart<$mainFormEnd&&$mainFormEnd<$brandingInclude&&$brandingInclude<$columnEnd,'branding stays inside the settings column after the separate settings form');
    $styles=file_get_contents($root.'/admincp/css/components/admin-website.css');
    baCheck(strpos($styles,'.website-settings-content{min-width:0;max-width:100%}')!==false,'settings column can shrink without intrinsic overflow');
    baCheck(strpos($styles,'.website-branding-actions{display:flex;flex-wrap:wrap;')!==false,'branding actions wrap on narrow layouts');
    $revision=$brandTestRepo->revision();$before=file_get_contents($temporary.'/webengine.json');
    $html=baRender(['branding_action'=>'preview','brand_accent'=>'#ffffff','branding_revision'=>$revision]);
    baCheck(strpos($html,'Preview only')!==false&&file_get_contents($temporary.'/webengine.json')===$before,'real preview does not publish');
    $brandCsrf=false;$html=baRender(['branding_action'=>'save','brand_accent'=>'#000000','branding_revision'=>$revision]);
    baCheck(strpos($html,'Invalid CSRF')!==false&&file_get_contents($temporary.'/webengine.json')===$before,'invalid CSRF blocks publication');$brandCsrf=true;
    $html=baRender(['branding_action'=>'save','brand_accent'=>'</style><script>x</script>','branding_revision'=>$revision]);
    baCheck(strpos($html,'six-digit')!==false&&strpos($html,'<script>')===false,'invalid color rejected safely in real form');
    $html=baRender(['branding_action'=>'save','brand_accent'=>'#123456','branding_revision'=>$revision]);
    baCheck(strpos($html,'Branding published.')!==false&&$brandTestRepo->legacy()['brand_accent']==='#123456','real publish persists');
    baCheck(count($GLOBALS['auditEvents'])===1&&$GLOBALS['auditEvents'][0][0]==='branding.published','publish audited with trusted event');
    $html=baRender(['branding_action'=>'save','brand_accent'=>'#ffffff','branding_revision'=>$revision]);
    baCheck(strpos($html,'another session')!==false&&$brandTestRepo->legacy()['brand_accent']==='#123456','stale form cannot overwrite');
    $revision=$brandTestRepo->revision();$html=baRender(['branding_action'=>'reset','branding_revision'=>$revision]);
    baCheck(strpos($html,'Confirm the managed')!==false&&$brandTestRepo->legacy()['brand_accent']==='#123456','reset needs server-side confirmation');
    baRender(['branding_action'=>'reset','branding_revision'=>$revision,'confirm_brand_reset'=>'1']);
    baCheck($brandTestRepo->legacy()['brand_accent']===''&&$brandTestRepo->legacy()['custom']==='preserve','confirmed reset preserves unrelated configuration');
    $brandPolicy=false;$html=baRender(['branding_action'=>'save','brand_accent'=>'#ffffff','branding_revision'=>$brandTestRepo->revision()]);
    baCheck($html===''&&http_response_code()===403&&$brandTestRepo->legacy()['brand_accent']==='','unauthorized direct route fails closed');
}finally{foreach(glob($temporary.'/*') as $file)unlink($file);rmdir($temporary);}
echo "PASS: $checks real branding workspace render/action checks; synthetic config only.\n";