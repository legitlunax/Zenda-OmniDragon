<?php
/** Native Control Center landing. Receives only prepared, allowlisted presentation data. */
if(!defined('access') || access !== 'admincp') { http_response_code(404); exit; }
$escape = static function($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
$link = static function(string $module) use ($adminUrl): string { return $adminUrl.(strpos($adminUrl, '?') === false ? '?' : '&').http_build_query(['module'=>$module], '', '&', PHP_QUERY_RFC3986); };
$view = $data['view'] ?? 'directory';
?>
<section class="admin-backend-card" aria-labelledby="control-center-title">
    <span class="admin-backend-kicker">Incremental OmniDragon Project</span>
    <h1 id="control-center-title"><?php echo $escape($data['name']); ?></h1>
    <p>Administration owned by the Control Center, with guarded compatibility adapters while existing pages migrate.</p>
    <p><strong>Role:</strong> <?php echo $escape($data['role']); ?> &middot; <strong>Migration:</strong> Partial</p>
    <div class="od-view-switcher">
        <a class="btn btn-sm <?php echo $view==='directory'?'btn-info':'btn-outline-info'; ?>" href="<?php echo $escape($adminUrl.(strpos($adminUrl,'?')===false?'?':'&').http_build_query(['module'=>'control_center','view'=>'directory'], '', '&', PHP_QUERY_RFC3986)); ?>">Workspaces directory</a>
        <a class="btn btn-sm <?php echo $view==='overview'?'btn-info':'btn-outline-info'; ?>" href="<?php echo $escape($adminUrl.(strpos($adminUrl,'?')===false?'?':'&').http_build_query(['module'=>'control_center','view'=>'overview'], '', '&', PHP_QUERY_RFC3986)); ?>">Operational overview</a>
    </div>
</section>
<?php if($view === 'overview' && isset($data['overview'])):
    $overview = $data['overview'];
    $env = $overview['environment'];
    $snapshot = $env['snapshot'];
    $dir = $overview['directory'];
    $registrations = $dir['rows'];
    $vipSupported = ($dir['vip'] === 'available');
    $hasGuid = ($dir['order'] === 'guid_desc');
    $canViewAccount = $overview['can_view_account'];
?>
<?php if(!empty($env['install_folder'])): ?><div class="alert alert-warning" role="alert"><strong>Installation folder detected.</strong> Rename or remove the install folder from your website directory.</div><?php endif; ?>
<div class="overview-heading" style="margin-bottom: 1.5rem;">
    <div class="overview-updated"><i class="far fa-clock" aria-hidden="true"></i><span>Snapshot at <time datetime="<?php echo $escape($snapshot->format(DateTimeInterface::ATOM)); ?>"><?php echo $escape($snapshot->format('d M Y · H:i')); ?></time><small><?php echo $escape($snapshot->getTimezone()->getName()); ?> · Separate-query collection; refresh to update</small></span></div>
</div>
<div class="overview-metrics">
<?php foreach($overview['metrics'] as $metric):
    $result = $metric['state']==='available'?['result'=>$metric['value']]:null;
?>
    <article class="overview-metric overview-tone-<?php echo $escape($metric['tone']); ?>">
        <div class="overview-metric-top"><span><?php echo $escape($metric['label']); ?></span><i class="<?php echo $escape($metric['icon']); ?>" aria-hidden="true"></i></div>
        <strong><?php echo isset($result['result']) ? number_format((int)$result['result']) : '—'; ?></strong>
        <small><?php echo $escape(isset($result['result'])?$metric['description']:($metric['state']==='unsupported'?'Not configured':'Currently unavailable')); ?></small>
    </article>
<?php endforeach; ?>
</div>
<?php if(!empty($overview['shortcuts'])): ?>
<nav class="overview-shortcuts" aria-label="Overview shortcuts">
<?php foreach($overview['shortcuts'] as $shortcut): ?>
    <a href="<?php echo $escape($link($shortcut['module'])); ?>"><i class="<?php echo $escape($shortcut['icon']); ?>" aria-hidden="true"></i><span><b><?php echo $escape($shortcut['title']); ?></b><small><?php echo $escape($shortcut['description']); ?></small></span><i class="fas fa-arrow-right" aria-hidden="true"></i></a>
<?php endforeach; ?>
</nav>
<?php endif; ?>
<div class="overview-columns">
    <section class="overview-panel overview-registrations" aria-labelledby="overview-registrations-title">
        <header class="overview-panel-heading"><div><h2 id="overview-registrations-title"><?php echo $hasGuid?'Recent accounts':'Account directory'; ?></h2><p><?php echo $hasGuid?'The latest 12 accounts by account ID.':'Up to 12 accounts, sorted by name.'; ?></p></div><?php if(in_array('players', array_column($overview['shortcuts'], 'module'), true)): ?><a href="<?php echo $escape($link('players')); ?>">All players <i class="fas fa-arrow-right" aria-hidden="true"></i></a><?php endif; ?></header>
        <?php if($dir['state']!=='available'): ?><p class="overview-empty" role="status">Account data is temporarily unavailable.</p><?php elseif(!$registrations): ?><p class="overview-empty">No accounts to display yet.</p><?php endif; ?>
        <div class="table-responsive"><table id="zero_config" class="table overview-table">
        <thead><tr><th>ID</th><th>Account</th><th>Last connected</th><th>Status</th><th>VIP level</th><th>VIP expires</th><?php if($canViewAccount): ?><th><span class="sr-only">Actions</span></th><?php endif; ?></tr></thead>
        <tbody><?php foreach((array)$registrations as $registration):
            $level = (int)$registration['AccountLevel']; $vipLabels = [1=>'Bronze',2=>'Silver',3=>'Gold'];
            $rawExpiry = $registration['AccountExpireDate']??null;
            $expiry = $level>0&&is_scalar($rawExpiry)&&$rawExpiry!==''?(is_numeric($rawExpiry)?(int)$rawExpiry:strtotime((string)$rawExpiry)):false;
            if($expiry!==false&&$expiry<=0)$expiry=false;
            $lastConnectionTime = null;
            if(isset($registration['LastConnection'])&&is_scalar($registration['LastConnection'])&&$registration['LastConnection']!==''){
                $candidate=is_numeric($registration['LastConnection'])?(int)$registration['LastConnection']:strtotime((string)$registration['LastConnection']);
                if($candidate!==false&&$candidate>0)$lastConnectionTime=$candidate;
            }
            $lastConnectionDate='—';$lastConnectionAge='No connection recorded';
            if($lastConnectionTime!==null){
                $lastConnectionDate=(new DateTimeImmutable('@'.$lastConnectionTime))->setTimezone($snapshot->getTimezone())->format('d M Y · H:i');
                $age=max(0,$snapshot->getTimestamp()-$lastConnectionTime);
                if($age<60)$lastConnectionAge='Just now';
                elseif($age<3600)$lastConnectionAge=(int)floor($age/60).' '.((int)floor($age/60)===1?'minute':'minutes').' ago';
                elseif($age<172800)$lastConnectionAge=(int)floor($age/3600).' '.((int)floor($age/3600)===1?'hour':'hours').' ago';
                else $lastConnectionAge=(int)floor($age/86400).' '.((int)floor($age/86400)===1?'day':'days').' ago';
            }
        ?><tr>
            <td class="overview-id"><?php echo $escape($registration['memb_guid']??'—'); ?></td>
            <td><span class="overview-account-name"><?php echo $escape($registration['memb___id']); ?></span><small class="overview-account-email"><?php echo $escape($registration['mail_addr']); ?></small></td>
            <td class="overview-registration"><time datetime="<?php echo $lastConnectionTime!==null ? $escape((new DateTimeImmutable('@'.$lastConnectionTime))->format(DateTimeInterface::ATOM)) : ''; ?>"><?php echo $escape($lastConnectionDate); ?></time><small><?php echo $escape($lastConnectionAge); ?></small></td>
            <td><span class="overview-badge <?php echo (int)$registration['bloc_code']===0 ? 'overview-badge-green' : 'overview-badge-red'; ?>"><?php echo (int)$registration['bloc_code']===0 ? 'Active' : 'Banned'; ?></span></td>
            <td><span class="overview-badge <?php echo $level>0 ? 'overview-badge-blue' : ''; ?>"><?php echo $escape(!$vipSupported?'Unavailable':($vipLabels[$level] ?? ($level>0 ? 'Level '.$level : 'Standard'))); ?></span></td>
            <td class="overview-expiry"><?php echo $expiry!==false ? $escape(date('d M Y · H:i',$expiry)) : '—'; ?></td>
            <?php if($canViewAccount): ?><td><a class="overview-account-link" href="<?php echo $escape($link('accountinfo&account='.rawurlencode((string)$registration['memb___id']))); ?>" aria-label="<?php echo $escape('View account '.$registration['memb___id']); ?>">View <i class="fas fa-chevron-right" aria-hidden="true"></i></a></td><?php endif; ?>
        </tr><?php endforeach; ?></tbody>
        </table></div>
    </section>
    <aside class="overview-panel overview-system" aria-labelledby="overview-system-title">
        <header class="overview-panel-heading"><div><h2 id="overview-system-title">System details</h2><p>Website environment & access.</p></div></header>
        <dl>
            <div><dt>WebEngine</dt><dd><?php echo $escape($env['webengine_version']); ?></dd></div>
            <div><dt>PHP version</dt><dd><?php echo $escape($env['php_version']); ?></dd></div>
            <div><dt>Operating system</dt><dd><?php echo $escape($env['operating_system']); ?></dd></div>
            <div><dt>Plugin system</dt><dd><span class="overview-badge <?php echo $env['plugins_enabled'] ? 'overview-badge-green' : ''; ?>"><?php echo $env['plugins_enabled'] ? 'Enabled' : 'Disabled'; ?></span></dd></div>
            <div><dt>Scheduled tasks</dt><dd><?php echo $overview['metrics']['tasks']['state']==='available'?number_format((int)$overview['metrics']['tasks']['value']):'—'; ?></dd></div>
        </dl>
        <div class="overview-staff"><h3>Administrators <span><?php echo count($env['administrators']); ?></span></h3><div><?php foreach($env['administrators'] as $adminName): ?><span class="overview-staff-name"><i class="far fa-user" aria-hidden="true"></i><?php echo $escape($adminName); ?></span><?php endforeach; ?></div></div>
    </aside>
</div>
<?php else: ?>
<section class="admin-backend-card" aria-labelledby="control-center-workspaces">
    <h2 id="control-center-workspaces">Administration workspaces</h2>
    <form method="get" action="<?php echo $escape($adminUrl); ?>" role="search">
        <input type="hidden" name="module" value="control_center">
        <?php if($data['workspace']!==''): ?><input type="hidden" name="workspace" value="<?php echo $escape($data['workspace']); ?>"><?php endif; ?>
        <label for="od-directory-search">Find an administration page<?php echo $data['workspace']!==''?' in '.$escape($data['workspace_label']):''; ?></label>
        <input class="form-control" type="search" id="od-directory-search" name="q" maxlength="120" value="<?php echo $escape($data['search']); ?>">
        <button class="btn btn-outline-info" type="submit">Search pages</button>
        <a href="<?php echo $escape($link('control_center')); ?>">All workspaces</a>
    </form>
    <?php if(!$data['navigation']): ?><p role="status">No permitted administration pages match this search.</p><?php endif; ?>
    <p>Only installed workspaces permitted for your role are shown. Each destination still enforces its own authorization. This is a curated administration directory, not the Family member roster.</p>
    <div class="od-workspace-grid">
    <?php foreach($data['navigation'] as $category): ?>
        <section class="od-workspace-card" id="workspace-<?php echo $escape($category['id']); ?>" aria-labelledby="workspace-title-<?php echo $escape($category['id']); ?>">
            <span class="od-workspace-eyebrow">Workspace</span>
            <h3 id="workspace-title-<?php echo $escape($category['id']); ?>"><?php echo $escape($category['label']); ?></h3>
            <p><?php echo $escape($category['description']); ?></p>
            <ul>
            <?php foreach($category['pages'] as $page):
                $url=$adminUrl.(strpos($adminUrl,'?')===false?'?':'&').http_build_query(['module'=>$page['module']]+$page['query'],'','&',PHP_QUERY_RFC3986); ?>
                <li><a href="<?php echo $escape($url); ?>"><?php echo $escape($page['label']); ?></a> <small><?php echo $page['implementation']==='native'?'Native':'Legacy adapter'; ?></small></li>
            <?php endforeach; ?>
            </ul>
        </section>
    <?php endforeach; ?>
    </div>
    <details class="od-compatibility-directory"><summary>Compatibility workspace shortcuts</summary><div class="row">
    <?php foreach($data['workspaces'] as $workspace): ?>
        <div class="col-md-6 col-xl-4"><section class="admin-backend-card" data-control-center-workspace="<?php echo $escape($workspace['id']); ?>">
            <h3><?php echo $escape($workspace['name']); ?></h3>
            <p><?php echo $escape($workspace['description']); ?></p>
            <p><strong><?php echo $workspace['implementation'] === 'native' ? 'Native Control Center' : 'Legacy compatibility adapter'; ?></strong></p>
            <a class="btn btn-outline-info" href="<?php echo $escape($link($workspace['id'])); ?>">Open <?php echo $escape($workspace['name']); ?></a>
        </section></div>
    <?php endforeach; ?>
    </div></details>
</section>
<?php endif; ?>
<section class="admin-backend-card" aria-labelledby="control-center-boundaries">
    <h2 id="control-center-boundaries">Replacement boundaries</h2>
    <ul>
        <li>The Control Center owns this native landing and administration page dispatch. Existing AdminCP URLs remain supported.</li>
        <li>Omniversal SDK owns data and mapping contracts; OmniDragon API owns guarded commands; OmniDragon Family owns the target feature lifecycle model.</li>
        <li>Opening this landing performs no database discovery, task execution or provider calls. The installed website bootstrap and legacy destinations retain their existing behavior.</li>
        <li>Legacy editors, direct persistence and remaining administration services still need migration. No site-wide exclusive control or live readiness is claimed.</li>
    </ul>
</section>
