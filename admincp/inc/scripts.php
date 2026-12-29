<?php
/** AdminCP scripts, loaded after the panel markup. */
require __DIR__.'/asset-options.php';
?>
  <?php if($admincpModule==='phrases'): ?><script src="js/languages.js?v=<?php echo filemtime(__DIR__.'/../js/languages.js'); ?>" defer></script><?php endif; ?>
  <script src="assets/libs/jquery/dist/jquery.min.js" defer></script>
  <!-- Bootstrap tether Core JavaScript -->
  <script src="assets/libs/bootstrap/dist/js/bootstrap.bundle.min.js" defer></script>
  <?php if($adminNeedsDataTables): ?><script src="assets/extra-libs/DataTables/datatables.min.js" defer></script><?php endif; ?>
  
  <!--Wave Effects -->
  <script src="js/waves.js" defer></script>
  <!--Menu sidebar -->
  
  <!--Custom JavaScript -->
  
  <script src="js/configuration.js?v=<?php echo filemtime(__DIR__.'/../js/configuration.js'); ?>" defer></script>
  <script src="js/configuration-commerce.js?v=<?php echo filemtime(__DIR__.'/../js/configuration-commerce.js'); ?>" defer></script>
  <?php if($admincpModule === 'managenews'): ?><script src="js/news.js?v=<?php echo filemtime(__DIR__.'/../js/news.js'); ?>" defer></script><?php endif; ?>
  <?php if(in_array($admincpModule,['navbar','usercp'],true)): ?><script src="js/menu-workspace.js?v=<?php echo filemtime(__DIR__.'/../js/menu-workspace.js'); ?>" defer></script><?php endif; ?>
  <?php if($admincpModule === 'creditsconfigs'): ?><script src="js/currencies.js?v=<?php echo filemtime(__DIR__.'/../js/currencies.js'); ?>" defer></script><?php endif; ?>
  <?php if($admincpModule === 'vipconfigs'): ?><script src="js/vip-config.js?v=<?php echo filemtime(__DIR__.'/../js/vip-config.js'); ?>" defer></script><?php endif; ?>
  <?php if($admincpModule === 'giftcodes'||($admincpModule==='modules_manager'&&($_GET['config']??null)==='giftcodes')): ?><script src="js/giftcodes.js?v=<?php echo filemtime(__DIR__.'/../js/giftcodes.js'); ?>" defer></script><?php endif; ?>
  <?php if($admincpModule === 'lottery'||($admincpModule==='modules_manager'&&($_GET['config']??null)==='lottery')): ?><script src="js/lottery.js?v=<?php echo filemtime(__DIR__.'/../js/lottery.js'); ?>" defer></script><?php endif; ?>
  <?php if($admincpModule === 'castlesiege'||($admincpModule==='modules_manager'&&($_GET['config']??null)==='castlesiege')): ?><script src="js/castlesiege-rewards.js?v=<?php echo filemtime(__DIR__.'/../js/castlesiege-rewards.js'); ?>" defer></script><?php endif; ?>
  <?php if($admincpModule==='vipshop'||($admincpModule==='modules_manager'&&($_GET['config']??null)==='vipshop')): ?><script src="js/vipshop-workspace.js?v=<?php echo filemtime(__DIR__.'/../js/vipshop-workspace.js'); ?>" defer></script><script src="js/vipshop-orders.js?v=<?php echo filemtime(__DIR__.'/../js/vipshop-orders.js'); ?>" defer></script><script src="js/xsolla-settings.js?v=<?php echo filemtime(__DIR__.'/../js/xsolla-settings.js'); ?>" defer></script><?php endif; ?>
  <?php if(in_array($admincpModule,['modules_manager','accountservices','commerce_core','publiccontent','guilds','marketchar','events','voteshop','socialshares','discordlink'],true)&&($_GET['config']??null)!=='vipshop'): ?><script src="js/module-workspace.js?v=<?php echo filemtime(__DIR__.'/../js/module-workspace.js'); ?>" defer></script><?php endif; ?>
  <?php if(in_array($admincpModule,['backend_commerce','commerce_core'],true)||($admincpModule==='modules_manager'&&($_GET['config']??null)==='commerce_core')): ?><script src="js/commerce-catalog.js?v=<?php echo filemtime(__DIR__.'/../js/commerce-catalog.js'); ?>" defer></script><script src="js/commerce-recipes.js?v=<?php echo filemtime(__DIR__.'/../js/commerce-recipes.js'); ?>" defer></script><?php endif; ?>
  <?php $adminNeedsBattlePass=(in_array($admincpModule,['backend_commerce','commerce_core'],true)&&($_GET['member']??null)==='battlepass')||($admincpModule==='modules_manager'&&($_GET['config']??null)==='commerce_core'&&($_GET['member']??null)==='battlepass'); if($adminNeedsBattlePass): ?><script src="assets/libs/bootstrap-datepicker/dist/js/bootstrap-datepicker.min.js?v=<?php echo filemtime(__DIR__.'/../assets/libs/bootstrap-datepicker/dist/js/bootstrap-datepicker.min.js'); ?>" defer></script><script src="js/battlepass-admin.js?v=<?php echo filemtime(__DIR__.'/../js/battlepass-admin.js'); ?>" defer></script><?php endif; ?>
  <?php if(in_array($admincpModule,['backend','connection_settings'],true)): ?><script src="js/backend.js?v=<?php echo filemtime(__DIR__.'/../js/backend.js'); ?>" defer></script><?php endif; ?>
  <script src="js/admincp.js?v=<?php echo filemtime(__DIR__.'/../js/admincp.js'); ?>" defer></script>
  <script src="js/admin-workspaces.js?v=<?php echo filemtime(__DIR__.'/../js/admin-workspaces.js'); ?>" defer></script>
  <?php if($admincpModule==='architecture_audit'): ?><script src="js/architecture-audit.js?v=<?php echo filemtime(__DIR__.'/../js/architecture-audit.js'); ?>" defer></script><?php endif; ?>
