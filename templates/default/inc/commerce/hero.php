<?php if(!defined('access'))exit; ?>
<header class="commerce-hero commerce-hero-<?php echo $shopMode; ?>">
    <div class="commerce-hero-art" aria-hidden="true"></div>
    <div class="commerce-hero-content"><span class="commerce-eyebrow"><i class="fa-solid <?php echo $shopMode==='store'?'fa-crown':'fa-star'; ?>" aria-hidden="true"></i> <?php echo $e($t($shopMode.'Kicker')); ?></span>
        <h1><?php echo $e($shopTitle); ?></h1><h2><?php echo $e($t($shopMode.'Intro')); ?></h2><p><?php echo $e($t($shopMode.'Text')); ?></p>
        <div class="commerce-hero-links"><a href="#<?php echo $shopMode==='store'?'commerce-packages':'commerce-vote-sites'; ?>"><?php echo $e($t($shopMode==='store'?'browse':'earn')); ?> <i class="fa-solid fa-arrow-down" aria-hidden="true"></i></a><a href="#commerce-history"><?php echo $e($t('viewHistory')); ?> <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div>
    </div>
    <div class="commerce-hero-mark" aria-hidden="true"><i class="fa-solid <?php echo $shopMode==='store'?'fa-crown':'fa-check-to-slot'; ?>"></i></div>
</header>
