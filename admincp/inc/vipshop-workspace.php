<?php
/** VIP Store workspace: Xsolla has an independent private settings form. */
$vipshopTabs=['general'=>['General','fas fa-sliders-h'],'products'=>['Products','fas fa-gem'],'paypal'=>['PayPal','fab fa-paypal'],'mercadopago'=>['MercadoPago','fas fa-wallet'],'tebex'=>['Tebex','fas fa-shopping-bag'],'paymentwall'=>['Paymentwall','fas fa-credit-card'],'stripe'=>['Stripe','fab fa-stripe'],'xsolla'=>['Xsolla','fas fa-credit-card'],'test'=>['Test payments','fas fa-flask'],'orders'=>['Latest orders','fas fa-receipt']];
$requestedTab=$_POST['vipshop_tab']??$_GET['vipshop_tab']??'general';
$vipshopTab=is_string($requestedTab)&&isset($vipshopTabs[$requestedTab])?$requestedTab:'general';
if(!isset($_POST['submit_xsolla_changes'])&&(isset($_POST['vipshop_resend'])||isset($_POST['vipshop_refund'])))$vipshopTab='orders';
$vipshopRoute=($_GET['module']??'modules_manager')==='vipshop'?'?module=vipshop':'?module=modules_manager&config=vipshop';
$vipshopEnabledMethods=count(array_filter(array_intersect_key($cfg['gateways']??[],array_flip(['paypal','mercadopago','tebex','paymentwall','stripe','test']))));
try {
    if(\WebEngine\Backend\Payments\Xsolla\Settings::load(backend()->root())->ready())++$vipshopEnabledMethods;
} catch(Throwable $error) {
    // Incomplete private settings do not count as an available payment method.
}
?>
<div class="admin-vipshop" data-vipshop-workspace>
<header class="vipshop-heading"><div><span class="vipshop-eyebrow">COMMERCE / VIP STORE</span><h1>VIP Store</h1><p>Manage your products, payment providers and recent purchases.</p></div><a href="?module=modules_manager" class="btn btn-outline-primary"><i class="fas fa-arrow-left" aria-hidden="true"></i> Module settings</a></header>
<div class="vipshop-summary"><div><i class="fas fa-store" aria-hidden="true"></i><span>Store status<strong><?php echo !empty($cfg['active'])?'Enabled':'Disabled'; ?></strong></span></div><div><i class="fas fa-coins" aria-hidden="true"></i><span>Checkout currency<strong><?php echo admincp_e($cfg['currency']??'USD'); ?></strong></span></div><div><i class="fas fa-credit-card" aria-hidden="true"></i><span>Payment methods<strong><?php echo $vipshopEnabledMethods; ?> enabled</strong></span></div></div>
<nav class="vipshop-tabs" role="tablist" aria-label="VIP Store sections">
<?php foreach($vipshopTabs as $id=>$tab): ?><a id="vipshop-tab-<?php echo $id; ?>" href="<?php echo admincp_e($vipshopRoute.'&vipshop_tab='.$id); ?>" role="tab" aria-controls="vipshop-panel-<?php echo $id; ?>" aria-selected="<?php echo $vipshopTab===$id?'true':'false'; ?>" tabindex="<?php echo $vipshopTab===$id?'0':'-1'; ?>" data-vipshop-tab="<?php echo $id; ?>"><i class="<?php echo $tab[1]; ?>" aria-hidden="true"></i><?php echo $tab[0]; ?></a><?php endforeach; ?>
</nav>
<form action="" method="post" id="vipshop-settings"<?php echo in_array($vipshopTab,['orders','xsolla'],true)?' hidden':''; ?>>
<?php echo csrf_field(); ?><input type="hidden" name="vipshop_tab" value="<?php echo $vipshopTab; ?>" data-vipshop-current>
<section id="vipshop-panel-general" class="vipshop-panel" role="tabpanel" aria-labelledby="vipshop-tab-general" data-vipshop-panel="general"<?php echo $vipshopTab==='general'?'':' hidden'; ?>>
<header class="vipshop-panel-heading"><h2>Store settings</h2><p>Set availability, pricing rules and the public address used for payments.</p></header>
<div class="vipshop-panel-body"><table class="table table-striped table-bordered table-hover module_config_tables">
	<tr>
		<th>Store Status<br/><span>Enable or disable the VIP store.</span></th>
		<td>
			<?php enabledisableCheckboxes('setting_active', $cfg['active'], 'Enabled', 'Disabled'); ?>
		</td>
	</tr>
	<tr>
		<th>Store Title<br/><span>Title shown to users.</span></th>
		<td>
			<input  class="input-xxlarge mu-admin-inline-style-001" type="text" name="setting_title" value="<?php echo htmlspecialchars($cfg['shop_title'] ?? 'VIP Store'); ?>"/>
		</td>
	</tr>
	<tr>
		<th>Currency<br/><span>ISO currency code used by PayPal and MercadoPago (example: USD).</span></th>
		<td>
			<?php echo admincfg_select('setting_currency',['USD'=>'USD — US dollar','ARS'=>'ARS — Argentine peso','EUR'=>'EUR — Euro','BRL'=>'BRL — Brazilian real','MXN'=>'MXN — Mexican peso','CLP'=>'CLP — Chilean peso','COP'=>'COP — Colombian peso','PEN'=>'PEN — Peruvian sol','UYU'=>'UYU — Uruguayan peso','GBP'=>'GBP — Pound sterling','CAD'=>'CAD — Canadian dollar','AUD'=>'AUD — Australian dollar'],strtoupper($cfg['currency']??'USD'),true); ?>
		</td>
	</tr>
	<tr>
		<th>Coin Multiplier Max<br/><span>Maximum amount multiplier buyers can select on coin packs (example: 100 = up to x100).</span></th>
		<td>
			<input class="mu-admin-inline-style-039" type="number" min="1" max="10000" step="1" name="setting_coins_mult" value="<?php echo (int)($cfg['coins_max_multiplier']??100); ?>"/>
		</td>
	</tr>
	<tr>
		<th>VIP Durations (days)<br/><span>Selectable VIP durations, comma separated (example: 7,15,30,60,90,365).</span></th>
		<td>
			<input class="mu-admin-inline-style-001"  type="text" name="setting_vip_durations" value="<?php echo htmlspecialchars(implode(',', is_array($cfg['vip_durations'] ?? null) ? $cfg['vip_durations'] : array(7,15,30,60,90,365))); ?>"/>
		</td>
	</tr>
	<tr>
		<th>VIP Bulk Discounts<br/><span>Progressive discount by duration, format "days_from=percent" comma separated (example: 60=10,90=20,365=30). Max discount: 30%.</span></th>
		<td>
			<?php
				$vipDiscDefault = '';
				if(is_array($cfg['vip_discounts'] ?? null)) {
					$pairs = array();
					foreach($cfg['vip_discounts'] as $st) if(is_array($st)) $pairs[] = (int)($st['days_from'] ?? 0).'='.(float)($st['discount'] ?? 0);
					$vipDiscDefault = implode(',', $pairs);
				}
			?>
			<input class="mu-admin-inline-style-001"  type="text" name="setting_vip_discounts" value="<?php echo htmlspecialchars($vipDiscDefault); ?>"/>
		</td>
	</tr>
	<tr>
		<th>Coins Bulk Discounts<br/><span>Progressive discount by multiplier, format "multiplier_from=percent" comma separated (example: 10=5,50=15,100=30). Max discount: 30%.</span></th>
		<td>
			<?php
				$coinDiscDefault = '';
				if(is_array($cfg['coins_discounts'] ?? null)) {
					$pairs = array();
					foreach($cfg['coins_discounts'] as $st) if(is_array($st)) $pairs[] = (int)($st['multiplier_from'] ?? 0).'='.(float)($st['discount'] ?? 0);
					$coinDiscDefault = implode(',', $pairs);
				}
			?>
			<input class="mu-admin-inline-style-001"  type="text" name="setting_coins_discounts" value="<?php echo htmlspecialchars($coinDiscDefault); ?>"/>
		</td>
	</tr>
