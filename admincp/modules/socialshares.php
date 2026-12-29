<?php
require_once dirname(__DIR__).'/inc/module-workspace.php';
if(defined('__PATH_ADMINCP_MODULES__')&&empty($GLOBALS['admin_module_workspace_rendering'])){adminmodules_render('socialshares');return;}
if(!defined('access'))exit;
require_once dirname(__DIR__).'/inc/module-config.php';
use WebEngine\Backend\SocialSharing\Campaigns;
$socialConfig=Campaigns::normalize(backend()->config()->json('socialshares'));
$socialEscape=static function($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');};
$socialString=static function($value){return is_string($value)?trim($value):'';};
if(isset($_POST['save_social'])){
    try{
        admincp_require_post();
        if(!is_array($_POST['campaigns']??null)||count($_POST['campaigns'])>12)throw new Exception('Configure up to 12 campaigns.');
        $rewardInput=$_POST['reward_points']??(string)($socialConfig['reward_points']??Campaigns::DEFAULT_REWARD_POINTS);
        $reward=is_string($rewardInput)?filter_var($rewardInput,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>Campaigns::MAX_REWARD_POINTS]]):false;
        if($reward===false)throw new Exception('Reward coins must be a whole number between 1 and '.Campaigns::MAX_REWARD_POINTS.'.');
        $updated=['active'=>admincfg_bool($_POST['social_active']??'0','Social sharing status'),'reward_points'=>$reward,'campaigns'=>[]];
        foreach($_POST['campaigns'] as $row){
            if(!is_array($row))throw new Exception('Invalid campaign fields.');
            $id=$socialString($row['id']??'');if($id==='')continue;
            $campaign=['id'=>$id,'title'=>$socialString($row['title']??''),'url'=>$socialString($row['url']??''),'active'=>admincfg_bool($row['active']??'0','Campaign status'),'posts'=>[]];
            foreach(Campaigns::PLATFORMS as $platform=>$definition){
                $post=$row['posts'][$platform]??[];if(!is_array($post))throw new Exception('Invalid prepared post.');
                $text=[];foreach(['en','es','pt'] as $language)$text[$language]=$socialString($post['text'][$language]??'');
                $campaign['posts'][$platform]=['active'=>admincfg_bool($post['active']??'0','Prepared post status'),'text'=>$text,'asset_url'=>$socialString($post['asset_url']??'')];
            }
            $updated['campaigns'][]=$campaign;
        }
        Campaigns::validate($updated);backend()->config()->save('socialshares',$updated);$socialConfig=$updated;
        backend()->logger()->audit('social-sharing.configure',(string)$_SESSION['username'],'socialshares',['campaigns'=>count($updated['campaigns']),'enabled'=>$updated['active'],'reward_points'=>$reward]);
        message('success','Prepared posts saved. Existing 24-hour cooldowns are preserved.');
    }catch(Throwable $error){message('error',admincp_e($error->getMessage()));}
}
$socialRows=$socialConfig['campaigns'];
$communityCurrency='Community currency';
try{$communityCurrency=backend()->services()->get('community.rewards')->pointsName();}catch(Throwable $error){message('error',admincp_e($error->getMessage()));}
if(count($socialRows)<12){
    $blank=['id'=>'','title'=>'','url'=>'https://example.com/','active'=>false,'posts'=>[]];
    $example=$socialConfig['campaigns'][0]['posts']??[];
    foreach(Campaigns::PLATFORMS as $platform=>$definition)$blank['posts'][$platform]=['active'=>false,'text'=>$example[$platform]['text']??['en'=>'Join us on MU Online! #MuOnline','es'=>'¡Únete a MU Online! #MuOnline','pt'=>'Venha para o MU Online! #MuOnline'],'asset_url'=>''];
    $socialRows[]=$blank;
}
?>
<h1 class="page-header">Community Rewards — Social Sharing</h1>
<p>Players receive the configured <strong>reward coins per platform every 24 hours</strong> when they confirm sharing. This uses goodwill; opening a share link does not verify a published post. Cooldowns follow the account across browsers and apply to every campaign on the same platform.</p>
<p>Reddit opens a prepared link submission. Facebook offers the caption for copying; X, WhatsApp and Telegram open prepared messages. Optional HTTPS media links provide artwork for the post.</p>
<form method="post" action="">
    <?php echo csrf_field(); ?>
    <div class="form-group"><label for="social-active">Social sharing rewards</label><select id="social-active" class="form-control" name="social_active"><option value="1" <?php echo $socialConfig['active']?'selected':''; ?>>Enabled</option><option value="0" <?php echo !$socialConfig['active']?'selected':''; ?>>Disabled</option></select></div>
    <div class="form-group"><label for="social-reward-points">Reward (<?php echo $socialEscape($communityCurrency); ?>)</label><input id="social-reward-points" class="form-control" type="number" name="reward_points" min="1" max="<?php echo Campaigns::MAX_REWARD_POINTS; ?>" step="1" required value="<?php echo (int)($socialConfig['reward_points']??Campaigns::DEFAULT_REWARD_POINTS); ?>"><small>Awarded to the currency selected in <a href="<?php echo admincp_base(); ?>?module=voteshop">Community Rewards settings</a>. Existing cooldowns and historical amounts are preserved.</small></div>
    <?php foreach($socialRows as $index=>$campaign):$prefix='campaigns['.$index.']'; ?>
    <div class="card"><div class="card-body"><h2><?php echo $campaign['id']===''?'Add campaign':$socialEscape($campaign['title']); ?></h2>
        <div class="form-group"><label for="social-id-<?php echo $index; ?>">Campaign ID</label><input id="social-id-<?php echo $index; ?>" class="form-control" name="<?php echo $prefix; ?>[id]" value="<?php echo $socialEscape($campaign['id']); ?>" maxlength="64" pattern="[a-z0-9][a-z0-9_-]*"><small>Leave blank to omit this row. Changing IDs or captions does not reset platform cooldowns.</small></div>
        <div class="form-group"><label for="social-title-<?php echo $index; ?>">Campaign title</label><input id="social-title-<?php echo $index; ?>" class="form-control" name="<?php echo $prefix; ?>[title]" value="<?php echo $socialEscape($campaign['title']); ?>" maxlength="120"></div>
        <div class="form-group"><label for="social-url-<?php echo $index; ?>">Public server link</label><input id="social-url-<?php echo $index; ?>" class="form-control" type="url" name="<?php echo $prefix; ?>[url]" value="<?php echo $socialEscape($campaign['url']); ?>"><small>Use the production URL; this link is included in every prepared caption.</small></div>
        <div class="form-group"><label><input type="checkbox" name="<?php echo $prefix; ?>[active]" value="1" <?php echo $campaign['active']?'checked':''; ?>> Enable this campaign</label></div>
        <?php foreach(Campaigns::PLATFORMS as $platform=>$definition):$post=$campaign['posts'][$platform]??['active'=>false,'text'=>[]];$postPrefix=$prefix.'[posts]['.$platform.']'; ?>
        <details><summary><?php echo $socialEscape($definition[0]); ?> — prepared post</summary>
            <div class="form-group"><label><input type="checkbox" name="<?php echo $postPrefix; ?>[active]" value="1" <?php echo $post['active']?'checked':''; ?>> Enable <?php echo $socialEscape($definition[0]); ?></label></div>
            <?php foreach(['en'=>'English','es'=>'Español','pt'=>'Português'] as $language=>$label):$fieldId='social-'.$index.'-'.$platform.'-'.$language; ?>
            <div class="form-group"><label for="<?php echo $fieldId; ?>"><?php echo $label; ?> caption</label><textarea class="form-control" id="<?php echo $fieldId; ?>" name="<?php echo $postPrefix; ?>[text][<?php echo $language; ?>]" rows="3" maxlength="2000"><?php echo $socialEscape($post['text'][$language]??''); ?></textarea></div>
            <?php endforeach; ?>
            <div class="form-group"><label for="social-media-<?php echo $index.'-'.$platform; ?>">Optional image/video link</label><input class="form-control" type="url" id="social-media-<?php echo $index.'-'.$platform; ?>" name="<?php echo $postPrefix; ?>[asset_url]" value="<?php echo $socialEscape($post['asset_url']??''); ?>"><small>Optional. Use HTTPS. For X, keep the caption short enough for a standard post.</small></div>
        </details>
        <?php endforeach; ?>
    </div></div>
    <?php endforeach; ?>
    <button class="btn btn-success" type="submit" name="save_social" value="1">Save prepared posts</button>
</form>
