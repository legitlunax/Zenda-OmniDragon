<?php
/** Market shell; each tab has its own view and ordinary GET fallback. */
if(!defined('access'))exit;
$marketUrl=__BASE_URL__.'usercp/myaccount/?'.http_build_query(['service'=>'market','char'=>$current['Name']??'']);
$marketForm=static function(string $action,?int $listing=null,string $tab='browse')use($esc,$current){
    echo csrf_field().'<input type="hidden" name="market_action" value="'.$esc($action).'"><input type="hidden" name="market_tab" value="'.$esc($tab).'"><input type="hidden" name="request_id" value="'.$esc($_SESSION['character_request_id']).'"><input type="hidden" name="character" value="'.$esc($current['Name']??'').'">';
    if($listing!==null)echo '<input type="hidden" name="listing_id" value="'.$listing.'">';
};
if($selectedService!=='market'){echo '<a class="btn btn-primary" href="'.$esc($marketUrl).'">'.$esc($tr('Open character market')).'</a>';return;}
if($marketError!==null){echo '<p class="cp-market-notice">'.$esc($tr($marketError)).'</p>';return;}
$marketBrowse=$marketView['browse'];$marketConfig=$marketView['config'];$marketCurrency=$marketView['currency'];$myListing=$marketView['selected'];
$marketActiveListings=array_values(array_filter($marketView['owned'],static function(array $entry):bool{return $entry['state']==='listed';}));
$marketPastSales=array_values(array_filter($marketView['owned'],static function(array $entry):bool{return $entry['state']!=='listed';}));
$marketTabs=[];
foreach((\WebEngine\Backend\PublicSite\Presentation::instance()->market()['tabs']??[]) as $marketTabKey=>$marketTabMeta)
    $marketTabs[$marketTabKey]=[$marketTabMeta['label']??$marketTabKey,$marketTabMeta['subtitle']??'',$marketTabMeta['icon']??'fa-gears'];
?>
<div class="cp-market" data-cp-market data-market-tab="<?php echo $esc($marketTab); ?>">
 <nav class="cp-market-tabs" role="tablist" aria-label="<?php echo $esc($tr('Market sections')); ?>">
 <?php foreach($marketTabs as $tab=>$meta): $active=$marketTab===$tab; ?>
  <a id="market-tab-<?php echo $tab; ?>" class="cp-market-tab<?php echo $active?' active':''; ?>" role="tab" aria-selected="<?php echo $active?'true':'false'; ?>" aria-controls="market-<?php echo $tab; ?>" tabindex="0" data-cp-market-tab="<?php echo $tab; ?>" href="<?php echo $esc($marketUrl.'&'.http_build_query(['market_tab'=>$tab,'q'=>$marketBrowse['query'],'market_page'=>$marketBrowse['page']])); ?>"><i class="fa-solid <?php echo $meta[2]; ?>" aria-hidden="true"></i><span><strong><?php echo $esc($tr($meta[0])); ?></strong><small><?php echo $esc($tr($meta[1])); ?></small></span></a>
 <?php endforeach; ?>
 </nav>
 <div class="cp-market-meta"><span><i class="fa-solid fa-coins" aria-hidden="true"></i> <?php echo $esc($marketCurrency['title']); ?></span><span><i class="fa-solid fa-lock" aria-hidden="true"></i> <?php echo $esc($tr('Both accounts must be offline.')); ?></span></div>
 <?php foreach($marketTabs as $tab=>$meta): ?>
 <section id="market-<?php echo $tab; ?>" class="cp-market-panel cp-market-<?php echo $tab; ?>" role="tabpanel" aria-labelledby="market-tab-<?php echo $tab; ?>" tabindex="0" data-cp-market-panel="<?php echo $tab; ?>"<?php echo $marketTab!==$tab?' hidden':''; ?>>
  <?php require __DIR__.'/market/'.$tab.'.php'; ?>
 </section>
 <?php endforeach; ?>
</div>