</table>

<table class="table table-striped table-bordered table-hover module_config_tables">
	<tr>
		<th>Site Base URL<br/><span>Your actual public website address. Leave blank to use the detected address; example.com placeholders are ignored.</span></th>
		<td><input class="mu-admin-inline-style-001" type="url" name="setting_site_base_url" value="<?php echo admincp_e(\WebEngine\Backend\Payments\CallbackUrls::example((string)($cfg['site_base_url']??''))?'':($cfg['site_base_url']??'')); ?>" placeholder="https://your-domain.com/"/></td>
	</tr>
</table>
</div></section>
<section id="vipshop-panel-products" class="vipshop-panel" role="tabpanel" aria-labelledby="vipshop-tab-products" data-vipshop-panel="products"<?php echo $vipshopTab==='products'?'':' hidden'; ?>>
<header class="vipshop-panel-heading"><h2>Products & benefits</h2><p>Configure VIP tiers and currency packs available in your store.</p></header>
<div class="vipshop-panel-body">
<p>Add products with a unique code, or mark a product for removal and save. Existing purchases keep their saved benefits. Inactive products can remain incomplete until you enable them. VIP products use game levels 1, 2 or 3, with one enabled product per level.</p>
<?php
$currencyShop = new VIPShop(null, $cfg);
$currencyChoices = ['' => 'Select a configured currency'];
try { $currencyChoices += $currencyShop->accountCurrencyLabels(); }
catch(Throwable $error) { echo '<p class="text-warning">Currencies could not be loaded. Inactive products can still be saved or removed.</p>'; }
foreach(['vips' => 'VIP products', 'coins' => 'Currency packs'] as $category => $heading):
    $productRows = array_values(is_array($cfg[$category] ?? null) ? $cfg[$category] : []);
