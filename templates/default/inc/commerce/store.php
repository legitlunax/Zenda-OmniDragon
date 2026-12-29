<?php if(!defined('access'))exit; ?>
<div class="commerce-page commerce-store">
<?php require __DIR__.'/hero.php';require __DIR__.'/status.php'; ?>
<form action="<?php echo __BASE_URL__; ?>usercp/vipshop" method="post" class="commerce-form" data-commerce-form data-config="<?php echo $e(json_encode($shopClient,JSON_INVALID_UTF8_SUBSTITUTE)); ?>">
    <?php echo csrf_field(); ?><input type="hidden" name="quantity" value="1"><input type="hidden" name="vip_days" value="<?php echo $defaultDays; ?>">
    <div class="commerce-layout"><section id="commerce-packages" class="commerce-catalog"><?php require __DIR__.'/catalog.php'; ?></section><?php require __DIR__.'/summary.php'; ?></div>
</form>
<?php require __DIR__.'/history.php'; ?>
</div>
