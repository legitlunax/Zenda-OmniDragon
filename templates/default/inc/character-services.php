<?php
require_once dirname(__DIR__, 3).'/includes/backend/src/Game/CharacterLimits.php';
/** Only the selected service is visible. Links also work without JavaScript. */
if(!defined('access'))exit;
?>
<div class="cp-section-heading cp-services-title"><span><?php echo $esc($tr('Character services')); ?></span><small><?php echo count($activeServices); ?></small></div>
<?php if(!$activeServices): ?>
<p class="cp-services-empty"><?php echo $esc($tr('No character services are available right now.')); ?></p>
<?php return; endif; ?>
<div class="cp-service-layout">
    <nav class="cp-service-menu" aria-label="<?php echo $esc($tr('Character services')); ?>">
    <?php foreach($activeServices as $action=>$label): $active=$action===$selectedService; ?>
        <a class="cp-service-link<?php echo $active?' active':''; ?>" href="<?php echo $esc(__BASE_URL__.'usercp/myaccount/?'.http_build_query(array('char'=>$current['Name']??'','service'=>$action))); ?>" data-cp-service-name="<?php echo $esc($action); ?>"<?php if($action!=='market'): ?> data-cp-service="<?php echo $esc($action); ?>"<?php endif; ?> aria-controls="cp-service-<?php echo $esc($action); ?>"<?php echo $active?' aria-current="true"':''; ?>><i class="fa-solid <?php echo $icons[$action]; ?>" aria-hidden="true"></i><span><?php echo $esc($tr($label)); ?></span><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
    <?php endforeach; ?>
    </nav>
    <div class="character-actions">
    <?php foreach($activeServices as $action=>$label): $s=$cfg['actions'][$action]; ?>
        <article id="cp-service-<?php echo $esc($action); ?>" class="character-action cp-action-<?php echo $esc($action); ?>" data-cp-service-panel="<?php echo $esc($action); ?>" aria-labelledby="cp-service-title-<?php echo $esc($action); ?>"<?php echo $action!==$selectedService?' hidden':''; ?>>
            <header><i class="fa-solid <?php echo $icons[$action]; ?>" aria-hidden="true"></i><div><h3 id="cp-service-title-<?php echo $esc($action); ?>"><?php echo $esc($tr($label)); ?></h3><p><?php echo $esc($serviceText[$action]); ?></p></div></header>
            <?php if($action==='market'): require __DIR__.'/character-market.php';echo '</article>';continue;endif; ?>
            <form method="post" action="<?php echo $esc(__BASE_URL__.'usercp/myaccount/?'.http_build_query(array('service'=>$action))); ?>"<?php if($action==='addstats'): ?> data-cp-stat-form data-cp-stat-points="<?php echo max(0,(int)$current['LevelUpPoint']); ?>" data-cp-points-locale="<?php echo $esc($locale); ?>"<?php endif; ?>>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="character_action" value="<?php echo $esc($action); ?>">
                <input type="hidden" name="character" value="<?php echo $esc($current['Name']); ?>">
                <input type="hidden" name="request_id" value="<?php echo $esc($_SESSION['character_request_id']); ?>">
                <?php if($action==='addstats'): ?>
                    <div class="cp-points-budget" data-cp-points-budget role="status" aria-live="polite" aria-atomic="true"><div><span><?php echo $esc($tr('Remaining points')); ?></span><output data-cp-points-remaining><?php echo number_format(max(0,(int)$current['LevelUpPoint'])); ?></output></div><div><span><?php echo $esc($tr('Points to assign')); ?></span><output data-cp-points-used>0</output></div></div>
                    <p class="cp-points-error" data-cp-points-error role="alert" hidden><?php echo $esc($tr('Not enough available points. Reduce the amounts to continue.')); ?></p>
                <?php endif; ?>
                <?php if($action==='addstats'): ?>
                <div class="cp-stats-grid">
                <?php foreach(array('Strength'=>'Strength','Dexterity'=>'Agility','Vitality'=>'Vitality','Energy'=>'Energy','Leadership'=>'Command') as $stat=>$title):
                    if($stat==='Leadership'&&((int)$current['Class']&240)!==64)continue; ?>
                    <label class="cp-stat-field"><span class="cp-stat-heading"><span><?php echo $esc($tr($title)); ?></span><small>(<?php echo number_format((int)$current[$stat]); ?>)</small></span><input class="form-control" type="number" name="<?php echo $stat; ?>" min="0" max="<?php echo \WebEngine\Backend\Game\CharacterLimits::allocation((int)$current[$stat], $s); ?>" step="1" value="0" data-cp-stat-input></label>
                <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <?php if($action==='rename'): ?>
                    <label><?php echo $esc($tr('New name')); ?><input class="form-control" name="new_name" minlength="4" maxlength="10" pattern="[A-Za-z0-9_]{4,10}" required autocomplete="off"></label><p><?php echo $esc($tr('Use 4–10 letters, numbers or underscores for the new name.')); ?></p>
                <?php endif; ?>
                <?php if($action==='classchange'): ?>
                    <?php if(method_exists($service,'classChangeNeedsEmptyInventory')&&$service->classChangeNeedsEmptyInventory()): ?><p><?php echo $esc($tr('Empty your entire inventory, extra slots and visual equipment before changing class.')); ?></p><?php endif; ?>
                    <label><?php echo $esc($tr('New class')); ?><select class="form-control" name="new_class" required><option value=""><?php echo $esc($tr('Select')); ?></option>
                    <?php foreach($service->allowedClasses() as $id=>$class): if($id===((int)$current['Class']&240))continue; ?><option value="<?php echo (int)$id; ?>"><?php echo $esc($class); ?></option><?php endforeach; ?>
                    </select></label><p><?php echo $esc($tr('Remove all equipment, including extra and visual slots. Allocated stats are returned as points. Skills, class quests and master progression are cleared; the target starts as a base class.')); ?></p>
                    <label class="cp-confirm"><input type="checkbox" name="confirm_class_reset" value="1" required> <?php echo $esc($tr('I confirm that skills, class quests and master / enhancement progression will be reset.')); ?></label>
                <?php endif; ?>
                <?php if($action==='resetstats'): ?><p><?php echo $esc($tr('All assigned stats return to the available points pool. Your class base stats are preserved.')); ?></p><?php endif; ?>
                <?php if($action==='clearskilltree'): ?><p><?php echo $esc($tr('Learned skills are cleared and master skill points are returned. Your master level is preserved.')); ?></p><?php endif; ?>
                <?php foreach(array('required_level'=>'Required level','required_master_level'=>'Required master level','required_resets'=>'Required resets','zen_cost'=>'Zen cost','credit_cost'=>'Credit cost','points_reward'=>'Points reward','reward_credits'=>'Credit reward') as $key=>$title):
                    if(empty($s[$key]))continue;
                    $configKey=$key==='reward_credits'?'reward_config':($key==='credit_cost'?'credit_config':null);
                    $creditName=$configKey!==null?($creditNames[(int)($s[$configKey]??0)]??''):''; ?>
                    <p><?php echo $esc($tr($title)).($creditName!==''?' ('.$esc($creditName).')':''); ?>: <b><?php echo number_format((int)$s[$key]); ?></b></p>
                <?php endforeach; ?>
                <?php if(in_array($action,array('reset','grandreset'),true)): ?>
                    <p><?php echo $esc($tr(!empty($s['keep_stats'])?'Stats are kept.':'Stats return to class defaults.')); ?></p>
                    <?php if(!empty($s['clear_inventory'])): ?><p><?php echo $esc($tr('Warning: this reset deletes inventory items.')); ?></p><?php endif; ?>
                <?php endif; ?>
                <button class="btn btn-primary cp-action-button" type="submit"><i class="fa-solid <?php echo $icons[$action]; ?>" aria-hidden="true"></i><span><?php echo $esc($tr($label)); ?></span><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></button>
            </form>
        </article>
    <?php endforeach; ?>
    </div>
</div>
