<?php
if(!defined('access'))exit;

$sl=\WebEngine\Backend\Localization\Catalog::runtime()->group('sharing');
$se=static function($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');};
$socialText=static function(string $key,int $amount)use($sl,$pointsName):string{return sprintf($sl[$key],$amount,$pointsName);};
$socialPoints=(int)($socialView['points']??\WebEngine\Backend\SocialSharing\Campaigns::DEFAULT_REWARD_POINTS);
?>
<section class="commerce-social" id="commerce-social-shares" data-social-shares aria-labelledby="social-shares-heading" data-copy-ok="<?php echo $se($sl['copied']); ?>" data-copy-error="<?php echo $se($sl['copyFail']); ?>">
    <div class="commerce-section-heading"><div><span class="commerce-eyebrow">SOCIAL</span><h2 id="social-shares-heading"><?php echo $se($sl['title']); ?></h2><p><?php echo $se($socialText('intro',$socialPoints)); ?></p></div></div>
    <?php if(!empty($socialAwarded)): ?><p class="social-notice" role="status"><?php echo $se($socialText('success',(int)$socialAwarded)); ?></p><?php endif; ?>
    <?php if(!empty($socialView['unavailable'])): ?><p class="commerce-empty" role="status"><?php echo $se($sl['unavailable']); ?></p><?php else: ?>
    <div class="social-grid">
    <?php foreach($socialView['posts'] as $index=>$post):$left=(int)$post['cooldown_left'];$minutes=(int)ceil($left/60);$key='social-caption-'.$index;$postPoints=(int)$post['points']; ?>
        <article class="social-card" data-social-card>
            <div class="social-card-top"><span class="social-platform"><i class="fa-brands <?php echo $se($post['icon']); ?>" aria-hidden="true"></i><?php echo $se($post['name']); ?></span><span class="social-reward">+<?php echo $postPoints; ?> <?php echo $se($pointsName); ?></span></div>
            <h3><?php echo $se($post['title']); ?></h3>
            <label for="<?php echo $key; ?>"><?php echo $se($sl['caption']); ?></label>
            <textarea id="<?php echo $key; ?>" class="social-caption" data-social-caption rows="4" readonly><?php echo $se($post['caption']); ?></textarea>
            <div class="social-share-actions"><button type="button" class="social-copy" data-social-copy><i class="fa-solid fa-copy" aria-hidden="true"></i><?php echo $se($sl['copy']); ?></button><a href="<?php echo $se($post['share_url']); ?>" class="social-open" target="_blank" rel="noopener noreferrer"><?php echo $se($sl['share']); ?><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a></div>
            <?php if($post['manual']||$post['platform']==='facebook'): ?><p class="social-hint"><?php echo $se($sl[$post['manual']?'manual':'facebook']); ?></p><?php endif; ?>
            <?php if($post['asset_url']!==''): ?><a class="social-media" href="<?php echo $se($post['asset_url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo $se($sl['media']); ?></a><?php endif; ?>
            <p class="social-feedback" data-social-feedback role="status" aria-live="polite"></p>
            <?php if($left): ?><p class="social-cooldown"><i class="fa-solid fa-clock" aria-hidden="true"></i><?php echo $se($sl['wait'].' '.intdiv($minutes,60).$sl['hours'].' '.($minutes%60).$sl['minutes']); ?></p><button type="button" class="social-claim" disabled><?php echo $se($socialText('claim',$postPoints)); ?></button>
            <?php else: ?><form action="<?php echo __BASE_URL__; ?>usercp/voteshop/" method="post" data-social-claim><?php echo csrf_field(); ?><input type="hidden" name="campaign" value="<?php echo $se($post['campaign']); ?>"><input type="hidden" name="platform" value="<?php echo $se($post['platform']); ?>"><label class="social-confirm"><input type="checkbox" name="shared" value="1" required><?php echo $se($sl['confirm']); ?></label><button type="submit" name="submit_social" value="1" class="social-claim"><?php echo $se($socialText('claim',$postPoints)); ?></button></form><?php endif; ?>
        </article>
    <?php endforeach; ?>
    </div>
    <?php if($socialView['history']): ?><div class="social-history"><h3><?php echo $se($sl['history']); ?></h3><div class="social-table-wrap"><table><thead><tr><th><?php echo $se($sl['platform']); ?></th><th><?php echo $se($sl['reward']); ?></th><th><?php echo $se($sl['date']); ?></th></tr></thead><tbody><?php foreach($socialView['history'] as $entry): ?><tr><td><?php echo $se(\WebEngine\Backend\SocialSharing\Campaigns::PLATFORMS[$entry['platform']][0]??$entry['platform']); ?></td><td>+<?php echo (int)$entry['points']; ?> <?php /* A saved row names the coin it was paid in; a row without one falls back to the coin this page is paying out. */ echo $se($entry['credit_name']??$pointsName); ?></td><td><?php echo $se(date('d/m/Y H:i',(int)$entry['claimed_at'])); ?></td></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>
    <?php endif; ?>
</section>