?>
<h3><?php echo $heading; ?></h3>
<?php if($category === 'vips'): ?><p>Descriptions and perks also appear in Community Rewards. Add one benefit per line.</p>
<?php else: ?><p>Select a currency from <a href="?module=creditsconfigs">Credits Configurations</a>. Its database mapping and offline requirement apply to delivery. Preserve currency configurations needed by existing purchases.</p><?php endif; ?>
<div data-shop-product-list="<?php echo $category; ?>">
<?php foreach($productRows as $idx => $pack) {
    if($category === 'coins') {
        try { $pack['credit_type'] = $currencyShop->creditReference($pack['credit_type'] ?? ''); }
        catch(Throwable $error) { /* Keep missing saved currencies visible for inactive drafts. */ }
    }
    vipshopProductEditor($category, $idx, $pack, $currencyChoices);
}
vipshopProductEditor($category, count($productRows), [], $currencyChoices); ?>
</div>
<template data-shop-product-template="<?php echo $category; ?>"><?php vipshopProductEditor($category, '__INDEX__', [], $currencyChoices); ?></template>
<button type="button" class="btn btn-primary" data-shop-product-add="<?php echo $category; ?>">Add <?php echo $category === 'vips' ? 'VIP product' : 'currency pack'; ?></button>
<?php endforeach; ?>
<p class="help-block">Changes apply when you save. Uncheck Remove product to undo a removal before saving. Save new products before assigning payment-provider mappings.</p>
</div></section>
<section id="vipshop-panel-paypal" class="vipshop-panel" role="tabpanel" aria-labelledby="vipshop-tab-paypal" data-vipshop-panel="paypal"<?php echo $vipshopTab==='paypal'?'':' hidden'; ?>>
<header class="vipshop-panel-heading"><h2>PayPal</h2><p>Configure checkout credentials, payment mode and callback URLs.</p></header>
<div class="vipshop-panel-body"><table class="table table-striped table-bordered table-hover module_config_tables">
	<tr>
		<th class="mu-admin-inline-style-002" >PayPal<br/><span>Show/hide PayPal in the store.</span></th>
		<td><?php enabledisableCheckboxes('setting_gw_paypal', $cfg['gateways']['paypal'] ?? false, 'Enabled', 'Disabled'); ?></td>
	</tr>
