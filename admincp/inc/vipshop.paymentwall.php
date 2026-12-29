<?php if(!defined('__PATH_ADMINCP_INC__'))exit; ?>
<h3>Connection settings</h3>
<table class="table table-bordered module_config_tables">
    <tr><th>Paymentwall payment method<br><span>Offer Paymentwall checkout for VIP tiers and currency packs.</span></th><td><?php enabledisableCheckboxes('setting_gw_paymentwall',$cfg['gateways']['paymentwall']??false,'Enabled','Disabled'); ?></td></tr>
    <tr><th>Project key<br><span>Paymentwall Merchant Area / My Projects / Settings.</span></th><td><input type="text" name="setting_paymentwall_project_key" maxlength="255" value="<?php echo admincp_e($cfg['paymentwall_project_key']??''); ?>" autocomplete="off"></td></tr>
    <tr><th>Secret key<br><span>Signs checkout links and verifies incoming pingbacks.</span></th><td><input type="password" name="setting_paymentwall_secret_key" value="" autocomplete="new-password" placeholder="<?php echo empty($cfg['paymentwall_secret_key'])?'Not configured':'Secret key saved'; ?>"><p class="help-block">Leave blank to keep the saved secret.</p><label><input type="checkbox" name="setting_paymentwall_secret_key_clear" value="1"> Clear saved secret</label></td></tr>
    <tr><th>Widget code<br><span>Use the code from your project's Digital Goods custom-price widget.</span></th><td><input type="text" name="setting_paymentwall_widget" maxlength="50" pattern="[a-zA-Z0-9_-]+" value="<?php echo admincp_e($cfg['paymentwall_widget']??'p1_1'); ?>" placeholder="p1_1"></td></tr>
    <tr><th>Payment mode<br><span>Test mode is available only to accounts with AdminCP access. Players enter their receipt email during checkout; their MU account does not need an email. Live mode rejects test pingbacks.</span></th><td><?php enabledisableCheckboxes('setting_paymentwall_test_mode',$cfg['paymentwall_test_mode']??false,'Test (admins only)','Live'); ?></td></tr>
</table>
<h3>Return and notification URLs</h3>
<p>Leave blank to use this website's Site Base URL (or its detected address). Return URLs only navigate the buyer; signed pingbacks confirm payment.</p>
<table class="table table-bordered module_config_tables">
<?php foreach(['return'=>'Successful payment return URL','cancel'=>'Cancelled / failed payment return URL','webhook'=>'Webhook / pingback URL'] as $suffix=>$label): ?>
<tr><th><?php echo admincp_e($label); ?></th><td><input type="url" name="setting_paymentwall_<?php echo $suffix; ?>_url" maxlength="2048" value="<?php echo admincp_e($cfg['paymentwall_'.$suffix.'_url']??''); ?>" placeholder="Automatic: your website URL"></td></tr>
<?php endforeach; ?>
</table>
<div class="vipshop-endpoints"><h3>Webhook / pingback URL</h3><p>Save the public Site Base URL in General before copying this address. If you set an override, configure the same URL in Paymentwall.</p><div><strong>Pingback</strong><code><?php echo admincp_e((new VIPShop(null,$cfg))->paymentwallWebhookUrl()); ?></code></div></div>
<h3>Paymentwall project setup</h3>
<ol class="vipshop-setup">
    <li>Select <strong>Digital Goods</strong> and a <strong>custom-price, one-time</strong> widget. Enable widget signature validation and use signature version <strong>3 (SHA-256)</strong> for widget calls and pingbacks.</li>
    <li>Set the pingback URL above in the project settings. Paymentwall sends <strong>GET</strong> requests. Your site must have a public HTTPS address; localhost cannot receive provider callbacks.</li>
    <li>Add these <strong>Custom Pingback Parameters</strong> with Paymentwall-provided values:<br><code>pw_amount</code> &rarr; <code>PRODUCT_PRICE</code><br><code>pw_currency</code> &rarr; <code>PRODUCT_CURRENCY_CODE</code></li>
    <li>For testing, enable Paymentwall's Test payment method and select Test mode above. The Test Pingback Tool also requires a pending Paymentwall order for an administrator: use its order token as <code>goodsid</code>, its exact username as <code>uid</code>, and its saved price/currency as the custom parameters. A successful callback returns HTTP <strong>200</strong> with exactly <code>OK</code>. Switch to Live when ready.</li>
</ol>
<p class="help-block">Opening the deployed pingback URL without a signature should show <code>Invalid signature</code> (HTTP 401). A 404 means the endpoint is missing at that address; upload the payment adapters and backend files before testing.</p>
<p class="help-block">Prices, discounts, VIP durations and currency amounts come from the saved order. Successful pingbacks deliver once. Full currency refunds reverse the delivered amount; VIP and partial refunds appear in Latest orders for staff review.</p>
<p><a href="https://docs.paymentwall.com/integration/widget/digital-goods" target="_blank" rel="noopener noreferrer">Paymentwall integration guide</a> &middot; <a href="https://docs.paymentwall.com/reference/pingback/custom-parameter" target="_blank" rel="noopener noreferrer">Custom pingback parameters</a></p>
