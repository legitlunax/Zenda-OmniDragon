<?php if(!defined('access'))exit; ?>
<?php $marketClasses=$marketClasses??[]; ?>
 <header class="exchange-section-heading"><div><span class="exchange-eyebrow">DISCOVER YOUR NEXT MAIN</span><h2>Characters on Sale</h2><p>Compare progression. Inspect every item. Find your perfect fit.</p></div><span class="exchange-summary"><?php echo count($marketBrowse['rows']); ?> shown · Page <?php echo (int)$page; ?></span></header>
 <form class="exchange-filters" method="get" action="<?php echo $esc($marketUrl); ?>" data-exchange-filter>
  <input type="hidden" name="tab" value="browse">
  <div class="exchange-class-pills" aria-label="Character class"><label><input type="radio" name="class" value=""<?php echo $filters['class']===''?' checked':''; ?>>All</label><?php foreach($marketClasses as $family=>$label){ ?><label><input type="radio" name="class" value="<?php echo (int)$family; ?>"<?php echo $filters['class']===(string)$family?' checked':''; ?>><?php echo $esc($label); ?></label><?php } ?></div>
  <label>Minimum resets<input class="form-control" type="number" min="0" max="2000000000" name="min_resets" value="<?php echo $esc($filters['min_resets']); ?>"></label><label>Maximum resets<input class="form-control" type="number" min="0" max="2000000000" name="max_resets" value="<?php echo $esc($filters['max_resets']); ?>"></label>
  <label>Currency<select class="form-control" name="currency"><option value="">All supported currencies</option><option value="<?php echo $esc($marketCurrency['reference']); ?>"<?php echo $filters['currency']===$marketCurrency['reference']?' selected':''; ?>><?php echo $esc($marketCurrency['title']); ?></option></select></label>
  <label>Sort<select class="form-control" name="sort"><?php foreach(['newest'=>'Newly listed','price'=>'Price: low to high','resets'=>'Highest resets'] as $key=>$label): ?><option value="<?php echo $key; ?>"<?php echo $filters['sort']===$key?' selected':''; ?>><?php echo $esc($label); ?></option><?php endforeach; ?></select></label>
  <label>Character name<input class="form-control" name="q" maxlength="10" pattern="[A-Za-z0-9_]*" value="<?php echo $esc($query); ?>" placeholder="Search by name…" autocomplete="off"></label><div class="exchange-filter-actions"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Apply filters</button><a href="<?php echo $esc($marketUrl); ?>">Reset</a></div>
 </form>
 <div class="exchange-grid">
 <?php foreach($marketBrowse['rows'] as $listing):
    $stats=$listing;$preview=null;$snapshotError=null;
    try{\WebEngine\Backend\Character\InventorySnapshot::assertMatches($listing,(string)($listing['inventory_snapshot']??''));$metadata=json_decode((string)($listing['snapshot_metadata']??''),true,32,JSON_THROW_ON_ERROR);if(!is_array($metadata))throw new DomainException('Snapshot unavailable.');$stats=$metadata['stats']??$listing;$preview=$armory->decode($listing['inventory_snapshot'],$metadata);}catch(Throwable $error){$snapshotError='Inspection unavailable — seller must withdraw and re-list.';}
    $name=$listing['character_name'];$mySale=strcasecmp($account,$listing['seller'])===0;$class=(int)($stats['Class']??$listing['Class']);$classLabel=\WebEngine\Backend\Game\CharacterClasses::name($class,is_array(custom('character_class'))?custom('character_class'):[]);
    $points=0;foreach(['Strength','Dexterity','Vitality','Energy','Leadership'] as $stat)$points+=(int)($stats[$stat]??0);
 ?>
  <?php require __DIR__.'/listing-card.php'; ?>
 <?php endforeach; ?>
 </div>
  <?php if(!$marketBrowse['rows']): ?><div class="exchange-empty"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><h3>No characters match your filters</h3><p>Try another class, widen the reset range, or check back for new listings.</p><a class="btn btn-default" href="<?php echo $esc($marketUrl); ?>">Clear filters</a></div><?php endif; ?>
 <nav class="cp-market-pagination" aria-label="Market pages"><span>Page <?php echo (int)$page; ?></span><?php foreach([-1=>'Previous',1=>'Next'] as $delta=>$label){if(($delta<0&&$page<=1)||($delta>0&&!$marketBrowse['has_more']))continue;echo '<a href="'.$esc($marketUrl.'?'.http_build_query(array_merge($filters,['q'=>$query,'market_page'=>$page+$delta]))).'">'.$label.'</a>';} ?></nav>
 <noscript><p>JavaScript is required for purchase confirmation dialogs. Armory inspection, filters and seller management remain available without it.</p></noscript>
