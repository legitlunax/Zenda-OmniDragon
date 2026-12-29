<?php if(!defined('access'))exit; $vip=$dashboard['vip'];$flags=$dashboard['display'];$features=$dashboard['features']; ?>
<section id="account-details" class="account-overview" aria-label="<?php echo $ae($at('identity')); ?>">
    <header class="account-overview-header"><h1 class="visually-hidden"><?php echo $ae($at('title')); ?></h1><p class="visually-hidden"><?php echo $ae($at('intro')); ?></p></header>
    <?php if($dashboard['unavailable']): ?><p class="ma-notice" role="status"><?php echo $ae($at('partial')); ?></p><?php endif; ?>
    <div class="ma-top-grid">
        <section class="ma-panel ma-identity"><header class="ma-panel-heading"><span class="ma-heading-icon"><i class="fa-solid fa-id-card" aria-hidden="true"></i></span><div><h2><?php echo $ae($at('identity')); ?></h2><p><?php echo $ae($at('identityHint')); ?></p></div></header>
            <dl class="ma-details">
                <div><dt><?php echo $ae($at('username')); ?></dt><dd><?php echo $ae($dashboard['username']); ?></dd></div>
                <div><dt><?php echo $ae($at('id')); ?></dt><dd>#<?php echo $ae($dashboard['id']); ?></dd></div>
                <?php if(!empty($flags['show_online_status'])): ?><div><dt><?php echo $ae($at('state')); ?></dt><dd><?php echo $ae($at($dashboard['online']===null?'unknown':($dashboard['online']?'online':'offline'))); ?></dd></div><?php endif; ?>
                <div class="ma-detail-wide"><dt><?php echo $ae($at('email')); ?></dt><dd><?php echo $ae($dashboard['email']?:$at('missing')); ?></dd></div>
                <?php if($dashboard['created']!==null): ?><div><dt><?php echo $ae($at('created')); ?></dt><dd><?php echo $ae($adate($dashboard['created'])); ?></dd></div><?php endif; ?>
                <?php if(!empty($flags['show_account_status'])): ?><div><dt><?php echo $ae($at('status')); ?></dt><dd class="<?php echo $dashboard['blocked']?'ma-status-danger':'ma-status-good'; ?>"><?php echo $ae($at($dashboard['blocked']?'blocked':'active')); ?></dd></div><?php endif; ?>
            </dl>
            <?php if($dashboard['blocked']&&!empty($flags['show_account_status'])): ?><p class="ma-panel-note"><?php echo $ae($at('blockedHint')); ?></p><?php endif; ?>
        </section>
        <?php if(!empty($flags['show_vip'])||!empty($flags['show_vip_expiry'])): ?>
        <section class="ma-panel ma-membership ma-membership-tier-<?php echo !empty($vip['active'])?(int)$vip['level']:0; ?>"><header class="ma-panel-heading"><span class="ma-heading-icon"><i class="fa-solid fa-crown" aria-hidden="true"></i></span><div><h2><?php echo $ae($at('membership')); ?></h2><p><?php echo $ae($at('vipHint')); ?></p></div></header>
            <div class="ma-membership-body"><div class="ma-vip-emblem" aria-hidden="true"><img src="<?php echo __PATH_TEMPLATE_IMG__; ?>account/vip-medallion.svg" width="92" height="92" alt=""></div><div class="ma-vip-details">
                <?php if(!empty($flags['show_vip'])): ?><strong><?php echo $ae($vip===null?$at('unknown'):(!empty($vip['active'])?$vipTierNames[(int)$vip['level']]??('VIP '.$vip['level']):$at($vip['level']>0?'vipExpired':'noVip'))); ?></strong><?php endif; ?>
                <?php if(empty($flags['show_vip'])&&($vip===null||$vip['level']<=0)): ?><strong><?php echo $ae($at($vip===null?'unknown':'noVip')); ?></strong><?php endif; ?>
                <?php if(!empty($flags['show_vip_expiry'])&&$vip!==null&&$vip['level']>0): ?><span><?php echo $ae($at(!empty($vip['active'])?'expires':'expired')).': '.$ae($adate($vip['expire'])); ?></span><?php endif; ?>
                <?php if(!empty($flags['show_vip_expiry'])&&!empty($vip['active'])): $days=(int)floor(max(0,$vip['expire']-time())/86400); ?><small><?php echo $ae($at('remaining')).': '.$ae($days>0?$days.' '.$at('days'):$at('lessDay')); ?></small><?php endif; ?>
            </div></div>
        </section>
        <?php endif; ?>
    </div>
    <?php $wallet=$dashboard['wallet']; if($wallet): ?>
    <section class="ma-panel ma-wallet"><header class="ma-panel-heading"><span class="ma-heading-icon"><i class="fa-solid fa-wallet" aria-hidden="true"></i></span><div><h2><?php echo $ae($at('wallet')); ?></h2><p><?php echo $ae($at('walletHint')); ?></p></div></header>
        <div class="ma-wallet-grid"><?php foreach($wallet as $coin): ?><div class="ma-balance"><span><i class="fa-solid <?php echo $ae($coin['icon']); ?>" aria-hidden="true"></i><?php echo $ae($coin['name']); ?></span><strong><?php echo $ae(number_format($coin['value']??0)); ?></strong></div><?php endforeach; ?></div>
    </section>
    <?php endif; ?>
    <div class="ma-bottom-grid">
        <div class="ma-main-column">
            <section class="ma-panel"><header class="ma-panel-heading"><span class="ma-heading-icon"><i class="fa-solid fa-bolt" aria-hidden="true"></i></span><div><h2><?php echo $ae($at('actions')); ?></h2></div></header>
                <div class="ma-action-grid"><?php foreach($accountActions as $key=>$action): if($key!=='logout'&&empty($features[$key]))continue; ?>
                    <a class="ma-action<?php echo $key==='logout'?' ma-action-logout':''; ?>" href="<?php echo __BASE_URL__.$accountRoutes[$key]; ?>"><i class="fa-solid <?php echo $action[2]; ?>" aria-hidden="true"></i><span><strong><?php echo $ae($at($action[0])); ?></strong><small><?php echo $ae($at($action[1])); ?></small></span><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
                <?php endforeach; ?></div>
            </section>
        </div>
    </div>
    <?php if(!empty($features['giftcode'])): $giftReturnTo='myaccount';require __DIR__.'/gift-code.php';endif; ?>
    <?php if(is_array($dashboard['history'])): ?>
    <details class="ma-panel ma-history"><summary><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i><?php echo $ae($at('history')); ?><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary>
        <?php if($dashboard['history']): ?><div class="ma-table-scroll"><table class="ma-table"><thead><tr><?php foreach(['date','server','gameIp','state'] as $column): ?><th><?php echo $ae($at($column)); ?></th><?php endforeach; ?></tr></thead><tbody><?php foreach($dashboard['history'] as $entry): ?><tr><td><?php echo $ae($adate($entry['date'])); ?></td><td><?php echo $ae($entry['server']); ?></td><td><?php echo $ae($entry['ip']); ?></td><td><?php echo $ae($entry['state']); ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><p class="ma-empty"><?php echo $ae($at('historyEmpty')); ?></p><?php endif; ?>
    </details>
    <?php endif; ?>
</section>
