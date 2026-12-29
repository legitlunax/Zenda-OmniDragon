<?php
if(!defined('access') || access !== 'admincp') exit;
$metrics = [
 ['Accounts','Registered players','fas fa-address-book','accounts','blue'],
 ['Characters','Created on the server','fas fa-user','characters','blue'],
 ['Guilds','Player communities','fas fa-shield-alt','guilds','blue'],
 ['Online now','Connected accounts','fas fa-wifi','online','green'],
 ['VIP accounts','Accounts with a VIP level','fas fa-gem','vip','blue'],
 ['Banned accounts','Blocked from signing in','fas fa-ban','banned','red'],
];
$overviewCounts=(new \WebEngine\Backend\ControlCenter\OverviewSummary())->counts(
    (array)config('admins',true),(string)($_SESSION['username']??''),
    static function() {
        // One overview reader authority: the Omniversal SDK. The transitional
        // legacy readers are no longer a second way to answer this page, so a
        // deployment can never show two different answers for the same metric.
        return backend()->omniversalSdk()->overviewCounts();
    }
);
$tasks=$overviewCounts['tasks']['state']==='available'?['result'=>$overviewCounts['tasks']['value']]:null;
$admins = array_keys((array)config('admins', true));
$snapshot = new DateTimeImmutable('now');

