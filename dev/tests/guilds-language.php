<?php
if(PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root=dirname(__DIR__, 2);
define('__PATH_CLASSES__',$root.'/includes/classes/');
define('__PATH_LANGUAGES__',$root.'/includes/languages/');
define('__BASE_URL__','http://localhost/');
define('__PATH_API__','http://localhost/api/');
// Execute only the native path declarations and flag helper, not the installed bootstrap.
define('__PATH_TEMPLATES__',$root.'/templates/');
$config=['website_template'=>'default'];
$bootstrap=file_get_contents($root.'/includes/webengine.php');
$paths=substr($bootstrap,strpos($bootstrap,'# Template Paths'));
eval(substr($paths,0,strpos($paths,'# Handler Instance')));
$functions=file_get_contents($root.'/includes/functions.php');
$flagHelper=substr($functions,strpos($functions,'function getCountryFlag('));
eval(substr($flagHelper,0,strpos($flagHelper,'function returnMapName(')));
define('access','index');
require_once __PATH_CLASSES__.'class.guildslanguage.php';
require_once __PATH_CLASSES__.'class.handler.php';
$checks=0;
function verifyGuildLanguage($ok,$name) { global $checks; if(!$ok) throw new RuntimeException($name); ++$checks; echo "OK: $name\n"; }
function loadModuleConfigs($name) {}
function mconfig($name) { return true; }
function config($name,$return=true) { return true; }
function check_value($value) { return is_string($value) && $value!==''; }
function loadCache($name) { return $name==='character_country.cache' ? array('Master'=>'AR','Player'=>'BR') : array(); }
function loadConfig($name) { return array('max_members'=>40); }
// The profile now reads admission settings; this remains an isolated render test.
class Connection {
    public static function Database($name) { return new GuildLanguageTestDatabase(); }
}
class GuildLanguageTestDatabase {
    public function query_fetch($sql, $args) { return array(array('Admission'=>'open', 'Members'=>2)); }
}
class NewRankings {
    public function findPositions($name, $guild=false) { return array(); }
}
function backend(){return new class { public function services(){return $this;}public function get($id){if($id==='rankings.reader')return new NewRankings();if($id==='public.profiles')return new class {public function guild($name,$members){return ['Admission'=>'open','Members'=>$members,'Capacity'=>40];}};throw new RuntimeException('Unexpected fixture service');} };}
function lang($key,$return=true) { return 'Profile unavailable'; }
function message($type,$text) { throw new RuntimeException($text); }
class weProfiles {
    public static $fixture=array(0,'testeGG', 'BBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBB',42,'Master','<script>player notice</script>','Master-128,Player-0','Alliance');
    public function setType($type) {}
    public function setRequest($request) {}
    public function data() { return self::$fixture; }
}
$handler=new Handler();
$loader=new ReflectionMethod('Handler','_loadLanguagePhrases'); $loader->setAccessible(true);
$english=require __PATH_LANGUAGES__.'en/guilds.php';
foreach(array('en','es','pt') as $language) {
    $catalog=require __PATH_LANGUAGES__.$language.'/guilds.php';
    verifyGuildLanguage(array_keys($catalog)===array_keys($english),'Complete catalog: '.$language);
    $loader->invoke($handler,$language);
    verifyGuildLanguage(GuildsLanguage::text('Crear mi guild')===$catalog['Crear mi guild'],'Uses native WebEngine language loader: '.$language);
    $_GET=array('req'=>'testeGG');
    ob_start(); include $root.'/modules/profile/guild.php'; $html=ob_get_clean();
    verifyGuildLanguage(strpos($html,htmlspecialchars($catalog['Perfil de guild'],ENT_QUOTES,'UTF-8'))!==false,'Public profile heading: '.$language);
    verifyGuildLanguage(strpos($html,htmlspecialchars($catalog['Buscar personaje…'],ENT_QUOTES,'UTF-8'))!==false,'Public profile search: '.$language);
    verifyGuildLanguage(strpos($html,json_encode($catalog['{visible} de {total} miembros']))!==false,'Live filtered counter: '.$language);
    verifyGuildLanguage(strpos($html,'&lt;script&gt;player notice&lt;/script&gt;')!==false,'Player-authored text escaped, not translated: '.$language);
    verifyGuildLanguage(strpos($html,'http://localhost/profile/guild/req/Alliance/')!==false,'Alliance profile links preserved: '.$language);
    foreach(['ar','br'] as $country) {
        verifyGuildLanguage(strpos($html,'http://localhost/templates/default/img/flags/'.$country.'.gif')!==false,'Guild country flag uses template: '.$country.' '.$language);
        verifyGuildLanguage(is_file(__PATH_TEMPLATE_ROOT__.'img/flags/'.$country.'.gif'),'Guild flag asset exists: '.$country.' '.$language);
    }
}
verifyGuildLanguage(__PATH_IMG__===__PATH_TEMPLATE_IMG__,'Shared images use the selected template');
verifyGuildLanguage(getCountryFlag()==='http://localhost/templates/default/img/flags/default.gif','Default flag uses template');
foreach(['online','offline'] as $status) {
    verifyGuildLanguage(constant('__PATH_'.strtoupper($status).'_STATUS__')==='http://localhost/templates/default/img/'.$status.'.png','Status image uses template: '.$status);
    verifyGuildLanguage(is_file(__PATH_TEMPLATE_ROOT__.'img/'.$status.'.png'),'Status image asset exists: '.$status);
}
$GLOBALS['lang']['guilds']=array();
verifyGuildLanguage(GuildsLanguage::text('Buscar por nombre')==='Search by name','English fallback for other website languages');
echo "$checks language/profile checks passed.\n";
