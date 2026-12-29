<?php
/** Independent private Xsolla settings and a read-only payment inspector. */
if (!defined('__PATH_ADMINCP_INC__')) exit;

$xsollaSettings = null;
$xsollaAdminValues = null;
$xsollaRecords = ['orders' => [], 'events' => []];
$xsollaRecordsAvailable = false;
try {
    $xsollaAdminValues = \WebEngine\Backend\Payments\Xsolla\AdminSettings::view(backend()->root());
} catch (Throwable $error) {
    // Do not expose configuration exceptions, filesystem paths or credentials.
}
try {
    $xsollaSettings = \WebEngine\Backend\Payments\Xsolla\Settings::load(backend()->root());
} catch (Throwable $error) {
    // Never render configuration exceptions, filesystem paths, or credential values.
}
try {
    $xsollaShop = backend()->services()->get('payments.shop');
    $xsollaRecords = $xsollaShop->xsolla()->inspect(100);
    $xsollaRecordsAvailable = true;
} catch (Throwable $error) {
    // No raw SQL/driver messages or request bodies belong in the administration UI.
}
$xsollaCell = static function ($value): string { return admincp_e((string)($value ?? '-')); };
$xsollaFlag = static function ($value): string { return (int)$value === 1 ? 'Yes' : 'No'; };
?>
<div class="xsolla-dashboard">
<div class="xsolla-overview" aria-label="Saved Xsolla connection status">
    <div><i class="fas fa-plug" aria-hidden="true"></i><span>Checkout<strong><?php echo $xsollaSettings !== null && $xsollaSettings->ready() ? 'Configuration ready' : 'Not ready'; ?></strong></span></div>
    <div><i class="fas fa-flask" aria-hidden="true"></i><span>Payment mode<strong><?php echo $xsollaSettings === null ? 'Unavailable' : ($xsollaSettings->sandbox() ? 'Sandbox' : 'Production'); ?></strong></span></div>
    <div><i class="fas fa-folder" aria-hidden="true"></i><span>Project<strong><?php echo $xsollaSettings !== null && $xsollaSettings->projectId() > 0 ? $xsollaCell($xsollaSettings->projectId()) : 'Not configured'; ?></strong></span></div>
    <div><i class="fas fa-exchange-alt" aria-hidden="true"></i><span>Saved webhook model<strong><?php echo $xsollaSettings !== null ? ($xsollaSettings->model()==='combined'?'Combined':'Separate') : 'Not configured'; ?></strong></span></div>
</div>
<?php if ($xsollaSettings === null || !$xsollaSettings->ready()): ?><p class="help-block">Unavailable until Xsolla settings are complete and enabled.</p><?php endif; ?>
<div class="xsolla-endpoint"><div><strong>Webhook server URL</strong><span>Use this address in your Xsolla project's webhook settings. Public HTTPS is required.</span></div><code><?php echo isset($xsollaShop) ? $xsollaCell($xsollaShop->siteBaseUrl().'api/payments/xsolla-webhook.php') : 'api/payments/xsolla-webhook.php'; ?></code></div>
<?php if ($xsollaAdminValues === null): ?>
<div class="alert alert-warning" role="status">Xsolla settings are unavailable. Check access to the private configuration file, then reload this page.</div>
<?php else:
    $xsollaProducts = [];
    $xsollaVariants = [];
    foreach (array_merge($cfg['vips'] ?? [], $cfg['coins'] ?? []) as $xsollaProduct) {
        $xsollaCode = (string)$xsollaProduct['code'];
        $xsollaProducts[$xsollaCode] = (string)$xsollaProduct['name'];
        $xsollaVariants[$xsollaCode] = isset($xsollaProduct['level'])
            ? ['days' => $cfg['vip_durations'] ?? [7,15,30,60,90,365]]
            : ['max' => max(1,min(10000,(int)($cfg['coins_max_multiplier'] ?? 100)))];
    }
    $xsollaRows = [];
    foreach ($xsollaAdminValues['packages'] ?? [] as $xsollaMapping => $xsollaPackage) {
        [$xsollaCode,$xsollaVariant] = explode(':',$xsollaMapping,2);
        $xsollaRows[] = ['code' => $xsollaCode, 'variant' => $xsollaVariant] + $xsollaPackage;
    }
    if (count($xsollaRows) < 200) $xsollaRows[] = [];
