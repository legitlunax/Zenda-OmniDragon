<?php
require_once dirname(__DIR__, 2).'/includes/backend/src/Game/CharacterLimits.php';
if(!defined('access')||(access!=='admincp'&&access!=='fixture'))exit;
require_once __DIR__.'/module-config.php';
try{
    if(isset($_POST['save_character'])){
        admincp_require_post();
        $characterSettingsAllowed=\WebEngine\Backend\Security\AdminPolicy::allows((array)config('admins',true),(string)($_SESSION['username']??''),'character','POST');
    }else{
        $characterSettingsAllowed=\WebEngine\Backend\Security\AdminPolicy::allows((array)config('admins',true),(string)($_SESSION['username']??''),'character','GET');
    }
    if(!$characterSettingsAllowed)throw new DomainException('Your role cannot change character settings.');
}catch(Throwable $error){message('error',admincfg_escape($error->getMessage()));return;}
$cfg=loadConfig('characterpanel');
$marketSettings=backend()->config()->xml('marketchar',true)??[];
try{
    $marketCurrencyService=backend()->omniversalSdk()->commerce();
    $marketChoices=[''=>'Select an account currency']+$marketCurrencyService->choices();
}catch(Throwable $error){message('error','Market currency directory is unavailable. Please try again.');return;}
$actions=['addstats'=>'Add Stats','resetstats'=>'Reset Stats','reset'=>'Reset','grandreset'=>'Grand Reset','clearpk'=>'Clear PK','unstick'=>'Unstick','rename'=>'Change Name','classchange'=>'Change Class','clearskilltree'=>'Clear Master Skill Tree'];
$fields=['zen_cost'=>'Zen cost','credit_config'=>'Currency for cost','credit_cost'=>'Credit cost','required_level'=>'Required level','required_master_level'=>'Required master level','required_resets'=>'Required resets','maximum_resets'=>'Maximum resets','max_stats'=>'Maximum stat','minimum_limit'=>'Minimum points','points_reward'=>'Points rewarded','reward_config'=>'Currency for reward','reward_credits'=>'Credits rewarded','map'=>'Destination map','x'=>'Map coordinate X','y'=>'Map coordinate Y'];
$flags=['keep_stats'=>'Keep allocated stats','multiply_points'=>'Multiply points by reset count','clear_inventory'=>'Clear inventory','revert_class'=>'Revert class evolution'];
$maps=(array)($custom['map_list']??[]);$classes=[];
// The class vocabulary owns the published name of a class code, so the
// administration never offers a neutral numeric label as a base class.
$classContent=is_array($custom['character_class']??null)?$custom['character_class']:[];
foreach($classContent as $id=>$data)if((int)$id%16===0||in_array((int)$id,$cfg['classchange']['allowed_classes']??[],true))$classes[(int)$id]=\WebEngine\Backend\Game\CharacterClasses::name((int)$id,$classContent);
$limits=['map'=>255,'x'=>255,'y'=>255,'max_stats'=>\WebEngine\Backend\Game\CharacterLimits::CONFIGURATION_MAXIMUM,'required_level'=>65535,'required_resets'=>65535,'maximum_resets'=>65535];
if(isset($_POST['save_character'])){
    try{
        $next=$cfg;$next['active']=admincfg_bool($_POST['active']??'0','Character panel status');
        foreach($actions as $code=>$label){
            $next['actions'][$code]['active']=admincfg_bool($_POST[$code.'_active']??'0',$label.' status');
            foreach($fields as $field=>$title){
                if(!array_key_exists($field,$cfg['actions'][$code]))continue;
                $value=admincfg_integer($_POST[$code.'_'.$field]??null,$label.' '.$title,0,$code==='clearskilltree'&&$field==='required_level'?400:($limits[$field]??2100000000));
                if($field==='map')admincfg_choice((string)$value,'destination map',array_merge(array_map('strval',array_keys($maps)),[(string)$cfg['actions'][$code][$field]]));
                if(in_array($field,['credit_config','reward_config'],true)){
                    $available=['0'];foreach(backend()->omniversalSdk()->playerCurrencyDirectory()->configurations() as $credit)$available[]=(string)$credit['config_id'];
                    $available[]=(string)$cfg['actions'][$code][$field];admincfg_choice((string)$value,$title,$available);
                }
                $next['actions'][$code][$field]=$value;
            }
            foreach($flags as $field=>$title)if(array_key_exists($field,$cfg['actions'][$code]))$next['actions'][$code][$field]=admincfg_bool($_POST[$code.'_'.$field]??'0',$label.' '.$title);
            if(!empty($next['actions'][$code]['credit_cost'])&&empty($next['actions'][$code]['credit_config']))throw new DomainException($label.': select the currency used for the cost.');
            if(!empty($next['actions'][$code]['reward_credits'])&&empty($next['actions'][$code]['reward_config']))throw new DomainException($label.': select the currency used for the reward.');
        }
        $selected=$_POST['allowed_classes']??[];
        if(!is_array($selected)||!$selected||count($selected)>32)throw new DomainException('Select at least one available base class.');
        $ids=[];foreach($selected as $id)$ids[]= (int)admincfg_choice($id,'base class',array_keys($classes));
        $next['classchange']['allowed_classes']=array_values(array_unique($ids));
        if(array_key_exists('market_active', $_POST)) {
            $marketNext=$marketSettings;
            $marketNext['active']=admincfg_bool($_POST['market_active']??'0','Market availability')?1:0;
            $marketNext['credit_config']=admincfg_choice($_POST['market_credit']??'','market currency',array_keys($marketChoices));
            if($marketNext['active']&&$marketNext['credit_config']==='')throw new DomainException('Select the account currency used by the market.');
            if($marketNext['credit_config']!=='')$marketCurrencyService->currency($marketNext['credit_config']);
            $marketNext['comission']=admincfg_bool($_POST['market_commission']??'0','Market commission')?1:0;
            foreach(['comission_porc'=>100,'precio_min'=>2000000000,'precio_level'=>65535,'precio_reset'=>65535,'precio_mreset'=>65535] as $field=>$max)$marketNext[$field]=admincfg_integer($_POST['market_'.$field]??null,$field,$field==='precio_min'?1:0,$max);
            // Validate both sections and stage the XML before changing either configuration.
            $marketPath=__PATH_MODULE_CONFIGS__.'marketchar.xml';$marketLock=fopen($marketPath.'.lock','c');
            if(!$marketLock)throw new RuntimeException('Could not lock market settings.');
            $marketTemporary=null;
            try{
                if(!flock($marketLock,LOCK_EX))throw new RuntimeException('Could not lock market settings.');
                $xml=simplexml_load_file($marketPath,'SimpleXMLElement',LIBXML_NONET);if(!$xml)throw new RuntimeException('Market settings are unavailable.');
                foreach(['active','credit_config','comission','comission_porc','precio_min','precio_level','precio_reset','precio_mreset'] as $field)$xml->$field=(string)$marketNext[$field];
                $marketTemporary=tempnam(dirname($marketPath),'.market-');
                if($marketTemporary===false||!$xml->asXML($marketTemporary))throw new RuntimeException('Could not stage market settings.');
                backend()->config()->save('characterpanel',$next);
                try{
                    if(!rename($marketTemporary,$marketPath))throw new RuntimeException('Could not save market settings.');
                    $marketTemporary=null;
                }catch(Throwable $error){backend()->config()->save('characterpanel',$cfg);throw $error;}
                backend()->config()->forget('marketchar');
            }finally{
                if(is_string($marketTemporary)&&is_file($marketTemporary))unlink($marketTemporary);
                flock($marketLock,LOCK_UN);fclose($marketLock);
            }
        } else {
            backend()->config()->save('characterpanel',$next);
        }
        $cfg=$next;if(isset($marketNext))$marketSettings=$marketNext;message('success','Character services and market settings saved.');
    }catch(Throwable $error){message('error',admincfg_escape($error->getMessage()));}
}
$serviceInfo=[
    'addstats'=>['fa-plus','Let players allocate points to their character stats.'],
    'resetstats'=>['fa-undo','Return allocated stat points for a fresh build.'],
    'reset'=>['fa-sync','Set progression requirements and rewards for character resets.'],
    'grandreset'=>['fa-star','Configure advanced resets, requirements and rewards.'],
    'clearpk'=>['fa-shield-alt','Set the price and requirements for clearing PK status.'],
    'unstick'=>['fa-map-marker-alt','Choose a safe destination for stuck characters.'],
    'rename'=>['fa-pencil-alt','Configure the cost of changing a character name.'],
    'clearskilltree'=>['fa-sitemap','Set the cost and requirements for resetting master skills.'],
    'classchange'=>['fa-exchange-alt','Let players switch to an available character class.'],
];
$enabled=count(array_filter($cfg['actions'],static fn($service)=>!empty($service['active'])));
echo '<div class="admin-character-services"><header class="character-services-heading"><div><span class="character-services-eyebrow">MODULES / CHARACTER SERVICES</span><h1>Character Services</h1><p>Manage how players upgrade, reset and customize their characters.</p></div><span class="character-services-heading-icon"><i class="fa fa-user" aria-hidden="true"></i></span></header>';
echo '<div class="character-services-summary"><div><span>Character panel</span><strong>'.($cfg['active']?'Enabled':'Disabled').'</strong></div><div><span>Panel services enabled</span><strong>'.$enabled.' <small>/ '.count($actions).'</small></strong></div><div><span>Configuration</span><strong>Costs, requirements & rewards</strong></div><p><i class="fa fa-info-circle" aria-hidden="true"></i> Changes take effect after saving.</p></div>';
echo '<div class="character-services-layout"><aside class="character-services-sidebar"><nav aria-label="Character service settings"><span>SERVICE SETTINGS</span><a href="#character-panel-settings"><i class="fa fa-sliders-h" aria-hidden="true"></i> Panel availability</a>';
foreach($actions as $code=>$label)echo '<a href="#'.($code==='clearskilltree'?'clear-master-skill-tree':'service-'.admincfg_escape($code)).'"><i class="fa '.admincfg_escape($serviceInfo[$code][0]).'" aria-hidden="true"></i>'.admincfg_escape($label).'<span class="character-service-dot'.(!empty($cfg['actions'][$code]['active'])?' is-enabled':'').'" aria-label="'.(!empty($cfg['actions'][$code]['active'])?'Enabled':'Disabled').'"></span></a>';
echo '<a href="#character-market-settings"><i class="fa fa-store" aria-hidden="true"></i> Character Market</a><a href="#available-character-classes"><i class="fa fa-users" aria-hidden="true"></i> Available classes</a></nav><p>Use Save character settings to save every section, including the marketplace.</p></aside><div class="character-services-content">';
echo '<form id="character-services-form" method="post" action="'.admincfg_escape(admincp_base('character')).'">'.csrf_field().'<section class="character-services-panel" id="character-panel-settings"><div class="character-services-panel-title"><i class="fa fa-sliders-h" aria-hidden="true"></i><div><h2>Panel availability</h2><p>Control access to the character panel.</p></div></div><div class="character-services-fields">'.admincfg_field('active','Character panel','Enable or disable all services in the character panel.',admincfg_select('active',['1'=>'Enabled','0'=>'Disabled'],$cfg['active']?'1':'0',false)).'</div></section>';
foreach($actions as $code=>$label){$settings=$cfg['actions'][$code];
    echo '<details id="'.($code==='clearskilltree'?'clear-master-skill-tree':'service-'.admincfg_escape($code)).'" class="admin-config-card admin-config-service character-services-panel"'.(isset($_POST['save_character'])?' open':'').'><summary><i class="fa '.admincfg_escape($serviceInfo[$code][0]).'" aria-hidden="true"></i><div><strong>'.admincfg_escape($label).'</strong><p>'.admincfg_escape($serviceInfo[$code][1]).'</p></div><span class="character-service-status'.(!empty($settings['active'])?' is-enabled':'').'">'.(!empty($settings['active'])?'Enabled':'Disabled').'</span></summary><div class="admin-config-grid character-services-fields">';
    echo admincfg_field($code.'_active','Service status','',admincfg_select($code.'_active',['1'=>'Enabled','0'=>'Disabled'],$settings['active']?'1':'0',false));
    foreach($fields as $field=>$title){if(!array_key_exists($field,$settings))continue;$name=$code.'_'.$field;
        if(in_array($field,['credit_config','reward_config'],true))$control=admincp_credit_select($name,$settings[$field]);
        elseif($field==='map')$control=admincfg_select($name,$maps,$settings[$field]);
        else $control=admincfg_input($name,$settings[$field],'number',['min'=>0,'max'=>$code==='clearskilltree'&&$field==='required_level'?400:($limits[$field]??2100000000),'step'=>1,'required'=>true]);
        echo admincfg_field($name,$title,'',$control);
    }
    foreach($flags as $field=>$title)if(array_key_exists($field,$settings))echo admincfg_field($code.'_'.$field,$title,'',admincfg_select($code.'_'.$field,['1'=>'Yes','0'=>'No'],$settings[$field]?'1':'0',false));
    echo '</div></details>';
}