</table>
<h3>Credentials</h3>
<table class="table table-striped table-bordered table-hover module_config_tables">
	<tr>
		<th>PayPal Seller Email<br/><span>Email of the PayPal account that will receive the payments.</span></th>
		<td><input class="mu-admin-inline-style-001" type="email" maxlength="254" name="setting_paypal_email" value="<?php echo admincp_e($cfg['paypal_email']??''); ?>"/></td>
	</tr>
	<tr>
		<th>PayPal Client ID<br/><span>From your PayPal REST app (developer.paypal.com). With the secret, enables the modern checkout (recommended).</span></th>
		<td><input class="mu-admin-inline-style-001"  type="text" name="setting_paypal_client_id" value="<?php echo htmlspecialchars($cfg['paypal_client_id'] ?? ''); ?>"/></td>
	</tr>
	<tr>
		<th>PayPal Client Secret<br/><span>From your PayPal REST app. Required to use the modern REST checkout.</span></th>
		<td><input class="mu-admin-inline-style-001" type="password" name="setting_paypal_secret" value="" autocomplete="new-password" placeholder="<?php echo empty($cfg['paypal_client_secret'])?'Not configured':'Client secret saved'; ?>"/><p class="help-block">Leave blank to keep the current secret. Enter a value to replace it.</p><label><input type="checkbox" name="setting_paypal_secret_clear" value="1"> Clear saved secret</label></td>
	</tr>
	<tr>
		<th>PayPal Webhook ID<br/><span>Optional. From your REST app's Webhooks page. If set, incoming webhooks are signature-verified.</span></th>
		<td><input class="mu-admin-inline-style-001"  type="text" name="setting_paypal_webhook_id" value="<?php echo htmlspecialchars($cfg['paypal_webhook_id'] ?? ''); ?>"/></td>
	</tr>
	<tr>
		<th>Sandbox<br/><span>Test payments with the PayPal sandbox.</span></th>
		<td><?php enabledisableCheckboxes('setting_paypal_sandbox', $cfg['paypal_enable_sandbox'] ?? false, 'Sandbox', 'Live'); ?></td>
	</tr>
</table>

<h3>Callback overrides</h3><table class="table table-striped table-bordered table-hover module_config_tables">
	<tr>
		<th>PayPal Webhook URL<br/><span>Where PayPal sends checkout/payment events. Leave empty for default (site base + api/vipshop/paypal.php).</span></th>
		<td><input class="mu-admin-inline-style-001"  type="text" name="setting_paypal_webhook_url" value="<?php echo htmlspecialchars($cfg['paypal_webhook_url'] ?? ''); ?>"/></td>
	</tr>
	<tr>
		<th>PayPal Return URL<br/><span>Where the buyer lands after approving the payment. Can contain {order_token}. Leave empty for default.</span></th>
		<td><input class="mu-admin-inline-style-001"  type="text" name="setting_paypal_return_url" value="<?php echo htmlspecialchars($cfg['paypal_return_url'] ?? ''); ?>"/></td>
	</tr>
	<tr>
		<th>PayPal Cancel URL<br/><span>Where the buyer lands if they cancel. Can contain {order_token}. Leave empty for default.</span></th>
		<td><input class="mu-admin-inline-style-001"  type="text" name="setting_paypal_cancel_url" value="<?php echo htmlspecialchars($cfg['paypal_cancel_url'] ?? ''); ?>"/></td>
	</tr>
</table>
<div class="vipshop-endpoints"><h3>Current payment URLs</h3><p>Use these saved URLs in your provider dashboard. Save changes to update them.</p><?php try { $shopUrls=backend()->services()->get('payments.shop'); foreach(['Webhook'=>$shopUrls->paypalWebhookUrl(),'Return'=>$shopUrls->paypalReturnUrl(),'Cancel'=>$shopUrls->paypalCancelUrl('{order_token}')] as $label=>$url) echo '<div><strong>'.admincp_e($label).'</strong><code>'.admincp_e($url).'</code></div>'; } catch(Throwable $ex) { echo '<p class="text-danger">'.admincp_e($ex->getMessage()).'</p>'; } ?></div></div></section>
<section id="vipshop-panel-mercadopago" class="vipshop-panel" role="tabpanel" aria-labelledby="vipshop-tab-mercadopago" data-vipshop-panel="mercadopago"<?php echo $vipshopTab==='mercadopago'?'':' hidden'; ?>>
<header class="vipshop-panel-heading"><h2>MercadoPago</h2><p>Configure credentials, payment mode and the payment notification URL.</p></header>
<div class="vipshop-panel-body"><table class="table table-striped table-bordered table-hover module_config_tables">
	<tr>
		<th>MercadoPago<br/><span>Show/hide MercadoPago in the store.</span></th>
		<td><?php enabledisableCheckboxes('setting_gw_mercadopago', $cfg['gateways']['mercadopago'] ?? false, 'Enabled', 'Disabled'); ?></td>
	</tr>