?>
<form action="" method="post" id="xsolla-settings" data-xsolla-settings autocomplete="off">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="vipshop_tab" value="xsolla">
    <input type="hidden" name="xsolla_revision" value="<?php echo $xsollaCell($xsollaAdminValues['revision']); ?>">
    <input type="hidden" name="xsolla_selection_rows" value="1">
    <div class="xsolla-setup-grid">
    <section class="xsolla-card" aria-labelledby="xsolla-checkout-heading">
    <header><span class="xsolla-step">01</span><div><h3 id="xsolla-checkout-heading">Checkout &amp; environment</h3><p>Start with sandbox payments to verify your project.</p></div></header>
    <table class="table table-striped table-bordered module_config_tables">
        <tr><th>Xsolla checkout<br><span>Enable Xsolla as an independent store payment method.</span></th><td><?php enabledisableCheckboxes('setting_xsolla_enabled', !empty($xsollaAdminValues['enabled']), 'Enabled', 'Disabled'); ?></td></tr>
        <tr><th>Payment mode</th><td>
            <label class="mu-admin-inline-style-043"><input type="radio" name="setting_xsolla_sandbox" value="1"<?php echo !empty($xsollaAdminValues['sandbox']) ? ' checked' : ''; ?>> Sandbox</label>
            <label class="mu-admin-inline-style-043"><input type="radio" name="setting_xsolla_sandbox" value="0"<?php echo empty($xsollaAdminValues['sandbox']) ? ' checked' : ''; ?>> Production</label>
            <p class="help-block">Select Production and click Save Xsolla settings to authorize real payments. Select Sandbox for test payments.</p>
            <p class="help-block">Xsolla may approve mobile-game projects for payments. Mobile-game support does not establish approval for PC emulator or private-server projects; obtain explicit project approval from Xsolla before accepting real payments.</p>
            <p class="help-block">Xsolla controls project eligibility and available payment methods. Saving Production here does not approve your project in Publisher Account or mark provider tests as completed.</p>
        </td></tr>
    </table>
    </section>
    <section class="xsolla-card" aria-labelledby="xsolla-project-heading">
    <header><span class="xsolla-step">02</span><div><h3 id="xsolla-project-heading">Project &amp; credentials</h3><p>Saved secrets stay private. Blank fields keep their saved values.</p></div></header>
    <table class="table table-striped table-bordered module_config_tables">
        <tr><th><label for="xsolla-project-id">Project ID</label><br><span>Identifies the project used to create checkout.</span></th><td><input class="form-control" id="xsolla-project-id" type="number" name="setting_xsolla_project_id" min="0" max="2147483647" step="1" value="<?php echo $xsollaCell($xsollaAdminValues['project_id']); ?>"></td></tr>
        <tr><th><label for="xsolla-merchant-id">Merchant ID</label><br><span>Use 0 if merchant validation is not configured.</span></th><td><input class="form-control" id="xsolla-merchant-id" type="number" name="setting_xsolla_merchant_id" min="0" max="2147483647" step="1" value="<?php echo $xsollaCell($xsollaAdminValues['merchant_id']); ?>"></td></tr>
        <tr><th><label for="xsolla-api-key">Xsolla API key</label></th><td><input class="form-control" id="xsolla-api-key" type="password" name="setting_xsolla_api_key" value="" maxlength="4096" autocomplete="new-password" placeholder="<?php echo !empty($xsollaAdminValues['api_key_saved']) ? 'Configured - leave blank to keep' : 'Not configured'; ?>"><label><input type="checkbox" name="setting_xsolla_api_key_clear" value="1"> Clear saved API key</label></td></tr>
        <tr><th><label for="xsolla-webhook-secret">Webhook secret</label></th><td><input class="form-control" id="xsolla-webhook-secret" type="password" name="setting_xsolla_webhook_secret" value="" maxlength="4096" autocomplete="new-password" placeholder="<?php echo !empty($xsollaAdminValues['webhook_secret_saved']) ? 'Configured - leave blank to keep' : 'Not configured'; ?>"><label><input type="checkbox" name="setting_xsolla_webhook_secret_clear" value="1"> Clear saved webhook secret</label></td></tr>
    </table>
    <p class="help-block">Credentials are stored outside the public website directory and never displayed. Disable checkout before clearing a required credential.</p>
    </section>
    </div>
    <section class="xsolla-card xsolla-webhooks" aria-labelledby="xsolla-webhooks-heading">
    <header><span class="xsolla-step">03</span><div><h3 id="xsolla-webhooks-heading">How payment notifications work</h3><p>Choose the webhook model your Xsolla project sends. This setting controls notifications; cards, wallets and other buyer payment methods are managed in Xsolla.</p></div></header>
    <fieldset class="xsolla-model-selector">
        <legend>Webhook model</legend>
        <div class="xsolla-models">
        <label class="xsolla-model" data-xsolla-model="combined">
            <span class="xsolla-model-title"><input type="radio" name="setting_xsolla_webhook_model" value="combined"<?php echo $xsollaAdminValues['webhook_model']==='combined'?' checked':''; ?>><strong>Combined</strong><span>Payment + items together</span></span>
            <span class="xsolla-model-copy">One <code>order_paid</code> notification contains the transaction, payment and purchased items. <code>order_canceled</code> includes cancellation and billing details.</span>
            <span class="xsolla-flow"><code>order_paid</code><i class="fas fa-arrow-right" aria-hidden="true"></i><span>Validate payment + package</span><i class="fas fa-arrow-right" aria-hidden="true"></i><span>Deliver once</span></span>
            <span class="xsolla-model-note">This website grants WCoin or VIP after the signed payment and package details match the saved order.</span>
        </label>
        <label class="xsolla-model" data-xsolla-model="separate">
            <span class="xsolla-model-title"><input type="radio" name="setting_xsolla_webhook_model" value="separate"<?php echo $xsollaAdminValues['webhook_model']==='separate'?' checked':''; ?>><strong>Separate</strong><span>Payment + items separately</span></span>
            <span class="xsolla-model-copy"><code>payment</code> carries financial details; <code>order_paid</code> carries purchased items. Refunds use <code>refund</code> and <code>order_canceled</code> notifications.</span>
            <span class="xsolla-flow"><span><code>payment</code> + <code>order_paid</code></span><i class="fas fa-arrow-right" aria-hidden="true"></i><span>Match both to the order</span><i class="fas fa-arrow-right" aria-hidden="true"></i><span>Deliver once</span></span>
            <span class="xsolla-model-note">This website waits for both valid payment and item evidence. Either notification alone keeps delivery pending.</span>
        </label>
        </div>
    </fieldset>
    <div class="xsolla-webhook-checklist">
        <strong>Publisher Account setup</strong>
        <ul><li>Enable webhooks for sandbox and production, and set the webhook server URL shown above.</li><li>Save the matching webhook secret in this form.</li><li><strong>Send only necessary user parameters without sensitive data</strong> is supported for payment and user validation.</li><li><strong>Show country WHT and user acquisition fees</strong>, <strong>Show info about the saved payment account</strong>, <strong>Send 3DS info</strong>, <strong>Show card BIN and suffix</strong>, and <strong>Show card brand</strong> are optional. Reward delivery does not depend on these payment details.</li><li><strong>Send custom parameters</strong> is optional for user validation. Payment and item callbacks are linked to the saved provider order and transaction; unlinked payment evidence waits for its matching item notification.</li><li><strong>Show info about the refund reason</strong> is optional. Refunds without a reason still retain delivered rewards for staff review.</li><li><strong>Separate model:</strong> process both <code>payment</code> and <code>order_paid</code>. The additional order object in <code>payment</code> is optional.</li></ul>
        <a href="https://developers.xsolla.com/webhooks" target="_blank" rel="noopener noreferrer">Official Xsolla webhook guide <i class="fas fa-external-link-alt" aria-hidden="true"></i></a>
    </div>
    <p class="help-block">Select the model already configured for your project; changing this form does not migrate the Xsolla project. Keep the project, webhook secret, model and payment mode stable while orders or refund callbacks are outstanding.</p>
    <p class="help-block">Both models verify signatures, account ownership and the saved package before delivery. Xsolla determines the final item price, taxes, payment fees and any currency conversion. The saved coins or VIP reward stays the same. Duplicate notifications cannot deliver rewards twice. Verified sandbox payments grant the saved coins or VIP once and remain marked as sandbox. Sandbox checkout is available only to administrators.</p>
    </section>
    <section class="xsolla-card" aria-labelledby="xsolla-buyer-heading">
    <header><span class="xsolla-step">04</span><div><h3 id="xsolla-buyer-heading">Buyer market &amp; return address</h3><p>Xsolla uses the buyer market to determine its checkout prices.</p></div></header>
    <table class="table table-striped table-bordered module_config_tables">
        <tr><th><label for="xsolla-country">Billing country</label><br><span>Two-letter country code, for example AR.</span></th><td><input class="form-control" id="xsolla-country" type="text" name="setting_xsolla_country" maxlength="2" pattern="[A-Za-z]{2}" value="<?php echo $xsollaCell($xsollaAdminValues['country']); ?>"></td></tr>
        <tr><th><label for="xsolla-return-url">Return URL</label><br><span>Public HTTPS address shown after checkout. Returning here does not prove payment or deliver rewards.</span></th><td><input class="form-control" id="xsolla-return-url" type="url" name="setting_xsolla_return_url" maxlength="2048" placeholder="https://your-site.example/" value="<?php echo $xsollaCell($xsollaAdminValues['return_url']); ?>"></td></tr>
    </table>
    </section>
    <section class="xsolla-card" aria-labelledby="xsolla-packages-heading">
    <header><span class="xsolla-step">05</span><div><h3 id="xsolla-packages-heading">Package mappings</h3><p>Connect each WCoin pack or VIP duration to its Xsolla catalog item.</p></div></header>
    <p>Choose a shop product and its VIP duration or coin multiplier, then enter its Xsolla SKU, estimated item price and currency. Xsolla sets the final checkout price; changes to that price do not change the saved reward. For coins, x10 means ten times the base coin amount in the Products tab, sold as one Xsolla item.</p>
    <div class="vipshop-table-scroll"><table class="table table-striped table-bordered" data-xsolla-mappings data-variants="<?php echo $xsollaCell(json_encode($xsollaVariants,JSON_HEX_TAG|JSON_THROW_ON_ERROR)); ?>">
        <thead><tr><th>Shop product</th><th>VIP days / coin multiplier</th><th>Xsolla SKU</th><th>Estimated price</th><th>Currency</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach ($xsollaRows as $xsollaIndex => $xsollaRow): $xsollaField = 'xsolla_rows['.$xsollaIndex.']'; ?>
        <tr data-xsolla-row>
            <td><select class="form-control" name="<?php echo $xsollaField; ?>[code]" data-xsolla-product aria-label="Shop product">
                <option value="">Choose shop product</option>
                <?php foreach ($xsollaProducts as $xsollaCode => $xsollaName): ?><option value="<?php echo $xsollaCell($xsollaCode); ?>"<?php echo ($xsollaRow['code'] ?? '') === (string)$xsollaCode ? ' selected' : ''; ?>><?php echo $xsollaCell($xsollaName.' ('.$xsollaCode.')'); ?></option><?php endforeach; ?>
                <?php if (!empty($xsollaRow['code']) && !isset($xsollaProducts[$xsollaRow['code']])): ?><option value="<?php echo $xsollaCell($xsollaRow['code']); ?>" selected><?php echo $xsollaCell($xsollaRow['code'].' (unavailable product)'); ?></option><?php endif; ?>
            </select></td>
            <td><select class="form-control" name="<?php echo $xsollaField; ?>[variant]" data-xsolla-variant aria-label="VIP days or coin multiplier">
                <option value="">Choose duration or quantity</option>
                <?php
                $xsollaDefinition = $xsollaVariants[$xsollaRow['code'] ?? ''] ?? [];
                $xsollaOptions = $xsollaDefinition['days'] ?? (isset($xsollaDefinition['max']) ? range(1,$xsollaDefinition['max']) : []);
                $xsollaSavedVariant = (string)($xsollaRow['variant'] ?? '');
                foreach ($xsollaOptions as $xsollaOption): ?>
                <option value="<?php echo $xsollaCell($xsollaOption); ?>"<?php echo $xsollaSavedVariant === (string)$xsollaOption ? ' selected' : ''; ?>><?php echo isset($xsollaDefinition['days']) ? $xsollaCell($xsollaOption.' days') : $xsollaCell('x'.$xsollaOption.' base packs'); ?></option>
                <?php endforeach; ?>
                <?php if ($xsollaSavedVariant !== '' && !in_array((int)$xsollaSavedVariant,$xsollaOptions,true)): ?><option value="<?php echo $xsollaCell($xsollaSavedVariant); ?>" selected><?php echo $xsollaCell($xsollaSavedVariant.' (saved variant)'); ?></option><?php endif; ?>
            </select></td>
            <td><input class="form-control" type="text" name="<?php echo $xsollaField; ?>[sku]" maxlength="128" value="<?php echo $xsollaCell($xsollaRow['sku'] ?? ''); ?>" aria-label="Xsolla SKU"></td>
            <td><input class="form-control" type="text" inputmode="decimal" name="<?php echo $xsollaField; ?>[amount]" maxlength="11" value="<?php echo $xsollaCell($xsollaRow['amount'] ?? ''); ?>" placeholder="4.50" aria-label="Estimated package price"></td>
            <td><input class="form-control" type="text" name="<?php echo $xsollaField; ?>[currency]" maxlength="3" value="<?php echo $xsollaCell($xsollaRow['currency'] ?? ''); ?>" placeholder="USD" aria-label="Package currency"></td>
            <td><button class="btn btn-outline-danger btn-sm" type="button" data-xsolla-remove>Remove</button></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <input type="hidden" name="xsolla_rows_complete" value="1">
    <button class="btn btn-outline-primary" type="button" data-xsolla-add>Add package mapping</button>
    <p class="help-block" data-xsolla-row-status role="status"><?php echo count($xsollaRows) >= 200 ? 'Up to 200 mappings are supported. Remove a mapping to make room for another.' : 'Fill the blank row to add a mapping. Leave it empty to skip it.'; ?></p>
    </section>
    <footer class="vipshop-save"><div><strong>Save Xsolla settings</strong><span>Applies only to Xsolla. Other providers keep their settings.</span></div><button type="submit" name="submit_xsolla_changes" value="1" class="btn btn-success"><i class="fas fa-save" aria-hidden="true"></i> Save Xsolla settings</button></footer>
