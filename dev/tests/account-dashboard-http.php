<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/http-config.php';
$root=dirname(__DIR__,2);$base=webengineTestBaseUrl();$checks=0;
function accountHttpCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException($label);++$checks;}
function accountHttpRead(string $url,bool $follow=false):array{
    $curl=curl_init($url);curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>$follow,CURLOPT_TIMEOUT=>15]);
    $body=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);$final=(string)curl_getinfo($curl,CURLINFO_EFFECTIVE_URL);$type=(string)curl_getinfo($curl,CURLINFO_CONTENT_TYPE);curl_close($curl);
    return [$status,$body,$final,$type];
}
foreach(['usercp/myaccount/','myaccount/'] as $route){
    [$status,$html]=accountHttpRead($base.$route);
    accountHttpCheck($status===302,'Anonymous account route requires login: '.$route);
    accountHttpCheck(strpos((string)$html,'class="account-overview"')===false,'Redirect response contains no account dashboard: '.$route);
    [$status,$html,$url]=accountHttpRead($base.$route,true);
    accountHttpCheck($status===200&&rtrim($url,'/')===rtrim($base.'login/','/'),'Account route reaches the login page: '.$route);
}
foreach(['account-crest','vip-medallion','security-seal'] as $asset){
    [$status,$svg,$url,$type]=accountHttpRead($base.'templates/default/img/account/'.$asset.'.svg');
    accountHttpCheck($status===200&&strpos($type,'image/svg+xml')===0,'Artwork is served as SVG: '.$asset);
    accountHttpCheck(strpos($svg,'<svg ')!==false,'Artwork response contains the vector asset: '.$asset);
}
[$status,$css]=accountHttpRead($base.'templates/default/css/components/usercp-myaccount.css');
accountHttpCheck($status===200&&strpos($css,'.ma-hero{')!==false,'Account component CSS is available');
accountHttpCheck(strpos($css,'@media(max-width:520px)')!==false&&strpos($css,'var(--theme-logo-filter,none)')!==false,'Account layout has mobile rules and palette-aware artwork');
[$status,$css]=accountHttpRead($base.'templates/default/css/characterpanel.css');
accountHttpCheck($status===200&&strpos($css,'.cp-points-budget')!==false,'Character points preview CSS is available');
[$status,$script]=accountHttpRead($base.'templates/default/js/characterpanel.js');
accountHttpCheck($status===200&&strpos($script,'function updatePoints(form)')!==false,'Live points controller is available');
foreach(['home-news-bg.webp','home-vipstore-bg.webp'] as $asset){[$status]=accountHttpRead($base.'templates/default/img/'.$asset);accountHttpCheck($status===200,'Account background exists: '.$asset);}

// Check the actual authenticated-route stylesheet selection without an account.
define('__BASE_URL__',$base);define('__PATH_TEMPLATE_CSS__',$base.'templates/default/css/');define('__PATH_TEMPLATE_JS__',$base.'templates/default/js/');
require_once $root.'/includes/backend/autoload.php';
$preferencePalettes=json_decode(file_get_contents($root.'/templates/default/css/palettes.json'),true);
$_GET=['page'=>'usercp','subpage'=>'myaccount'];
ob_start();require $root.'/templates/default/inc/stylesheets.php';$html=ob_get_clean();
accountHttpCheck(strpos($html,'components/usercp-myaccount.css?v=')!==false,'MyAccount route loads its component stylesheet with cache invalidation');
accountHttpCheck(strpos($html,'components/myaccount.css')===false,'Retired root account stylesheet is not loaded');
foreach(['templates/default/css/components/usercp-myaccount.css','templates/default/css/characterpanel.css','templates/default/css/global-blue.css','templates/default/css/muex-theme.css'] as $file){$css=file_get_contents($root.'/'.$file);accountHttpCheck(substr_count($css,'{')===substr_count($css,'}'),'Balanced stylesheet blocks: '.$file);}
echo "PASS: $checks account dashboard HTTP and asset checks. Anonymous requests only; no account or game writes.\n";