</table>
<h3>Credentials</h3>
<table class="table table-striped table-bordered table-hover module_config_tables">
	<tr>
		<th>MercadoPago Access Token<br/><span>Production (APP_USR-...) or test (TEST-...) access token.</span></th>
		<td><input class="mu-admin-inline-style-001" type="password" name="setting_mp_access_token" value="" autocomplete="new-password" placeholder="<?php echo empty($cfg['mercadopago_access_token'])?'Not configured':'Access token saved'; ?>"/><p class="help-block">Leave blank to keep the current token. Enter a value to replace it.</p><label><input type="checkbox" name="setting_mp_access_token_clear" value="1"> Clear saved token</label></td>
	</tr>
	<tr>
		<th>MercadoPago Public Key<br/><span>From your MercadoPago developer dashboard (APP_USR-...-public / TEST-...). Used by the new Orders API flow.</span></th>
		<td><input class="mu-admin-inline-style-001"  type="text" name="setting_mp_public_key" value="<?php echo htmlspecialchars($cfg['mercadopago_public_key'] ?? ''); ?>"/></td>
	</tr>
	<tr>
		<th>Sandbox<br/><span>Use MercadoPago sandbox credentials.</span></th>
		<td><?php enabledisableCheckboxes('setting_mp_sandbox', $cfg['mercadopago_sandbox'] ?? false, 'Sandbox', 'Live'); ?></td>
	</tr>
</table>

<h3>Callback override</h3><table class="table table-striped table-bordered table-hover module_config_tables">
<?php foreach(['return'=>'Successful payment return URL','pending'=>'Pending payment return URL','cancel'=>'Failed payment return URL'] as $suffix=>$label): ?>
<tr><th><?php echo admincp_e($label); ?><?php if($suffix==='cancel'): ?><br><span>Optional {order_token} inserts the pending order token.</span><?php endif; ?></th><td><input type="url" name="setting_mercadopago_<?php echo $suffix; ?>_url" maxlength="2048" value="<?php echo admincp_e($cfg['mercadopago_'.$suffix.'_url']??''); ?>" placeholder="Automatic: your website URL"></td></tr>
<?php endforeach; ?>
	<tr>
		<th>MercadoPago Webhook URL<br/><span>Where MercadoPago sends payment/order events. Leave empty for default (site base + api/vipshop/mercadopago.php).</span></th>
		<td><input class="mu-admin-inline-style-001"  type="text" name="setting_mp_webhook_url" value="<?php echo htmlspecialchars($cfg['mercadopago_webhook_url'] ?? ''); ?>"/></td>
	</tr>