</form>
<?php endif; ?>
<section class="xsolla-card xsolla-audit" aria-labelledby="xsolla-audit-heading">
<header><span class="xsolla-step"><i class="fas fa-receipt" aria-hidden="true"></i></span><div><h3 id="xsolla-audit-heading">Payment activity &amp; delivery</h3><p>Inspect saved payment evidence, rewards and webhook outcomes.</p></div></header>
<p>Verified sandbox payments grant the saved coins or VIP once and remain marked as sandbox. Refunds retain delivered rewards for staff review. Cancellations block pending delivery. Chargebacks are recorded without removing rewards or blocking the account.</p>

<?php if (!$xsollaRecordsAvailable): ?>
<div class="alert alert-info" role="status">Xsolla records are unavailable. Check the Xsolla schema deployment and database connection.</div>
<?php else: ?>
<h3>Latest Xsolla orders</h3>
<p>The 100 most recent orders. Payment evidence and delivery are recorded separately; request IDs identify related payment logs. Xsolla deliveries cannot be resent through the generic order actions.</p>
<?php if (empty($xsollaRecords['orders'])): ?>
<div class="alert alert-info" role="status">There are no Xsolla orders yet.</div>
<?php else: ?>
<div class="vipshop-table-scroll"><table class="table table-striped table-bordered table-hover">
    <thead><tr><th># / Account</th><th>Package</th><th>Amount</th><th>Mode / Project</th><th>Checkout</th><th>Payment / Items seen</th><th>Fulfilled / Canceled</th><th>Status / Review</th><th>Provider IDs</th><th>Request ID</th><th>Updated</th></tr></thead>
    <tbody>
    <?php foreach ($xsollaRecords['orders'] as $xsollaOrder): ?>
    <tr id="xsolla-order-<?php echo $xsollaCell($xsollaOrder['order_token'] ?? ''); ?>">
        <td><?php echo $xsollaCell($xsollaOrder['order_id'] ?? '-'); ?><br><?php echo $xsollaCell($xsollaOrder['username'] ?? '-'); ?></td>
        <td><?php echo $xsollaCell($xsollaOrder['product_name'] ?? '-'); ?><br><small><?php echo $xsollaCell($xsollaOrder['sku'] ?? '-'); ?></small><br><small>Order: <?php echo $xsollaCell($xsollaOrder['order_token'] ?? '-'); ?></small></td>
        <td><?php echo $xsollaCell($xsollaOrder['price'] ?? '-').' '.$xsollaCell($xsollaOrder['currency'] ?? '-'); ?></td>
        <td><?php echo (int)($xsollaOrder['sandbox'] ?? 1) === 1 ? 'Sandbox' : 'Production'; ?><br><?php echo $xsollaCell($xsollaOrder['project_id'] ?? '-'); ?></td>
        <td><?php echo $xsollaCell($xsollaOrder['checkout_state'] ?? '-'); ?><br><small><?php echo $xsollaCell($xsollaOrder['webhook_model'] ?? '-'); ?></small></td>
        <td>Payment: <?php echo $xsollaFlag($xsollaOrder['payment_seen'] ?? 0); ?><br>Items: <?php echo $xsollaFlag($xsollaOrder['items_seen'] ?? 0); ?></td>
        <td>Fulfilled: <?php echo $xsollaFlag($xsollaOrder['fulfilled'] ?? 0); ?><br>Canceled: <?php echo $xsollaFlag($xsollaOrder['canceled'] ?? 0); ?></td>
        <td><?php echo $xsollaCell($xsollaOrder['status'] ?? '-'); ?><br><small><?php echo $xsollaCell($xsollaOrder['review_reason'] ?? '-'); ?></small></td>
        <td>Order: <?php echo $xsollaCell($xsollaOrder['provider_order_id'] ?? '-'); ?><br>Transaction: <?php echo $xsollaCell($xsollaOrder['transaction_id'] ?? '-'); ?></td>
        <td><code><?php echo $xsollaCell($xsollaOrder['last_request_id'] ?? '-'); ?></code></td>
        <td><?php echo $xsollaCell($xsollaOrder['xsolla_updated_at'] ?? '-'); ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?php endif; ?>

