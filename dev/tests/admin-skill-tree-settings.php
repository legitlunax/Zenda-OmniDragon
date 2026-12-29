<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);
require $root.'/includes/backend/autoload.php';
require_once dirname(__DIR__).'/fixtures/currency-directory-sdk.php';
define('access','admincp');define('__BASE_URL__','https://fixture.invalid/');
$fixture=__DIR__.'/runtime-skill-tree-'.bin2hex(random_bytes(6));mkdir($fixture);mkdir($fixture.'/modules');
define('__PATH_CONFIGS__',$fixture.'/');define('__PATH_MODULE_CONFIGS__',$fixture.'/modules/');
$repository=new \WebEngine\Backend\Config\Repository($fixture);
$role=100;$validCsrf=true;$messages=[];$checks=0;
function config($key,$return=false){return $key==='admins'?['Staff'=>$GLOBALS['role'],'Owner'=>100]:false;}
function backend(){return new class{
    public function omniversalSdk(){return currencyDirectoryFixtureSdk(static function(){return (new CreditSystem())->showConfigs();});}
    public function config(){return $GLOBALS['repository'];}
    public function connections(){return new class{public function get($n){return new class{
        public function query_fetch($q,$p=[]){return [];}
        public function query_fetch_single($q,$p=[]){return null;}
        public function fetchAllOrFail($q,$p=[]){
            if(strpos($q,'sys.columns')!==false){
                return [
                    ['name'=>'Ruud','type'=>'int','precision'=>10,'scale'=>0,'computed'=>0,'identity_col'=>0,'nullable'=>0,'default_id'=>0],
                    ['name'=>'AccountID','type'=>'varchar','precision'=>10,'scale'=>0,'computed'=>0,'identity_col'=>0,'nullable'=>0,'default_id'=>0],
                ];
            }
            return [['config_id'=>4,'config_title'=>'Ruud Coin','config_database'=>'MuOnline','config_table'=>'CashShopData','config_credits_col'=>'Ruud','config_user_col'=>'AccountID','config_user_col_id'=>'username','config_checkonline'=>0]];
        }
        public function fetchOneOrFail($q,$p=[]){return null;}
    };}};}
};}
function csrf_validate(){return $GLOBALS['validCsrf'];}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture-only">';}
function message($kind,$text){$GLOBALS['messages'][]=[$kind,$text];}
function admincp_base($module=''){return __BASE_URL__.'admincp/?module='.$module;}
function admin_players_workspace_url($view){return admincp_base('players&view='.$view);}
function loadConfig($name){return $GLOBALS['repository']->json($name);}
class CreditSystem{public function showConfigs(){return [['config_id'=>1,'config_title'=>'Coins <script>literal</script>']];}}
require $root.'/admincp/inc/skill-tree-settings.php';
function skillCheck($ok,$label){if(!$ok)throw new RuntimeException('FAIL: '.$label);$GLOBALS['checks']++;}
function skillRender(array $post=[],bool $standalone=false):string{
    $_POST=$post;$_SERVER['REQUEST_METHOD']=$post?'POST':'GET';$GLOBALS['messages']=[];
    ob_start();admin_skill_tree_settings(admin_players_workspace_url('services'),$standalone);return ob_get_clean();
}
function skillDom($html):DOMXPath{$document=new DOMDocument();libxml_use_internal_errors(true);$document->loadHTML('<meta charset="utf-8">'.$html);libxml_clear_errors();return new DOMXPath($document);}
try{
    $_SESSION=['username'=>'Staff'];
    $path=$fixture.'/modules/usercp.clearskilltree.xml';
    file_put_contents($path,'<?xml version="1.0"?><settings><active>1</active><zen_cost>1000000</zen_cost><credit_config>0</credit_config><credit_cost>0</credit_cost><required_level>400</required_level><required_master_level>1</required_master_level><extension>keep</extension></settings>');
    $repository->save('characterpanel',json_decode(file_get_contents($root.'/includes/config/characterpanel.json'),true));
    $repository->save('webengine',['SQL_DB_NAME'=>'MuOnline']);
    copy($root.'/includes/config/modules/marketchar.xml', $fixture.'/modules/marketchar.xml');
    $before=file_get_contents($path);$html=skillRender();$dom=skillDom($html);
    skillCheck(file_get_contents($path)===$before,'GET does not write configuration.');
    skillCheck($dom->query('//details[@id="clear-master-skill-tree"]//form[@method="post"]')->length===1,'Service has a separate POST form.');
    skillCheck($dom->query('//input[@name="csrf_token"]')->length===1,'Service retains CSRF protection.');
    skillCheck($dom->query('//input[@name="setting_5" and @max="400"]')->length===1,'Regular level requirement remains capped at 400.');
    skillCheck(strpos($html,'<script>')===false,'Currency labels are escaped.');
    $post=['save_skill_tree'=>'1','setting_1'=>'0','setting_2'=>'25000','setting_3'=>'1','setting_4'=>'50','setting_5'=>'350','setting_6'=>'25'];
    $jsonBefore=file_get_contents($fixture.'/characterpanel.json');skillRender($post);
    $saved=$repository->xml('usercp.clearskilltree');
    skillCheck($saved['active']==='0'&&$saved['zen_cost']==='25000'&&$saved['credit_cost']==='50'&&$saved['required_master_level']==='25','Service saves status, costs and master requirements to existing XML.');
    skillCheck($saved['extension']==='keep','Saving preserves unrelated XML settings.');
    skillCheck(file_get_contents($fixture.'/characterpanel.json')===$jsonBefore,'Skill tree save leaves other character services untouched.');
    $savedBytes=file_get_contents($path);
    foreach([['setting_5','401'],['setting_6','-1'],['setting_3','999'],['setting_3','0'],['setting_1','yes'],['setting_2',[]]] as [$field,$value]){
        $invalid=$post;$invalid[$field]=$value;skillRender($invalid);
        skillCheck(file_get_contents($path)===$savedBytes&&$GLOBALS['messages'][0][0]==='error','Invalid settings reject before writing: '.$field);
    }
    $validCsrf=false;skillRender($post);$validCsrf=true;
    skillCheck(file_get_contents($path)===$savedBytes&&$messages[0][0]==='error','Invalid CSRF cannot write settings.');
    $role=1;skillRender($post);$role=100;
    skillCheck(file_get_contents($path)===$savedBytes&&$messages[0][0]==='error','Moderator cannot mutate service settings.');
    $legacy=$post;unset($legacy['save_skill_tree']);$legacy['submit_changes']='1';$legacy['setting_6']='30';skillRender($legacy,true);
    skillCheck($repository->xml('usercp.clearskilltree')['required_master_level']==='30','Legacy module submit uses the same configuration and refreshes cache.');
    $_POST=[];$_SERVER['REQUEST_METHOD']='GET';$custom=['map_list'=>[0=>'Lorencia'],'character_class'=>[0=>['Wizard'],16=>['Knight'],32=>['Elf'],48=>['Gladiator']]];
    ob_start();require $root.'/admincp/inc/player-services.php';$integrated=ob_get_clean();$dom=skillDom($integrated);
    skillCheck($dom->query('//details[@id="clear-master-skill-tree"]')->length===1,'Character Services includes the Clear Master Skill Tree option.');
    skillCheck($dom->query('//form//form')->length===0&&$dom->query('//button[@name="save_character"]')->length===1,'Integrated forms do not nest or replace existing character saves.');
    skillCheck($dom->query('//details[@id="clear-master-skill-tree"]//select[@name="clearskilltree_active"]')->length===1&&$dom->query('//button[@name="save_skill_tree"]')->length===0,'Master skill settings belong to the native character form with one save button.');
    $all=['save_character'=>'1'];
    foreach($dom->query('//form[@id="character-services-form"]//input[@name]|//form[@id="character-services-form"]//select[@name]') as $control){
        $name=$control->getAttribute('name');
        if($control->getAttribute('type')==='checkbox'){if($control->hasAttribute('checked'))$all['allowed_classes'][]=$control->getAttribute('value');continue;}
        if($control->tagName==='select'){$options=$dom->query('./option[@selected]',$control);$all[$name]=$options->length?$options->item(0)->getAttribute('value'):$dom->query('./option',$control)->item(0)->getAttribute('value');}
        else $all[$name]=$control->getAttribute('value');
    }
    $legacyBytes=file_get_contents($path);
    $all['clearskilltree_zen_cost']='12345';$all['clearskilltree_required_master_level']='20';
    $_POST=$all;$_SERVER['REQUEST_METHOD']='POST';$messages=[];
    ob_start();require $root.'/admincp/inc/player-services.php';ob_end_clean();
    $native=$repository->json('characterpanel');
    skillCheck($native['actions']['clearskilltree']['zen_cost']===12345&&$native['actions']['clearskilltree']['required_master_level']===20,'One save persists native master skill settings with all character services.');
    skillCheck(file_get_contents($path)===$legacyBytes,'Native save does not depend on or modify the legacy XML configuration.');
    $nativeBytes=file_get_contents($fixture.'/characterpanel.json');
    foreach(['level','csrf','role'] as $failure){
        $_POST=$all;if($failure==='level')$_POST['clearskilltree_required_level']='401';
        $validCsrf=$failure!=='csrf';$role=$failure==='role'?1:100;$messages=[];
        ob_start();require $root.'/admincp/inc/player-services.php';ob_end_clean();
        skillCheck(file_get_contents($fixture.'/characterpanel.json')===$nativeBytes&&$messages[0][0]==='error','Native settings reject invalid '.$failure.' before any save.');
    }
    $validCsrf=true;$role=100;
}finally{
    foreach(glob($fixture.'/modules/*')?:[] as $file)unlink($file);rmdir($fixture.'/modules');
    foreach(glob($fixture.'/*')?:[] as $file)unlink($file);rmdir($fixture);
}
echo "PASS: $checks integrated skill tree settings checks. Isolated XML/JSON fixtures; no live configuration or game writes.\n";
