<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Actual editor/authentication views, owned catalogs, fake identity/CSRF. No CMS bootstrap or SQL. */
$root=dirname(__DIR__,2);require $root.'/includes/backend/autoload.php';
use WebEngine\Backend\Localization\Catalog;
use WebEngine\Backend\Localization\Editor;
use WebEngine\Backend\Security\AdminPolicy;
$preview=($argv[1]??'')==='--render';if(count($argv)>($preview?2:1))throw new LogicException('Unsupported fixture arguments.');
define('access','admincp');define('__BASE_URL__','https://fixture.invalid/');
$owned=sys_get_temp_dir().'/webengine-languages-ui-'.bin2hex(random_bytes(8));mkdir($owned,0700,true);
define('__PATH_LANGUAGES__',$owned.'/catalogs/');
$checks=0;
function languageCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
function config($key,$return=false){return ['admins'=>['owner'=>100,'moderator'=>1],'server_name'=>'Fixture MU','server_info_season'=>'Season 6'][$key]??null;}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="synthetic-token">';}
function csrf_validate(){return ($_POST['csrf_token']??null)==='synthetic-token';}
function admincp_base($module=''){return __BASE_URL__.'admincp/?module='.$module;}
function message($type,$text){echo '<div class="alert alert-'.htmlspecialchars($type).'">'.$text.'</div>';}
function backend(){return new class{public function services(){return $this;}public function get($id){if($id!=='localization.editor')throw new LogicException('Unexpected service.');return $GLOBALS['editor'];}};}
function isLoggedIn(){return false;}
function mconfig($key){if($key==='active')return true;throw new LogicException('Unexpected module setting.');}
function check_value($value){return $value!==null&&$value!==''&&$value!==false;}
function redirect(...$arguments){throw new LogicException('No redirect expected.');}
function lang($key,$return=false){throw new LogicException('Unexpected legacy error.');}
function languageRender(string $file,string $locale,array $post=[],string $user='owner'):string{
    global $root;$_SESSION=['username'=>$user,'language_display'=>$locale,'mu_js_token'=>str_repeat('a',32)];$_GET=['locale'=>$locale,'group'=>'public'];$_POST=$post;$_SERVER=['REQUEST_METHOD'=>$post?'POST':'GET','REMOTE_ADDR'=>'192.0.2.1'];
    ob_start();try{include $root.'/'.$file;}finally{$html=ob_get_clean();}return $html;
}
function languageDom(string $html):DOMXPath{
    $document=new DOMDocument();$before=libxml_use_internal_errors(true);$document->loadHTML('<!doctype html><meta charset="UTF-8">'.$html,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($before);return new DOMXPath($document);
}
function languagePost(string $html):array{
    $xp=languageDom($html);$form=$xp->query('//form[@method="post"]')->item(0);$post=[];
    foreach($xp->query('.//input|.//textarea',$form) as $node){$name=$node->getAttribute('name');if(preg_match('/^translations\[([a-f0-9]+)\]$/D',$name,$match))$post['translations'][$match[1]]=$node->textContent;elseif($node->getAttribute('type')!=='checkbox')$post[$name]=$node->getAttribute('value');}return $post;
}
function languageCleanup(string $path,string $owner):void{
    $resolved=realpath($path);$base=realpath($owner);if($resolved===false||$base===false||($resolved!==$base&&strpos($resolved,$base.DIRECTORY_SEPARATOR)!==0))throw new LogicException('Cleanup escaped the owned root.');
    foreach(new DirectoryIterator($path) as $item){if($item->isDot())continue;if($item->isDir()&&!$item->isLink())languageCleanup($item->getPathname(),$owner);else unlink($item->getPathname());}rmdir($path);
}
function languagePreview(string $name,string $locale,string $html,bool $admin):void{
    global $root,$owned;
    $files=$admin?['admincp/css/style.min.css','admincp/css/components/shared.css','admincp/css/components/admin-configuration.css','admincp/css/components/admin-palette.css','admincp/css/components/admin-languages.css']:['templates/default/css/vendor/bootstrap-3.4.1.css','templates/default/css/auth-gaming.css','templates/default/css/components/localization.css'];
    $head='';foreach($files as $file)$head.='<link rel="stylesheet" href="file:///'.str_replace('\\','/',$root.'/'.$file).'">';
    $script=$admin?'<script>'.file_get_contents($root.'/admincp/js/languages.js').'</script>':'';
    // Preview never submits to a CMS or calls its session endpoint.
    $html=preg_replace('~<script\b[^>]*src=[^>]*>.*?</script>~s','',$html);
    file_put_contents($owned.'/'.$name.'.html','<!doctype html><html lang="'.Catalog::locales()[$locale][2].'"><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'.$head.'<body class="'.($admin?'admincp-compact':'').'"><main style="max-width:1200px;margin:20px auto;padding:0 14px">'.$html.'</main>'.$script.'<script>document.addEventListener("submit",function(e){e.preventDefault();});</script></body></html>');
}
try{
    $source=new Catalog($root.'/includes/languages');
    foreach(['en','es','ru','cn','ja','vi','pt','hi'] as $locale){
        mkdir(__PATH_LANGUAGES__.$locale,0700,true);file_put_contents(__PATH_LANGUAGES__.$locale.'/language.php','<?php $lang=[];');
        file_put_contents(__PATH_LANGUAGES__.$locale.'/interface.json',json_encode($source->installed($locale),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    }
    $catalog=Catalog::runtime();$editor=new Editor($catalog);
    foreach(['en','es','ru','cn','ja','vi','pt','hi'] as $locale){
        $html=languageRender('admincp/modules/phrases.php',$locale);$xp=languageDom($html);
        languageCheck($xp->query('//nav[@aria-label="Website languages"]/a')->length===8,'All eight installed languages are selectable: '.$locale);
        languageCheck($xp->query('//textarea[@lang="'.Catalog::locales()[$locale][2].'"]')->length===30,'Editor renders the selected script and bounded page: '.$locale);
        languageCheck($xp->query('//form[@method="post"]//input[@name="csrf_token"]')->length===1&&$xp->query('//input[@name="language_editor_complete"]')->length===1,'No-JS save carries CSRF and complete form marker: '.$locale);
        languageCheck(strpos($html,'machine assisted')!==false,'Translation provenance is visible: '.$locale);
        if($preview&&in_array($locale,['ja','hi'],true))languagePreview('admin-'.$locale,$locale,$html,true);
        foreach(['login','register'] as $module){
            $view=languageRender('modules/'.$module.'.php',$locale);$dom=languageDom($view);
            languageCheck($dom->query('//h1')->item(0)->textContent===$catalog->group($module,$locale)['title'],'Actual '.$module.' title uses the shared catalog: '.$locale);
            languageCheck($dom->query('//form[@method="post"]')->length===1&&$dom->query('//input[@name="csrf_token"]')->length===1,'Localized '.$module.' preserves form and security controls: '.$locale);
            if($preview&&$module==='login')languagePreview('login-'.$locale,$locale,$view,false);
        }
    }
    $html=languageRender('admincp/modules/phrases.php','ja');$post=languagePost($html);$id=array_key_first($post['translations']);$post['translations'][$id].=' [reviewed]';
    $saved=languageRender('admincp/modules/phrases.php','ja',$post);
    languageCheck(strpos($saved,'Translations saved.')!==false&&count(Catalog::flatten($catalog->overrides('ja')))===1,'Actual owner POST saves only the changed phrase to an owned data file');
    $version=$catalog->revision('ja');$stale=languageRender('admincp/modules/phrases.php','ja',$post);
    languageCheck(strpos($stale,'changed after this page')!==false&&$catalog->revision('ja')===$version,'Stale form cannot overwrite newer data');
    $post=languagePost($saved);$post['translations'][$id]='<script>alert(1)</script>';
    $invalid=languageRender('admincp/modules/phrases.php','ja',$post);
    languageCheck(strpos($invalid,'original HTML tags')!==false&&strpos($invalid,'&lt;script&gt;alert(1)&lt;/script&gt;')!==false&&strpos($invalid,'Current saved text:')!==false,'Unsafe draft is escaped and retained for review');
    languageCheck($catalog->revision('ja')===$version,'Invalid edit leaves all saved translations unchanged');
    $post=languagePost($saved);$post['csrf_token']='invalid';$blocked=languageRender('admincp/modules/phrases.php','ja',$post);
    languageCheck(strpos($blocked,'Invalid CSRF token')!==false&&$catalog->revision('ja')===$version,'Invalid CSRF never writes');
    $post=languagePost($saved);unset($post['language_editor_complete']);$blocked=languageRender('admincp/modules/phrases.php','ja',$post);
    languageCheck(strpos($blocked,'form is incomplete')!==false&&$catalog->revision('ja')===$version,'Truncated forms never save partial data');
    $readonly=languageRender('admincp/modules/phrases.php','hi',[],'moderator');$dom=languageDom($readonly);
    languageCheck($dom->query('//textarea[@readonly]')->length===30&&$dom->query('//button[@type="submit" and contains(.,"Save")]')->length===0,'Staff can browse but receive no translation write controls');
    $blocked=languageRender('admincp/modules/phrases.php','ja',languagePost($saved),'moderator');
    languageCheck(strpos($blocked,'Owner access is required')!==false&&$catalog->revision('ja')===$version,'Direct nonowner POST is denied by the module');
    languageCheck(!AdminPolicy::allows(config('admins'),'moderator','phrases','POST')&&AdminPolicy::allows(config('admins'),'moderator','phrases','GET'),'Central authorization allows staff reads and rejects writes');
    $post=languagePost($saved);$post['reset']=[$id=>'1'];$restored=languageRender('admincp/modules/phrases.php','ja',$post);
    languageCheck(strpos($restored,'Translations saved.')!==false&&Catalog::flatten($catalog->overrides('ja'))===[],'Restore bundled text removes the override');
    echo 'PASS: '.$checks.' actual language editor/authentication UI and save checks. Owned catalogs; no SQL or HTTP.'.PHP_EOL;
    if($preview)echo 'PREVIEW: '.$owned.PHP_EOL;
}finally{if(!$preview)languageCleanup($owned,$owned);}
