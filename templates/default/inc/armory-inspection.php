<?php if(!defined('access'))exit; ?>
<section class="exchange-inspection" data-exchange-inspection>
 <header><h1><?php echo $esc($listing['character_name']); ?> — Sale snapshot</h1><p>Captured at listing: <?php echo $esc($listing['created_at']); ?> UTC. All equipment and bag items below are included.</p><a href="<?php echo $esc($marketUrl); ?>">Back to market</a></header>
 <div class="exchange-inspection-tabs" role="tablist" aria-label="Inspection sections"><button type="button" role="tab" id="inspect-equipment-tab" aria-selected="true" aria-controls="inspect-equipment" data-inspection-tab="inspect-equipment">Equipment &amp; stats</button><button type="button" role="tab" id="inspect-bag-tab" aria-selected="false" aria-controls="inspect-bag" tabindex="-1" data-inspection-tab="inspect-bag">Included inventory</button></div>
 <div id="inspect-equipment" role="tabpanel" aria-labelledby="inspect-equipment-tab" class="armory-layout"><?php echo $armory->equipment($view,getPlayerClassAvatar((int)($metadata['stats']['Class']??0),false)).\WebEngine\Backend\Character\Armory::attributes($metadata['stats']??[],$maximum); ?></div>
 <div id="inspect-bag" role="tabpanel" aria-labelledby="inspect-bag-tab" hidden><?php echo $armory->bag($view); ?></div>
</section>
<noscript><style>#inspect-bag[hidden]{display:block!important}</style></noscript>