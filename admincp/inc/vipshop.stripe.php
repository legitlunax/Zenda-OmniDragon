<?php if(!defined('__PATH_ADMINCP_INC__'))exit; ?>
<table class="table table-bordered module_config_tables">
<tr><th>Stripe payment method</th><td><?php enabledisableCheckboxes('setting_gw_stripe',$cfg['gateways']['stripe']??false,'Enabled','Disabled'); ?></td></tr>
<tr><th>Environment<br><span>Test checkout is visible only to administrators.</span></th><td><?php enabledisableCheckboxes('setting_stripe_test_mode',$cfg['stripe_test_mode']??true,'Test','Live'); ?></td></tr>
<?php foreach(['secret_key'=>'Secret API key (sk_test_ / sk_live_)','webhook_secret'=>'Webhook signing secret (whsec_)'] as $key=>$label): ?>
<tr><th><?php echo admincp_e($label); ?></th><td><input type="password" name="setting_stripe_<?php echo $key; ?>" value="" autocomplete="new-password" maxlength="4096" placeholder="<?php echo empty($cfg['stripe_'.$key])?'Not configured':'Secret saved'; ?>"><p class="help-block">Leave blank to retain the saved secret. Never use a publishable key here.</p><label><input type="checkbox" name="setting_stripe_<?php echo $key; ?>_clear" value="1"> Clear saved secret</label></td></tr>
<?php endforeach; ?>
</table>
<div class="vipshop-endpoints"><h3>Webhook endpoint</h3><p>Set the public HTTPS Site Base URL in General, then save and copy this address to Stripe.</p><code><?php echo admincp_e((new VIPShop(null,$cfg))->stripeWebhookUrl()); ?></code></div>
<h3>Stripe setup</h3>
<ol class="vipshop-setup">
<li>Create a webhook destination for <strong>your account</strong> (not connected accounts), using the endpoint above.</li>
<li>Subscribe to <code>checkout.session.completed</code>, <code>checkout.session.async_payment_succeeded</code>, <code>checkout.session.async_payment_failed</code>, <code>checkout.session.expired</code>, <code>charge.refunded</code>, and <code>charge.dispute.created</code>. Use snapshot events containing <code>data.object</code>.</li>
<li>Copy that destination's signing secret and the matching API secret key here. Test and live destinations have different signing secrets.</li>
<li>Save in Test mode, buy with an administrator account, and verify delivery and duplicate-event behavior. Then configure live keys and a live destination before selecting Live.</li>
</ol>
<p>Checkout uses the saved order total, discount, currency and rewards. No Stripe products or publishable key are required. Cards are collected only by Stripe. CLP prices must be whole pesos; other supported store currencies use two decimal places.</p>
<p>Refunds and disputes place purchases in <strong>refund_review</strong>, stop late delivery and retain previously delivered goods for staff review. Refund money in Stripe; reversing goods in AdminCP does not refund money. Expired checkouts require a new order. Keep the original environment and webhook secret until its outstanding purchases are resolved.</p>