<h3>Latest webhook events</h3>
<?php if (empty($xsollaRecords['events'])): ?>
<div class="alert alert-info" role="status">There are no Xsolla webhook events yet.</div>
<?php else: ?>
<div class="vipshop-table-scroll"><table class="table table-striped table-bordered table-hover">
    <thead><tr><th>#</th><th>Event</th><th>Order</th><th>Transaction</th><th>Outcome</th><th>Request ID</th><th>Received (UTC)</th></tr></thead>
    <tbody>
    <?php foreach ($xsollaRecords['events'] as $xsollaEvent): ?>
    <tr><td><?php echo $xsollaCell($xsollaEvent['event_id'] ?? '-'); ?></td><td><?php echo $xsollaCell($xsollaEvent['event_type'] ?? '-'); ?></td><td><?php echo $xsollaCell($xsollaEvent['order_token'] ?? '-'); ?></td><td><?php echo $xsollaCell($xsollaEvent['transaction_id'] ?? '-'); ?></td><td><?php echo $xsollaCell($xsollaEvent['outcome'] ?? '-'); ?></td><td><code><?php echo $xsollaCell($xsollaEvent['request_id'] ?? '-'); ?></code></td><td><?php echo $xsollaCell($xsollaEvent['created_at'] ?? '-'); ?></td></tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?php endif; ?>
<?php endif; ?>
</section>
</div>
