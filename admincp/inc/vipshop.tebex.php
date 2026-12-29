<?php
if(!defined('__PATH_ADMINCP_INC__')) exit;
$te = function($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); };
$teProducts = array_merge($cfg['vips'] ?? array(), $cfg['coins'] ?? array());
$teRows = array();
foreach(($cfg['tebex_packages'] ?? array()) as $code => $variants) {
	foreach($variants as $variant => $id) $teRows[] = array('code' => $code, 'variant' => $variant, 'package' => $id);
}
$teRows[] = array('code' => '', 'variant' => '', 'package' => '');
$teUrl = (new VIPShop())->tebexWebhookUrl();
$teVariants=[];foreach($teProducts as $product)$teVariants[$product['code']]=isset($product['level'])?['days'=>$cfg['vip_durations']??[7,15,30,60,90,365]]:['max'=>max(1,(int)($cfg['coins_max_multiplier']??100))];
?>
<h3>Connection settings</h3>
<table class="table table-striped table-bordered module_config_tables">
	<tr><th class="mu-admin-inline-style-002" >Tebex payment method</th><td><?php enabledisableCheckboxes('setting_gw_tebex', $cfg['gateways']['tebex'] ?? false, 'Enabled', 'Disabled'); ?></td></tr>
	<tr><th>Headless API public token<br><span>Tebex &rarr; Developers &rarr; Headless API. Use your store's public token.</span></th><td><input class="mu-admin-inline-style-001"  name="setting_tebex_public_token" value="<?php echo $te($cfg['tebex_public_token'] ?? ''); ?>" autocomplete="off"></td></tr>
	<tr><th>Project ID (optional)<br><span>Used by Tebex's separate Checkout API. Saved for reference; this Headless integration authenticates with your Public Token and Private Key.</span></th><td><input class="mu-admin-inline-style-001"  name="setting_tebex_project_id" value="<?php echo $te($cfg['tebex_project_id'] ?? ''); ?>" autocomplete="off"></td></tr>
	<tr><th>Private Key<br><span>Basic authentication password. Used only on the server. Leave blank to keep the saved key.</span></th><td><input class="mu-admin-inline-style-001"  type="password" name="setting_tebex_private_key" value="" autocomplete="new-password" placeholder="<?php echo empty($cfg['tebex_private_key']) ? 'Not configured' : 'Private key saved'; ?>"><label><input type="checkbox" name="setting_tebex_clear_auth" value="1"> Clear saved Project ID and Private Key</label></td></tr>
	<tr><th>Webhook signing secret<br><span>From Tebex &rarr; Developers &rarr; Webhooks. Leave blank to keep the saved secret.</span></th><td><input class="mu-admin-inline-style-001" type="password" name="setting_tebex_webhook_secret" value="" autocomplete="new-password" placeholder="<?php echo empty($cfg['tebex_webhook_secret']) ? 'Not configured' : 'Secret saved'; ?>"><label><input type="checkbox" name="setting_tebex_webhook_secret_clear" value="1"> Clear saved webhook secret</label></td></tr>
	<tr><th>Webhook endpoint<br><span>Set this API URL in Tebex &rarr; Developers &rarr; Webhooks and subscribe to payment.completed. The URL must be publicly reachable over HTTPS.</span></th><td><code><?php echo $te($teUrl); ?></code></td></tr>
	<?php foreach(['return'=>'Successful payment return URL','cancel'=>'Cancelled payment return URL','webhook'=>'Webhook URL'] as $suffix=>$label): ?>
	<tr><th><?php echo $te($label); ?><br><span>Leave blank to use the URL derived from your Site Base URL.</span></th><td><input type="url" name="setting_tebex_<?php echo $suffix; ?>_url" maxlength="2048" value="<?php echo $te($cfg['tebex_'.$suffix.'_url']??''); ?>" placeholder="Automatic: your website URL"></td></tr>
	<?php endforeach; ?>
	<tr><th>Player account</th><td>The logged-in website account is sent as the Tebex username. Use a store that accepts your MU Online usernames.</td></tr>
</table>
<h3>Package mappings</h3>
<p>Map each exact VIP duration or coin multiplier to its existing <strong>one-time Tebex package ID</strong>. For coins, x10 means ten times the base coin amount in the Products tab, sold as <strong>one</strong> Tebex package. Unmapped combinations cannot be bought through Tebex.</p>
<p>Tebex controls checkout prices, taxes, discounts and currency. Keep package prices and rewards aligned with this store. Do not configure an additional Tebex command or the legacy webhook to deliver these same packages.</p>
<p>Currency packages deliver through the Credits Configuration selected in the Products tab. Keep each existing package ID assigned to the same reward. New purchases save the currency configuration independently of later store edits.</p>
<table id="vipshop-tebex-mappings" class="table table-bordered" data-variants="<?php echo $te(json_encode($teVariants,JSON_HEX_TAG|JSON_THROW_ON_ERROR)); ?>">
	<thead><tr><th>Shop product</th><th>VIP days / coin multiplier</th><th>Tebex package ID</th><th></th></tr></thead>
	<tbody>
	<?php foreach($teRows as $i => $row): ?>
	<tr>
		<td><select name="tebex_rows[<?php echo $i; ?>][code]" class="form-control">
		<option value="">Choose a product</option>
		<?php if($row['code'] !== '' && !isset($teVariants[$row['code']])): ?><option value="<?php echo $te($row['code']); ?>" selected><?php echo $te($row['code'].' (removed product)'); ?></option><?php endif; ?>
		<?php foreach($teProducts as $p): ?><option value="<?php echo $te($p['code']); ?>" <?php echo $row['code'] === $p['code'] ? 'selected' : ''; ?>><?php echo $te($p['name'].' ('.$p['code'].')'); ?></option><?php endforeach; ?>
		</select></td>
		<td><?php $variantOptions=[''=>'Choose duration or quantity'];$definition=$teVariants[$row['code']?:($teProducts[0]['code']??'')]??['days'=>[]];foreach($definition['days']??range(1,min(10000,$definition['max']??1)) as $value)$variantOptions[(string)$value]=isset($definition['days'])?$value.' days':'×'.$value.' base packs';echo admincfg_select('tebex_rows['.$i.'][variant]',$variantOptions,$row['variant'],true); ?></td>
		<td><input class="form-control" inputmode="numeric" pattern="[1-9][0-9]*" name="tebex_rows[<?php echo $i; ?>][package]" value="<?php echo $te($row['package']); ?>"></td>
		<td><button type="button" class="btn btn-default" data-tebex-remove>Remove</button></td>
	</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<button type="button" id="vipshop-tebex-add" class="btn btn-primary">Add package mapping</button>
<p class="help-block">Database setup: run the supplied VIPShop Tebex SQL migration before enabling this method. Save settings using the main save button below.</p>
