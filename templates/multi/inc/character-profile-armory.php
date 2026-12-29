<?php
if(!defined('access'))exit;
$escape=static function($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');};
$armory=null;$armoryView=null;$armoryError=null;$guild=null;$telemetry=null;
$connections = method_exists(backend(), 'connections') ? backend()->connections() : null;
$db = $connections ? $connections->get('MuOnline') : (class_exists('Connection') ? Connection::Database('MuOnline') : null);
$liveProfile = ($db && method_exists($db, 'fetchOneOrFail')) ? new \WebEngine\Backend\Character\PublicArmory($db) : null;
$showInventory = (bool)(mconfig('inventario') || mconfig('inventory'));
if($liveProfile && $showInventory){
    try{
        $core = method_exists(backend(), 'omniversalSdk')
            ? backend()->omniversalSdk()->itemCommerce()
            : backend()->services()->get('commerce.core');
        $armory=new \WebEngine\Backend\Character\Armory($core->tooltip(),null,$core->api()->items());
        $armoryView=$armory->decodeEquipment($liveProfile->inventory((string)$cData[1]),$core->codec(),$core->api()->inventory()->layout('inventory'));
    }catch(Throwable $error){$armoryError='Equipment is unavailable for this inventory configuration.';}
}
if($liveProfile){try{$guild=$liveProfile->guild((string)$cData[1]);}catch(Throwable $error){/* Guild schema can be unavailable on preparation profiles. */}}
if($liveProfile){try{$meDb=$connections?$connections->get('Me_MuOnline'):(class_exists('Connection')?Connection::Database('Me_MuOnline'):null);if($meDb&&method_exists($meDb,'fetchOneOrFail')){$telemetry=$liveProfile->telemetry((string)$cData[1],$meDb);$isOnline=$telemetry['online'];}}catch(Throwable $error){$isOnline=false;}}
$pkLevel=$telemetry===null?null:(int)$telemetry['pk_level'];
$pkLabel=$pkLevel===null?'Unavailable':($pkLevel<3?'Hero':($pkLevel===3?'Commoner':($pkLevel<6?'Outlaw':'Phonomania')));
$pkStyle=$pkLevel===null?'':($pkLevel<3?'is-hero':($pkLevel<4?'is-commoner':($pkLevel<6?'is-outlaw':'is-murderer')));
$profileStats=['Class'=>(int)$cData[2],'Strength'=>(int)$cData[5],'Dexterity'=>(int)$cData[6],'Vitality'=>(int)$cData[7],'Energy'=>(int)$cData[8],'Leadership'=>(int)$cData[9]];
?>
<section class="character-profile-armory">
 <header class="armory-hero" data-character-family="<?php echo (int)$classCode&240; ?>">
  <div class="armory-portrait"><img src="<?php echo $escape($avatarUrl); ?>" width="80" height="80" alt="<?php echo $escape($className); ?>"><?php if(mconfig('online')): ?><span class="armory-status <?php echo $isOnline?'is-online':'is-offline'; ?>" title="<?php echo $isOnline?'Account connected; character activity is not confirmed':'Account offline'; ?>"></span><?php endif; ?></div>
  <div class="armory-identity"><h1><?php echo $escape($cData[1]); ?></h1><span class="armory-pill"><?php echo $escape($className); ?></span><?php if(mconfig('online')): ?><span class="armory-pill"><?php echo $telemetry===null?'Status unavailable':($isOnline?'Account online'.($telemetry['server']!==''?' · '.$escape($telemetry['server']):''):'Offline'); ?></span><?php endif; ?>
   <?php if($guild): ?><div class="armory-guild"><?php echo \WebEngine\Backend\Character\PublicArmory::crest((string)$guild['mark']); ?><span><?php if(config('guild_profiles',true)): ?><a href="<?php echo $escape(__BASE_URL__.'profile/guild/req/'.rawurlencode((string)$guild['guild_name']).'/'); ?>"><?php echo $escape($guild['guild_name']); ?></a><?php else: echo $escape($guild['guild_name']); endif; ?><small><?php echo strcasecmp($guild['master'],$cData[1])===0?'Guild Master':(((int)($guild['role']??0)===32)?'Battle Master':(((int)($guild['role']??0)===64)?'Assistant Master':'Member')); ?></small></span></div><?php endif; ?>
   <?php require __DIR__.'/profiles/discord.php'; ?>
  </div>
  <div class="armory-kpis"><div><small>Level</small><strong><?php echo number_format((int)$cData[3]); ?></strong></div><div><small>Resets / Grand resets</small><strong><?php echo number_format((int)$cData[4]).' / '.number_format((int)$cData[11]); ?></strong></div><div class="armory-pk <?php echo $pkStyle; ?>"><small>PK status</small><strong><?php echo $pkLabel; ?></strong><small><?php echo number_format((int)($telemetry['pk_kills']??$cData[10])); ?> kills</small></div></div>
 </header>
 <div class="armory-layout">
  <section class="armory-card"><h2><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Equipped Armory</h2><?php if(!$showInventory): ?><p>Equipment visibility is disabled by the administrator.</p><?php elseif($armoryView): echo $armory->equipment($armoryView,$avatarUrl);else: ?><p role="status"><?php echo $escape($armoryError); ?></p><?php endif; ?></section>
  <aside><?php if(mconfig('stats'))echo \WebEngine\Backend\Character\Armory::attributes($profileStats,$maxStatLimit);else echo '<section class="armory-card"><p>Detailed attributes are hidden.</p></section>'; ?>
   <section class="armory-records"><h2>Battle &amp; Event Records</h2><dl><div><dt>Last known location</dt><dd><?php echo $escape($custom['map_list'][(int)$cData[16]]??('Map '.(int)$cData[16])); ?></dd></div></dl>
   <?php if($rankingPositions): ?><div class="armory-event-grid"><?php foreach($rankingPositions as $ranking): ?><a href="<?php echo $escape(__BASE_URL__.'rankings/'.rawurlencode($ranking['slug']).'/'); ?>"><span><?php echo $escape($ranking['title']); ?></span><strong>#<?php echo (int)$ranking['position']; ?></strong></a><?php endforeach; ?></div><?php else: ?><p>No supported event ranking records are available.</p><?php endif; ?>
   </section>
  </aside>
 </div>
</section>