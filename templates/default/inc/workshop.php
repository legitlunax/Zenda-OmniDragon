<?php
if(!defined('access'))exit;
$esc=static function($value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');};
$workshopHero=\WebEngine\Backend\PublicSite\Presentation::instance()->heroCopy('workshop');
$workshopCopy=\WebEngine\Backend\PublicSite\Presentation::instance()->workshopCopy();
$selected=$workshopView['recipe']??null;
$activeTab=($workshopView['active_tab']??'recipes')==='workbench'?'workbench':'recipes';
$payload=$workshopView['payload']??['slots'=>[],'bindings'=>[],'character'=>''];
$warehouse=$workshopView['warehouse']??['items'=>[],'width'=>8,'height'=>15];
$recipeCards=$workshopView['recipe_cards']??[];
$recipeCard=$workshopView['recipe_card']??null;
$receipt=$workshopView['receipt']??null;
$workshopBase=__BASE_URL__.'usercp/workshop/';
$tabUrl=static function(string $tab,?int $recipe=null)use($workshopBase):string{return $workshopBase.'?tab='.$tab.($recipe!==null?'&recipe='.$recipe:'');};
$workshopCss=is_file(__PATH_TEMPLATE_ROOT__.'css/workshop.css')?__PATH_TEMPLATE_CSS__.'workshop.css':__BASE_URL__.'templates/default/css/workshop.css';
$workshopJs=is_file(__PATH_TEMPLATE_ROOT__.'js/workshop.js')?__PATH_TEMPLATE_JS__.'workshop.js':__BASE_URL__.'templates/default/js/workshop.js';
$workshopCardSequence=0;
$renderCard=static function(array $card,array $cardOptions=[])use($esc,&$workshopCardSequence):void{
    $cardId='workshop-item-'.(++$workshopCardSequence);
    require __DIR__.'/workshop/item-card.php';
};
?>
<link rel="stylesheet" href="<?php echo $esc($workshopCss); ?>">
<?php echo \WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver::scriptTag(); ?>
<section class="mu-workshop<?php echo $activeTab==='recipes'?' workshop-catalog-view':''; ?>" data-workshop>
    <header class="workshop-hero">
        <div><span class="workshop-eyebrow"><?php echo $esc($workshopHero['eyebrow']); ?></span><h2><?php echo $esc($workshopHero['title']); ?></h2><p><?php echo $esc($workshopHero['lead']); ?></p></div>
        <div class="workshop-hero-side"><span class="workshop-storage-badge"><i class="fa-solid fa-vault" aria-hidden="true"></i> <?php echo $esc($workshopHero['storage']); ?></span><a class="workshop-market-link" href="<?php echo $esc(__BASE_URL__.'usercp/itemmarket/'); ?>"><?php echo $esc($workshopHero['market']); ?> &rarr;</a></div>
    </header>
    <nav class="workshop-tabs" aria-label="Workshop sections">
        <a href="<?php echo $esc($tabUrl('recipes')); ?>" class="workshop-tab<?php echo $activeTab==='recipes'?' is-active':''; ?>" data-workshop-tab="recipes"<?php echo $activeTab==='recipes'?' aria-current="page"':''; ?>><i class="fa-solid fa-book-open" aria-hidden="true"></i><span><?php echo $esc($workshopHero['recipes']); ?></span><small><?php echo count($recipeCards); ?></small></a>
        <a href="<?php echo $esc($tabUrl('workbench',$selected!==null?(int)$selected['id']:null)); ?>" class="workshop-tab<?php echo $activeTab==='workbench'?' is-active':''; ?>" data-workshop-tab="workbench"<?php echo $activeTab==='workbench'?' aria-current="page"':''; ?>><i class="fa-solid fa-hammer" aria-hidden="true"></i><span><?php echo $esc($workshopHero['workbench']); ?></span><?php if(is_array($receipt)): ?><small><?php echo $esc($workshopHero['latest_result']); ?></small><?php elseif($selected!==null): ?><small><?php echo $esc($workshopHero['recipe_loaded']); ?></small><?php endif; ?></a>
    </nav>
    <?php if(is_array($workshopView['flash']??null)):$flash=$workshopView['flash']; ?>
        <div class="workshop-notice workshop-notice-<?php echo $esc($flash['type']??'info'); ?>" role="status"><?php echo $esc($flash['text']??''); ?><?php if(!empty($flash['transaction_id'])): ?><small>Mix #<?php echo (int)$flash['transaction_id']; ?> &middot; <?php echo $esc($workshopCopy['success_chance']); ?> <?php echo $esc(number_format(($flash['rate']??0)/100,2)); ?>%</small><?php endif; ?></div>
    <?php endif; ?>
    <?php foreach($workshopView['pending']??[] as $pending): ?>
        <div class="workshop-notice workshop-pending"><div><strong><?php echo $esc($workshopCopy['pending_title']); ?></strong><p><?php echo $esc($workshopCopy['pending_lead']); ?></p></div><form method="post" action="<?php echo $esc($workshopBase); ?>"><?php echo csrf_field(); ?><input type="hidden" name="workshop_action" value="recover"><input type="hidden" name="workshop_nonce" value="<?php echo $esc($pending['nonce']); ?>"><button type="submit" class="workshop-button workshop-button-secondary"><?php echo $esc($workshopCopy['pending_action']); ?></button></form></div>
    <?php endforeach; ?>
    <form id="workshop-recipe-navigation" method="get" action="<?php echo $esc($workshopBase); ?>">
        <input type="hidden" name="tab" value="workbench">
        <input type="hidden" name="vault" value="<?php echo (int)($workshopView['selected_vault']??0); ?>">
    </form>
    <?php if($activeTab==='recipes'): ?>
        <div class="workshop-machine-intro">
            <aside class="workshop-panel workshop-machine-picker"><?php require __DIR__.'/workshop/mix-selector.php'; ?></aside>
            <div class="workshop-panel workshop-machine-welcome"><span class="workshop-eyebrow">COMBINATION CHAMBER</span><h3>Chaos Machine</h3><div class="workshop-machine-sigil" aria-hidden="true">&#10022;</div><p>Select a mix on the left to open the machine inventory.</p><small>Place materials &rarr; inspect the result &rarr; begin your mix</small></div>
        </div>
        <?php require __DIR__.'/workshop/recipes.php'; ?>
    <?php else:require __DIR__.'/workshop/workbench.php';endif; ?>
</section>
<script src="<?php echo $esc($workshopJs); ?>" defer></script>
