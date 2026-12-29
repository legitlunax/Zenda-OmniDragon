<?php
declare(strict_types=1);
/** Render production navigation with synthetic login state; no account or logout requests. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);
require $root.'/includes/backend/autoload.php';
define('access','index');
define('__BASE_URL__','https://navbar.invalid/sub/site/');
define('__PATH_LANGUAGES__',$root.'/includes/languages/');
define('__PATH_TEMPLATE_IMG__',__BASE_URL__.'templates/default/img/');
function isLoggedIn(){return $GLOBALS['navbarLoggedIn'];}
function config($key,$default=null){return $default;}
function templateBuildNavbar(){echo '<ul><li><a href="'.__BASE_URL__.'">Home</a></li></ul>';}
function templateBuildNavbarLinks($location){}
set_error_handler(static function($level,$message,$file,$line){if(!(error_reporting()&$level))return false;throw new ErrorException($message,0,$level,$file,$line);});
$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;};
foreach(['en','es','pt'] as $language){
    foreach([false,true] as $signedIn){
        $GLOBALS['navbarLoggedIn']=$signedIn;
        $_SESSION=['language_display'=>$language];
        $preferenceCopy=['color'=>'Color'];$preferencePalettes=[['id'=>'blue','labels'=>['en'=>'Blue']]];
        $publicContentData=['default_palette'=>'blue'];
        ob_start();require $root.'/templates/default/inc/navigation.php';$html=ob_get_clean();
        $dom=new DOMDocument();$previous=libxml_use_internal_errors(true);$dom->loadHTML('<?xml encoding="UTF-8">'.$html);libxml_clear_errors();libxml_use_internal_errors($previous);$xpath=new DOMXPath($dom);
        $actions=$xpath->query('//div[@class="muex-nav-actions"]/a');
        $check($actions->length===2,$language.' renders exactly two account controls');
        if($signedIn){
            $account=$actions->item(0);$logout=$actions->item(1);
            $check($account->getAttribute('href')===__BASE_URL__.'usercp/myaccount/'&&trim($account->textContent)==='MyAccount',$language.' uses the requested account label and existing route');
            $check($logout->getAttribute('href')===__BASE_URL__.'logout'&&strpos($logout->getAttribute('class'),'muex-btn-logout')!==false,$language.' puts the logout control immediately after MyAccount');
            $check(trim($logout->textContent)===''&&$logout->getElementsByTagName('i')->length===1,$language.' logout is icon-only');
            $icon=$logout->getElementsByTagName('i')->item(0);
            $check(strpos($icon->getAttribute('class'),'fa-right-from-bracket')!==false&&$icon->getAttribute('aria-hidden')==='true',$language.' uses a decorative logout icon');
            $copy=\WebEngine\Backend\PublicSite\Copy::get('welcome',$language);
            $check($logout->getAttribute('aria-label')===$copy['logout']&&$logout->getAttribute('title')===$copy['logout'],$language.' logout has localized accessible text and tooltip');
        }else{
            $check($actions->item(0)->getAttribute('href')===__BASE_URL__.'register'&&$actions->item(1)->getAttribute('href')===__BASE_URL__.'login',$language.' keeps guest registration and login controls');
            $check($xpath->query('//a[contains(@class,"muex-btn-logout")]')->length===0,$language.' does not offer logout to guests');
        }
        $check(strpos($html,'MyAccounts')===false,$language.' removes the old navbar account label');
    }
}
$css=file_get_contents($root.'/templates/default/css/navigation.css');
$check(strpos($css,'background:#b91c1c!important')!==false,'Logout has a red background across palettes');
$check(strpos($css,'.muex-btn-logout:focus-visible')!==false,'Logout has a visible keyboard focus state');
restore_error_handler();
echo 'PASS: '.$checks." navbar account label, logout ordering, guest visibility and accessibility checks. No session or HTTP actions.\n";