require __DIR__.'/character-market-settings.php';
echo '<details class="admin-config-card admin-config-service character-services-panel" id="available-character-classes"'.(isset($_POST['save_character'])?' open':'').'><summary><i class="fa fa-users" aria-hidden="true"></i><div><strong>Available classes</strong><p>Choose the base classes available for Change Class.</p></div><span>'.count($cfg['classchange']['allowed_classes']).' selected</span></summary><div class="character-services-fields"><p class="character-class-note">Players must be offline with empty equipment slots. SPK and Season 21 profiles require the entire inventory to be empty. Changing class uses the website base stats and resets skills, quests and master progress.</p><div class="character-services-classes">';
foreach($classes as $id=>$label)echo '<label class="admin-config-class"><input type="checkbox" form="character-services-form" name="allowed_classes[]" value="'.$id.'"'.(in_array($id,$cfg['classchange']['allowed_classes'],true)?' checked':'').'> '.admincfg_escape($label).'</label>';
echo '</div></div></details></form><div class="character-services-save"><div><i class="fa fa-check-circle" aria-hidden="true"></i><span>All character services, market settings & available classes<small>Save your changes to apply these settings.</small></span></div><button type="submit" form="character-services-form" class="btn btn-primary" name="save_character" value="1">Save character settings</button></div>';
echo '</div></div></div>';
echo '<script src="'.admincfg_escape(__BASE_URL__.'admincp/js/character-services.js?v='.filemtime(dirname(__DIR__).'/js/character-services.js')).'" defer></script>';