$overviewDirectory=(new \WebEngine\Backend\ControlCenter\OverviewSummary())->directory(
    (array)config('admins',true),(string)($_SESSION['username']??''),
    static function() {
        // One directory reader authority, for the same reason as the counts.
        return backend()->omniversalSdk()->overviewDirectory();
    }
);
$registrations=$overviewDirectory['rows'];
$registrationReadFailed=$overviewDirectory['state']!=='available';
// Presentation uses only SDK evidence, including optional fields and unavailable reads.
$vipSupported = $overviewDirectory['vip'] === 'available';
$hasGuid = $overviewDirectory['order'] === 'guid_desc';
$canViewAccount = admincp_allowed('accountinfo');
?>
<section class="admin-overview" aria-labelledby="overview-title">
 <header class="overview-heading">
  <div><span class="overview-eyebrow">SERVER ADMINISTRATION</span><h1 id="overview-title">Overview</h1><p>Your community and website at a glance.</p></div>
  <div class="overview-updated"><i class="far fa-clock" aria-hidden="true"></i><span>Snapshot at <time datetime="<?php echo admincp_e($snapshot->format(DateTimeInterface::ATOM)); ?>"><?php echo admincp_e($snapshot->format('d M Y · H:i')); ?></time><small><?php echo admincp_e($snapshot->getTimezone()->getName()); ?> · Refresh to update</small></span></div>
 </header>
 <?php if(file_exists(__ROOT_DIR__.'install/')): ?><div class="alert alert-warning" role="alert"><strong>Installation folder detected.</strong> Rename or remove the install folder from your website directory.</div><?php endif; ?>
 <div class="overview-metrics">
 <?php foreach($metrics as $metric):
     $count=$overviewCounts[$metric[3]];
     $result=$count['state']==='available'?['result'=>$count['value']]:null;
 ?>
  <article class="overview-metric overview-tone-<?php echo admincp_e($metric[4]); ?>"><div class="overview-metric-top"><span><?php echo admincp_e($metric[0]); ?></span><i class="<?php echo admincp_e($metric[2]); ?>" aria-hidden="true"></i></div><strong><?php echo isset($result['result']) ? number_format((int)$result['result']) : '—'; ?></strong><small><?php echo admincp_e(isset($result['result'])?$metric[1]:'Currently unavailable'); ?></small></article>
 <?php endforeach; ?>
 </div>
 <nav class="overview-shortcuts" aria-label="Overview shortcuts">
  <?php foreach([['players','fas fa-users','Manage players','Accounts, characters & balances'],['addnews','far fa-edit','Publish news','Keep your community informed'],['supporttickets','fas fa-ticket-alt','Support tickets','Review player requests'],['cronmanager','fas fa-tasks','Automatic tasks','Manage scheduled work']] as $shortcut): if(!admincp_allowed($shortcut[0])) continue; ?>
  <a href="<?php echo admincp_e(admincp_base($shortcut[0])); ?>"><i class="<?php echo admincp_e($shortcut[1]); ?>" aria-hidden="true"></i><span><b><?php echo admincp_e($shortcut[2]); ?></b><small><?php echo admincp_e($shortcut[3]); ?></small></span><i class="fas fa-arrow-right" aria-hidden="true"></i></a>
 <?php endforeach; ?>
 </nav>
 <div class="overview-columns">
  <section class="overview-panel overview-registrations" aria-labelledby="overview-registrations-title">
   <header class="overview-panel-heading"><div><h2 id="overview-registrations-title"><?php echo $hasGuid?'Recent accounts':'Account directory'; ?></h2><p><?php echo $hasGuid?'The latest 12 accounts by account ID.':'Up to 12 accounts, sorted by name.'; ?></p></div><?php if(admincp_allowed('players')): ?><a href="<?php echo admincp_e(admincp_base('players')); ?>">All players <i class="fas fa-arrow-right" aria-hidden="true"></i></a><?php endif; ?></header>
   <?php if($registrationReadFailed): ?><p class="overview-empty" role="status">Account data is temporarily unavailable.</p><?php elseif(!$registrations): ?><p class="overview-empty">No accounts to display yet.</p><?php endif; ?>
   <div class="table-responsive"><table id="zero_config" class="table overview-table">
   <thead><tr><th>ID</th><th>Account</th><th>Last connected</th><th>Status</th><th>VIP level</th><th>VIP expires</th><?php if($canViewAccount): ?><th><span class="sr-only">Actions</span></th><?php endif; ?></tr></thead>
    <tbody><?php foreach((array)$registrations as $registration):
     $level = (int)$registration['AccountLevel']; $vipLabels = [1=>'Bronze',2=>'Silver',3=>'Gold'];
     $rawExpiry=$registration['AccountExpireDate']??null;
     $expiry=$level>0&&is_scalar($rawExpiry)&&$rawExpiry!==''?(is_numeric($rawExpiry)?(int)$rawExpiry:strtotime((string)$rawExpiry)):false;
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
      <td class="overview-id"><?php echo admincp_e($registration['memb_guid']??'—'); ?></td>
      <td><span class="overview-account-name"><?php echo admincp_e($registration['memb___id']); ?></span><small class="overview-account-email"><?php echo admincp_e($registration['mail_addr']); ?></small></td>
      <td class="overview-registration"><time datetime="<?php echo $lastConnectionTime!==null ? admincp_e((new DateTimeImmutable('@'.$lastConnectionTime))->format(DateTimeInterface::ATOM)) : ''; ?>"><?php echo admincp_e($lastConnectionDate); ?></time><small><?php echo admincp_e($lastConnectionAge); ?></small></td>
      <td><span class="overview-badge <?php echo (int)$registration['bloc_code']===0 ? 'overview-badge-green' : 'overview-badge-red'; ?>"><?php echo (int)$registration['bloc_code']===0 ? 'Active' : 'Banned'; ?></span></td>
     <td><span class="overview-badge <?php echo $level>0 ? 'overview-badge-blue' : ''; ?>"><?php echo admincp_e(!$vipSupported?'Unavailable':($vipLabels[$level] ?? ($level>0 ? 'Level '.$level : 'Standard'))); ?></span></td>
     <td class="overview-expiry"><?php echo $expiry!==false ? admincp_e(date('d M Y · H:i',$expiry)) : '—'; ?></td>
     <?php if($canViewAccount): ?><td><a class="overview-account-link" href="<?php echo admincp_e(admincp_base('players&view=accounts&account='.rawurlencode((string)$registration['memb___id']))); ?>" aria-label="<?php echo admincp_e('View account '.$registration['memb___id']); ?>">View <i class="fas fa-chevron-right" aria-hidden="true"></i></a></td><?php endif; ?>
    </tr><?php endforeach; ?></tbody>
   </table></div>
  </section>
  <aside class="overview-panel overview-system" aria-labelledby="overview-system-title">
   <header class="overview-panel-heading"><div><h2 id="overview-system-title">System details</h2><p>Website environment & access.</p></div></header>
   <dl>
    <div><dt>WebEngine</dt><dd><?php echo admincp_e(__WEBENGINE_VERSION__); ?></dd></div>
    <div><dt>PHP version</dt><dd><?php echo admincp_e(PHP_VERSION); ?></dd></div>
    <div><dt>Operating system</dt><dd><?php echo admincp_e(PHP_OS); ?></dd></div>
    <div><dt>Plugin system</dt><dd><span class="overview-badge <?php echo config('plugins_system_enable',true) ? 'overview-badge-green' : ''; ?>"><?php echo config('plugins_system_enable',true) ? 'Enabled' : 'Disabled'; ?></span></dd></div>
    <div><dt>Scheduled tasks</dt><dd><?php echo isset($tasks['result']) ? number_format((int)$tasks['result']) : '—'; ?></dd></div>
   </dl>
   <div class="overview-staff"><h3>Administrators <span><?php echo count($admins); ?></span></h3><div><?php foreach($admins as $administrator): ?><span class="overview-staff-name"><i class="far fa-user" aria-hidden="true"></i><?php echo admincp_e($administrator); ?></span><?php endforeach; ?></div></div>
  </aside>
 </div>
</section>