</table>
<div class="vipshop-endpoints"><h3>Current payment URLs</h3><p>Use these saved URLs in your provider dashboard. Save changes to update them.</p><?php try { $shopUrls=backend()->services()->get('payments.shop'); echo '<div><strong>Webhook</strong><code>'.admincp_e($shopUrls->mercadopagoWebhookUrl()).'</code></div>'; } catch(Throwable $ex) { echo '<p class="text-danger">'.admincp_e($ex->getMessage()).'</p>'; } ?></div></div></section>
<section id="vipshop-panel-tebex" class="vipshop-panel" role="tabpanel" aria-labelledby="vipshop-tab-tebex" data-vipshop-panel="tebex"<?php echo $vipshopTab==='tebex'?'':' hidden'; ?>>
<header class="vipshop-panel-heading"><h2>Tebex</h2><p>Connect your webstore and map packages to VIP tiers or currency packs.</p></header>
<div class="vipshop-panel-body"><?php include __PATH_ADMINCP_INC__.'vipshop.tebex.php'; ?></div></section>
<section id="vipshop-panel-paymentwall" class="vipshop-panel" role="tabpanel" aria-labelledby="vipshop-tab-paymentwall" data-vipshop-panel="paymentwall"<?php echo $vipshopTab==='paymentwall'?'':' hidden'; ?>>
<header class="vipshop-panel-heading"><h2>Paymentwall</h2><p>Configure signed checkout and payment notifications for VIP and currency purchases.</p></header>
<div class="vipshop-panel-body"><?php include __PATH_ADMINCP_INC__.'vipshop.paymentwall.php'; ?></div></section>
<section id="vipshop-panel-stripe" class="vipshop-panel" role="tabpanel" aria-labelledby="vipshop-tab-stripe" data-vipshop-panel="stripe"<?php echo $vipshopTab==='stripe'?'':' hidden'; ?>>
<header class="vipshop-panel-heading"><h2>Stripe</h2><p>Hosted card checkout with signed webhook delivery for VIP and currency purchases.</p></header>
<div class="vipshop-panel-body"><?php include __PATH_ADMINCP_INC__.'vipshop.stripe.php'; ?></div></section>
<section id="vipshop-panel-test" class="vipshop-panel" role="tabpanel" aria-labelledby="vipshop-tab-test" data-vipshop-panel="test"<?php echo $vipshopTab==='test'?'':' hidden'; ?>>
<header class="vipshop-panel-heading"><h2>Test payments</h2><p>Check VIP and currency delivery with the admin-only test checkout.</p></header>
<div class="vipshop-panel-body"><table class="table table-striped table-bordered table-hover module_config_tables">
	<tr>
		<th>TEST (Free)<br/><span>Admin-only test method: completes orders at $0 to verify VIP/coin delivery. Visible only to accounts with AdminCP access — safe to leave enabled.</span></th>
		<td><?php enabledisableCheckboxes('setting_gw_test', $cfg['gateways']['test'] ?? false, 'Enabled', 'Disabled'); ?></td>
	</tr>
