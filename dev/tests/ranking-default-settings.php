<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Real settings controller and repository; isolated XML, no SQL or HTTP. */
$root=dirname(__DIR__,2);
require_once $root.'/includes/backend/autoload.php';
define('access','fixture');define('__BASE_URL__','https://fixture.invalid/');
$fixture=sys_get_temp_dir().'/zendamu-ranking-default-'.bin2hex(random_bytes(8));
if(!mkdir($fixture)||!mkdir($fixture.'/modules'))throw new RuntimeException('Cannot create fixture.');
define('__PATH_MODULE_CONFIGS__',$fixture.'/modules/');
$path=__PATH_MODULE_CONFIGS__.'newrankings.xml';
$repository=new WebEngine\Backend\Config\Repository($fixture);
$checks=0;$csrf=true;$messages=[];$mconfig=[];
$rankings=new class{
    public bool $broken=false;
    public array $visible=['levels','hall-of-fame','hall-of-honor'];
    public function rankingVisible($slug,$castle=false){return $slug==='castlesiege'?$castle:in_array($slug,$this->visible,true);}
    public function loadAll(){if($this->broken)throw new RuntimeException('Fixture unavailable.');return [['slug'=>'levels','title'=>'Levels <script>'],['slug'=>'guilds','title'=>'Hidden guilds'],['slug'=>'bad/slug','title'=>'Invalid']];}
};
function backend(){return new class{
    public function config(){return $GLOBALS['repository'];}
    public function services(){return $this;}
    public function get($id){if($id!=='rankings.reader')throw new RuntimeException('Unexpected service.');return $GLOBALS['rankings'];}
    public function legacyEnabled($module){return true;}
};}
function loadConfig($module){return ['active'=>1];}
function loadModuleConfigs($module){$GLOBALS['mconfig']=backend()->config()->xml($module)??[];}
function mconfig($key){return $GLOBALS['mconfig'][$key]??null;}
function csrf_validate(){return $GLOBALS['csrf'];}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture">';}
function message($type,$text){$GLOBALS['messages'][]=[$type,$text];}
function defaultCheck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL: '.$label);++$GLOBALS['checks'];}
function defaultRender(array $post=[]):string{
    $_POST=$post;$_SERVER['REQUEST_METHOD']=$post?'POST':'GET';$GLOBALS['messages']=[];
    ob_start();try{require $GLOBALS['root'].'/admincp/modules/mconfig/newrankings.php';return ob_get_clean();}catch(Throwable $error){ob_end_clean();throw $error;}
}
function defaultDom(string $html):DOMXPath{
    $dom=new DOMDocument();$old=libxml_use_internal_errors(true);$dom->loadHTML('<!doctype html>'.$html);libxml_clear_errors();libxml_use_internal_errors($old);return new DOMXPath($dom);
}
function defaultPost($selection):array{return ['submit_changes'=>'1','setting_1'=>'1','setting_2'=>$selection,'settings_revision'=>hash_file('sha256',$GLOBALS['path'])];}
function defaultSeed(string $xml):void{file_put_contents($GLOBALS['path'],$xml);$GLOBALS['repository']->forget('newrankings');}
try{
    defaultSeed('<settings><active>1</active><default_ranking>deleted</default_ranking><extension>keep</extension></settings>');
    $before=file_get_contents($path);$html=defaultRender();$dom=defaultDom($html);
    defaultCheck(file_get_contents($path)===$before,'GET is read-only.');
    defaultCheck(strpos($html,'disabled, hidden, renamed, or deleted')!==false,'Stale defaults have recovery guidance.');
    defaultCheck($dom->query('//select[@name="setting_2"]/option[@selected and @value=""]')->length===1,'Stale default selects usable Overview.');
    defaultCheck($dom->query('//select[@name="setting_2"]/option[@disabled]')->length===0,'No disabled selected placeholder traps the form.');
    foreach(['hall-of-fame','hall-of-honor','castlesiege','levels'] as $slug)defaultCheck($dom->query('//select[@name="setting_2"]/option[@value="'.$slug.'"]')->length===1,'Lists available '.$slug.'.');
    defaultCheck($dom->query('//option[@value="guilds" or @value="bad/slug"]')->length===0,'Hidden and malformed pages are excluded.');
    defaultCheck($dom->query('//script')->length===0&&strpos($html,'&lt;script&gt;')!==false,'Titles are escaped.');
    defaultCheck($dom->query('//form//input[@name="csrf_token"]')->length===1,'CSRF field remains present.');
    foreach(['levels','','hall-of-fame','hall-of-honor','castlesiege','levels'] as $slug){
        $html=defaultRender(defaultPost($slug));$saved=simplexml_load_file($path);$dom=defaultDom($html);
        defaultCheck((string)$saved->default_ranking===$slug,'Persists '.$slug.'.');
        defaultCheck($dom->query('//select[@name="setting_2"]/option[@selected and @value="'.$slug.'"]')->length===1,'Same response reloads '.$slug.' instead of cached previous value.');
        defaultCheck((string)$saved->extension==='keep','Preserves unrelated XML nodes.');
    }
    foreach([[],null,'deleted','guilds','../levels',"levels\0"] as $invalid){
        $before=file_get_contents($path);defaultRender(defaultPost($invalid));defaultCheck(file_get_contents($path)===$before,'Invalid or missing selection cannot overwrite settings.');
    }
    $post=defaultPost('levels');unset($post['setting_2']);$before=file_get_contents($path);defaultRender($post);defaultCheck(file_get_contents($path)===$before,'Omitted selection is rejected.');
    $post=defaultPost('levels');$csrf=false;defaultRender($post);$csrf=true;defaultCheck(file_get_contents($path)===$before,'Invalid CSRF cannot save.');
    $post=defaultPost('levels');$post['settings_revision']=str_repeat('0',64);defaultRender($post);defaultCheck(file_get_contents($path)===$before,'Stale tab cannot overwrite newer settings.');
    $post=defaultPost('levels');unset($post['settings_revision']);defaultRender($post);defaultCheck(file_get_contents($path)===$before,'Old form must reload before saving.');
    $post=defaultPost('levels');$rankings->visible=['hall-of-fame'];defaultRender($post);defaultCheck(file_get_contents($path)===$before,'Page disabled after opening form is rejected on submit.');
    $rankings->visible=['levels','hall-of-fame','hall-of-honor'];
    $rankings->broken=true;$html=defaultRender();defaultCheck(($messages[0][0]??'')==='warning'&&defaultDom($html)->query('//select[@name="setting_2"]/option[@value=""]')->length===1,'Definition failure leaves recovery available.');
    defaultRender(defaultPost(''));defaultCheck((string)simplexml_load_file($path)->default_ranking==='','Can save Overview while definition loading is unavailable.');$rankings->broken=false;
    defaultSeed('<settings><extension>keep</extension><active>0</active><active>1</active><default_ranking>deleted</default_ranking><default_ranking>levels</default_ranking></settings>');
    defaultRender(defaultPost('levels'));$saved=simplexml_load_file($path);
    defaultCheck(count($saved->active)===1&&count($saved->default_ranking)===1,'Duplicate legacy nodes repaired on explicit save.');
    defaultSeed('<settings><active>1</active><extension>keep</extension></settings>');defaultRender(defaultPost('levels'));
    defaultCheck((string)simplexml_load_file($path)->default_ranking==='levels','Missing default node is restored on save.');
    defaultSeed('<settings><active>1</active><default_ranking/></settings>');
    defaultCheck(defaultDom(defaultRender())->query('//select[@name="setting_2"]/option[@value="" and @selected]')->length===1,'Empty XML array representation renders without warnings.');
    $post=defaultPost('levels');$post['setting_1']='0';defaultRender($post);$saved=simplexml_load_file($path);
    defaultCheck((string)$saved->active==='0'&&(string)$saved->default_ranking==='levels','Disabling module preserves chosen default.');
    echo 'PASS: '.$checks." default ranking settings checks; isolated XML, real controller and repository, no live SQL.\n";
}finally{
    foreach(glob($fixture.'/modules/*')?:[] as $file)if(is_file($file))unlink($file);
    rmdir($fixture.'/modules');rmdir($fixture);
}