</table>
</div></section>
<input type="hidden" name="vipshop_form_complete" value="1">
<footer class="vipshop-save"><div><strong>Save your configuration</strong><span>Applies changes from every settings tab.</span></div><button type="submit" name="submit_changes" value="1" class="btn btn-success"><i class="fas fa-save" aria-hidden="true"></i> Save all settings</button></footer></form>
<section id="vipshop-panel-xsolla" class="vipshop-panel" role="tabpanel" aria-labelledby="vipshop-tab-xsolla" data-vipshop-panel="xsolla"<?php echo $vipshopTab==='xsolla'?'':' hidden'; ?>>
<header class="vipshop-panel-heading"><h2>Xsolla Pay Station</h2><p>Configure Xsolla checkout and inspect payment evidence and fulfillment.</p></header>
<div class="vipshop-panel-body"><?php include __PATH_ADMINCP_INC__.'vipshop.xsolla.php'; ?></div></section>
<section id="vipshop-panel-orders" class="vipshop-panel" role="tabpanel" aria-labelledby="vipshop-tab-orders" data-vipshop-panel="orders"<?php echo $vipshopTab==='orders'?'':' hidden'; ?>>
<header class="vipshop-panel-heading"><h2>Latest orders</h2><p>Review the latest 200 purchases by payment status. Search within each category.</p></header>
<div class="vipshop-panel-body vipshop-orders"><?php
try {
	$shop = backend()->services()->get('payments.shop');
	$orders = $shop->getAllOrders(200);
	$orderCategories=['all'=>['All','fas fa-list'],'paid'=>['Paid','fas fa-check-circle'],'pending'=>['Pending','fas fa-clock'],'refunded'=>['Refunded','fas fa-undo']];
	$requestedCategory=$_POST['order_category']??$_GET['order_category']??'all';
	$orderCategory=is_string($requestedCategory)&&isset($orderCategories[$requestedCategory])?$requestedCategory:'all';
	$orderGroups=['paid'=>['paid','sandbox_paid'],'pending'=>['pending','processing'],'refunded'=>['refunded','refund_review']];
	$orderCounts=array_fill_keys(array_keys($orderCategories),0);
	$categoryOrders=[];
	foreach(is_array($orders)?$orders:[] as $orderRow) {
		++$orderCounts['all'];
		$rowCategory='all';
		foreach($orderGroups as $category=>$statuses)if(in_array($orderRow['status'],$statuses,true)) {$rowCategory=$category;++$orderCounts[$category];break;}
		if($orderCategory==='all'||$rowCategory===$orderCategory)$categoryOrders[]=$orderRow;
	}
	echo '<nav class="vipshop-order-categories" aria-label="Order categories" data-order-categories data-order-category="'.$orderCategory.'">';
	foreach($orderCategories as $category=>$details) {
		echo '<a class="vipshop-order-category vipshop-order-category--'.$category.'" data-order-filter="'.$category.'" href="'.admincp_e($vipshopRoute.'&vipshop_tab=orders&order_category='.$category).'"'.($orderCategory===$category?' aria-current="page"':'').'>';
		echo '<span class="vipshop-order-category-label"><i class="'.$details[1].'" aria-hidden="true"></i>'.$details[0].'</span><strong>'.$orderCounts[$category].'</strong></a>';
	}
	echo '</nav>';
	$categoryDescriptions=['all'=>'All statuses, including failed payments.','paid'=>'Completed payments, including rewarded sandbox purchases. Sandbox payments remain marked as test payments.','pending'=>'Orders awaiting payment or currently processing.','refunded'=>'Refunded purchases and refunds awaiting staff review. Review entries retain their rewards until resolved.'];
	foreach($categoryDescriptions as $descriptionCategory=>$description)echo '<p class="vipshop-order-description" data-order-description="'.$descriptionCategory.'"'.($descriptionCategory===$orderCategory?'':' hidden').'>'.admincp_e($description).'</p>';
	if(!is_array($orders) || count($orders) == 0) {
		message('info', 'There are no VIP Store orders yet.');
	} else {
		echo '<div class="vipshop-orders-empty" data-order-empty role="status"'.(count($categoryOrders)===0?'':' hidden').'><i class="fas fa-receipt" aria-hidden="true"></i><strong data-order-empty-label>No '.strtolower($orderCategories[$orderCategory][0]).' orders</strong><span>There are no matching purchases among the latest 200 orders.</span></div>';
		echo '<div class="vipshop-table-scroll" data-order-table'.(count($categoryOrders)===0?' hidden':'').'>';
		echo '<table class="table table-striped table-bordered table-hover" id="zero_config">';
			echo '<thead><tr>';
				echo '<th>#</th>';
				echo '<th>Account</th>';
				echo '<th>Product</th>';
				echo '<th>Type</th>';
				echo '<th>Currency / VIP reward</th>';
				echo '<th>Price</th>';
				echo '<th>Gateway</th>';
				echo '<th>Txn ID</th>';
				echo '<th>Status</th>';
				echo '<th>Created</th>';
				echo '<th>Paid</th>';
				echo '<th>Actions</th>';
			echo '</tr></thead><tbody>';
		foreach($orders as $orderRow) {
			$rowCategory='all';
			foreach($orderGroups as $category=>$statuses)if(in_array($orderRow['status'],$statuses,true)) {$rowCategory=$category;break;}
			$statusLabels=['pending'=>'Pending','processing'=>'Processing','paid'=>'Paid','sandbox_paid'=>'Sandbox rewarded','failed'=>'Failed','refunded'=>'Refunded','refund_review'=>'Refund review','error'=>'Error'];
			$statusClass=isset($statusLabels[$orderRow['status']])?$orderRow['status']:'other';
			echo '<tr data-order-category="'.$rowCategory.'"'.($orderCategory==='all'||$orderCategory===$rowCategory?'':' hidden').'>';
				echo '<td>'.(int)$orderRow['order_id'].'</td>';
				echo '<td>'.htmlspecialchars((string)$orderRow['username']).'</td>';
				echo '<td>'.htmlspecialchars((string)$orderRow['product_name']).'</td>';
				echo '<td>'.htmlspecialchars((string)$orderRow['product_type']).'</td>';
				echo '<td>';
				if($orderRow['product_type'] === 'coins') {
					try { echo number_format((int)$orderRow['credits_amount']).' '.admincp_e($shop->currencyTitle($orderRow['credits_type'])).'<br><small>'.admincp_e($orderRow['credits_type']).'</small>'; }
					catch(Throwable $ex) { echo '<span class="text-danger">'.admincp_e($ex->getMessage()).'</span>'; }
				} else {
					echo (int)$orderRow['vip_days'].' VIP days';
				}
				echo '</td>';
				echo '<td>'.htmlspecialchars((string)$orderRow['price']).' '.htmlspecialchars((string)$orderRow['currency']).'</td>';
				echo '<td class="mu-admin-inline-style-042" >'.htmlspecialchars((string)$orderRow['gateway']).'</td>';
				echo '<td class="mu-admin-inline-style-041" >'.htmlspecialchars((string)($orderRow['gateway_txn_id'] ?? '-')).'</td>';
					echo '<td><span class="vipshop-order-status vipshop-order-status--'.$statusClass.'">'.admincp_e($statusLabels[$orderRow['status']]??$orderRow['status']).'</span>';
				if($orderRow['status'] === 'refund_review') echo '<br><small>Provider refund recorded. Goods retained; review the refund and account history before reversing.</small>';
				echo '</td>';
				echo '<td>'.date('m/d/Y H:i', strtotime($orderRow['created_at'])).'</td>';
				echo '<td>'.(check_value($orderRow['paid_at']) ? date('m/d/Y H:i', strtotime($orderRow['paid_at'])) : '-').'</td>';
				echo '<td>';
				if($orderRow['gateway'] === 'xsolla') {
					echo '<a class="btn btn-outline-primary btn-xs" href="'.admincp_e($vipshopRoute.'&vipshop_tab=xsolla#xsolla-order-'.$orderRow['order_token']).'">Inspect Xsolla</a>';
				} elseif($orderRow['status'] === 'processing') {
					echo 'Processing';
				} else {
					if($orderRow['status'] !== 'refund_review') {
						$confirmation = 'Deliver this purchase and mark it paid?';
						if((int)$orderRow['delivered'] === 1) $confirmation = 'This purchase was already delivered. Resending adds the purchased coins or VIP days AGAIN. Continue?';
						echo '<form action="" method="post" data-confirm="'.admincp_e($confirmation).'">';
						echo csrf_field().'<input type="hidden" name="vipshop_tab" value="orders">';
						echo '<input type="hidden" name="order_category" value="'.$orderCategory.'">';
						foreach(array('order_token' => $orderRow['order_token'], 'order_updated_at' => $orderRow['updated_at'], 'resend_nonce' => $_SESSION['vipshop_resend_nonce']) as $field => $value) {
							echo '<input type="hidden" name="'.$field.'" value="'.htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8').'"/>';
						}
						echo '<button type="submit" name="vipshop_resend" value="1" class="btn btn-success btn-xs">Resend &amp; mark paid</button></form>';
					}
					if(in_array($orderRow['status'], array('paid', 'refund_review'), true) && (int)$orderRow['delivered'] === 1) {
						$reverseConfirmation = $orderRow['product_type'] === 'vip'
							? 'Remove this account\'s CURRENT VIP access and mark the purchase refunded? This removes later VIP renewals or upgrades too. Review their purchases before continuing. This does not send money through the payment provider.'
							: 'Reverse this delivered purchase and mark it refunded? Currency is removed from its original Credits Configuration. This does not send money through the payment provider.';
						echo '<form action="" method="post" data-confirm="'.admincp_e($reverseConfirmation).'">';
						echo csrf_field().'<input type="hidden" name="vipshop_tab" value="orders">';
						echo '<input type="hidden" name="order_category" value="'.$orderCategory.'">';
						foreach(array('order_token' => $orderRow['order_token'], 'order_updated_at' => $orderRow['updated_at'], 'resend_nonce' => $_SESSION['vipshop_resend_nonce']) as $field => $value) echo '<input type="hidden" name="'.$field.'" value="'.admincp_e($value).'"/>';
						echo '<button type="submit" name="vipshop_refund" value="1" class="btn btn-danger btn-xs">Reverse delivery</button></form>';
					}
				}
				echo '</td>';
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}
} catch(Exception $ex) {
	message('error', $ex->getMessage());
}
?>
</div></section>
</div>
