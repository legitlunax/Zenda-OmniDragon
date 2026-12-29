<?php
/**
 * BattlePass section of the OmniDragon Family (Commerce Core workspace).
 *
 * Manages season parameters, Elite Pass unlock rules (Coins / VIP / Combined),
 * character sacrifice rates (EXP / Resets / Grand Resets), 40-tier rewards
 * with live MU Online item previews, and player progress adjustments.
 */
if (!defined('access') || access !== 'admincp') return;

use WebEngine\Backend\Commerce\Application\BattlePassApplication;
use WebEngine\Backend\Commerce\Config\BattlePassSettings;
use WebEngine\Backend\Commerce\Contracts\BattlePassApplicationInterface;

$resolveBattlePassAdminApp = static function () use ($commerceCore): BattlePassApplicationInterface {
    if (isset($commerceCore) && method_exists($commerceCore, 'battlepassApplication')) {
        try {
            return $commerceCore->battlepassApplication();
        } catch (\Throwable $e) {}
    }
    if (function_exists('backend')) {
        try {
            $app = backend()->services()->get('commerce.battlepass-application');
            if ($app instanceof BattlePassApplicationInterface) {
                return $app;
            }
        } catch (\Throwable $e) {
            // Fallback below
        }
    }
    return new BattlePassApplication(null, defined('__ROOT_DIR__') ? (string)__ROOT_DIR__ : null);
};

$bpAdminApp = $resolveBattlePassAdminApp();
$bpCatalogItems = (array)($commerceData['catalog_items'] ?? []);
$bpActiveCatalog = $commerceData['active_catalog'] ?? null;
if (empty($bpCatalogItems) && method_exists($bpAdminApp->service(), 'catalog')) {
    try {
        $bpCatSvc = $bpAdminApp->service()->catalog();
        $bpActiveCat = $bpCatSvc->active();
        if ($bpActiveCat && method_exists($bpCatSvc, 'items')) {
            $bpCatalogItems = $bpCatSvc->items((int)$bpActiveCat['id'], 0);
            $bpActiveCatalog = $bpActiveCat;
        }
    } catch (\Throwable $e) {}
}
$bpNotice = null;
$bpError = null;
$bpStaff = isset($_SESSION['username']) && is_string($_SESSION['username']) ? $_SESSION['username'] : 'admin';
$bpIp = isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1';

// The season window is stored as a UTC instant. The calendar edits that very
// instant, so the field shows the UTC wall time and the save writes the same
// ISO shape the season already used.
$bpUtcToCalendar = static fn(string $value): string => BattlePassSettings::seasonWindowForEditor($value);
$bpCalendarToUtc = static fn(string $value): string => BattlePassSettings::seasonWindowFromEditor($value);

// The currencies this pass can pay with. The pass itself owns the answer:
// the currencies the website configured on its Credits Configurations page and
// the currencies of the commerce registry.
$bpCurrencyChoices = [];
try {
    $bpCurrencyChoices = $bpAdminApp->service()->payableCurrencies();
} catch (\Throwable $e) {
    $bpCurrencyChoices = [];
}
$bpCurrencySelect = static function (string $name, string $current) use ($bpCurrencyChoices): string {
    return admincfg_select($name, $bpCurrencyChoices, $current, true);
};
// A currency this server cannot pay is reported instead of silently replacing
// the one the administrator chose.
$bpCurrencyNotice = static function (string $current) use ($bpAdminApp): string {
    if (trim($current) === '') return '';
    try {
        if ($bpAdminApp->service()->currencyIsPayable($current)) return '';
    } catch (\Throwable $e) {
        // The pass cannot answer; the administrator is told so.
    }
    return '<p class="setting-description" style="color:#f2cb8a;">Esta moneda no está disponible en este servidor. '
        . 'Registrala en AdminCP &rarr; Credits Configurations o elegí otra moneda en la configuración del pase.</p>';
};
// The currency the pass really pays with, so a configuration saved by its
// title still shows the currency it resolves to.
$bpCurrencyValue = static function (string $current) use ($bpCurrencyChoices, $bpAdminApp): string {
    $current = trim($current);
    if ($current === '' || isset($bpCurrencyChoices[$current])) return $current;
    try {
        return $bpAdminApp->service()->currencyReferenceFor($current) ?? $current;
    } catch (\Throwable $e) {
        return $current;
    }
};

if ((strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'))) === 'POST' && isset($_POST['bp_admin_action'])) {
    try {
        if (function_exists('csrf_validate') && !csrf_validate()) {
            throw new \DomainException('Invalid security token. Please reload the page and try again.');
        }

        $action = (string)$_POST['bp_admin_action'];
        $currentSettings = BattlePassSettings::read();

        if ($action === 'save_general') {
            $currentSettings['is_active'] = !empty($_POST['is_active']);
            $currentSettings['season_id'] = (int)($_POST['season_id'] ?? $currentSettings['season_id']);
            $currentSettings['season_name'] = trim((string)($_POST['season_name'] ?? $currentSettings['season_name']));
            $currentSettings['start_time'] = $bpCalendarToUtc((string)($_POST['start_time'] ?? $currentSettings['start_time']));
            $currentSettings['end_time'] = $bpCalendarToUtc((string)($_POST['end_time'] ?? $currentSettings['end_time']));
            $currentSettings['xp_per_tier'] = (int)($_POST['xp_per_tier'] ?? $currentSettings['xp_per_tier']);
            $currentSettings['require_offline'] = !empty($_POST['require_offline']);
            $currentSettings['delivery_vault_mode'] = (string)($_POST['delivery_vault_mode'] ?? 'selected_or_primary');

            $currentSettings['elite_unlock'] = [
                'enabled' => !empty($_POST['elite_enabled']),
                'unlock_mode' => (string)($_POST['unlock_mode'] ?? 'vip_discount'),
                'currency_code' => trim((string)($_POST['currency_code'] ?? 'WCOINC')),
                'currency_label' => trim((string)($_POST['currency_label'] ?? 'WCoinC')),
                'price' => (int)($_POST['elite_price'] ?? 1500),
                'min_vip_level' => (int)($_POST['min_vip_level'] ?? 1),
                'vip_discount_percent' => (int)($_POST['vip_discount_percent'] ?? 25),
            ];

            foreach (BattlePassSettings::SACRIFICE_KEYS as $sKey) {
                $sPost = isset($_POST['sacrifices'][$sKey]) && is_array($_POST['sacrifices'][$sKey])
                    ? $_POST['sacrifices'][$sKey]
                    : [];
                $existingSac = $currentSettings['sacrifices'][$sKey] ?? [];
                $currentSettings['sacrifices'][$sKey] = [
                    'enabled' => !empty($sPost['enabled']),
                    'label' => trim((string)($sPost['label'] ?? ($existingSac['label'] ?? $sKey))),
                    'cost_per_unit' => (int)($sPost['cost_per_unit'] ?? ($existingSac['cost_per_unit'] ?? 1)),
                    'bpxp_awarded' => (int)($sPost['bpxp_awarded'] ?? ($existingSac['bpxp_awarded'] ?? 100)),
                    'max_units_per_tx' => (int)($sPost['max_units_per_tx'] ?? ($existingSac['max_units_per_tx'] ?? 20)),
                    'min_character_level' => (int)($sPost['min_character_level'] ?? ($existingSac['min_character_level'] ?? 1)),
                    'min_remaining_resets' => (int)($sPost['min_remaining_resets'] ?? ($existingSac['min_remaining_resets'] ?? 0)),
                    'min_remaining_gr' => (int)($sPost['min_remaining_gr'] ?? ($existingSac['min_remaining_gr'] ?? 0)),
                ];
            }

            BattlePassSettings::save($currentSettings);
            $bpNotice = 'BattlePass season, unlock pricing, and sacrifice conversion settings saved.';
        } elseif ($action === 'save_tier') {
            $tierNum = max(1, min(100, (int)($_POST['tier_number'] ?? 1)));
            $buildTrackReward = static function (string $prefix) use ($tierNum): array {
                $type = strtolower(trim((string)($_POST[$prefix . '_type'] ?? 'item')));
                return [
                    'type' => $type,
                    'title' => trim((string)($_POST[$prefix . '_title'] ?? ('Tier ' . $tierNum . ' Reward'))),
                    'subtitle' => trim((string)($_POST[$prefix . '_subtitle'] ?? '')),
                    'currency_code' => trim((string)($_POST[$prefix . '_currency_code'] ?? ($type === 'zen' ? 'ZEN' : 'WCOINC'))),
                    'amount' => max(1, (int)($_POST[$prefix . '_amount'] ?? 1)),
                    'item_group' => max(0, min(15, (int)($_POST[$prefix . '_group'] ?? 14))),
                    'item_index' => max(0, min(511, (int)($_POST[$prefix . '_index'] ?? 13))),
                    'item_level' => max(0, min(15, (int)($_POST[$prefix . '_level'] ?? 0))),
                    'item_durability' => 255,
                    'item_skill' => !empty($_POST[$prefix . '_skill']),
                    'item_luck' => !empty($_POST[$prefix . '_luck']),
                    'item_additional' => max(0, min(7, (int)($_POST[$prefix . '_opt'] ?? 0))),
                    'item_excellent' => max(0, min(63, (int)($_POST[$prefix . '_exc'] ?? 0))),
                    'item_ancient' => max(0, min(255, (int)($_POST[$prefix . '_ancient'] ?? 0))),
                    'item_harmony' => max(0, min(255, (int)($_POST[$prefix . '_harmony'] ?? 0))),
                    'item_option380' => !empty($_POST[$prefix . '_opt380']),
                    'item_sockets' => trim((string)($_POST[$prefix . '_sockets'] ?? '')),
                ];
            };

            foreach ($currentSettings['tiers'] as &$tierRow) {
                if ((int)($tierRow['tier'] ?? 0) === $tierNum) {
                    $tierRow['milestone'] = !empty($_POST['tier_milestone']);
                    $tierRow['free_reward'] = $buildTrackReward('free');
                    $tierRow['elite_reward'] = $buildTrackReward('elite');
                    break;
                }
            }
            unset($tierRow);

            BattlePassSettings::save($currentSettings);
            $bpNotice = 'Tier #' . $tierNum . ' Free and Elite rewards updated.';
        } elseif ($action === 'save_json') {
            $rawJson = (string)($_POST['battlepass_json'] ?? '');
            $decoded = json_decode($rawJson, true);
            if (!is_array($decoded)) {
                throw new \DomainException('Invalid JSON payload. Verify syntax before saving.');
            }
            BattlePassSettings::save($decoded);
            $bpNotice = 'Full BattlePass JSON configuration validated and saved.';
        } elseif ($action === 'adjust_player') {
            if (!($bpAdminApp instanceof BattlePassApplication)) {
                throw new \DomainException('BattlePass application coordinator is unavailable.');
            }
            $targetAccount = trim((string)($_POST['target_account'] ?? ''));
            $xpDelta = (int)($_POST['xp_delta'] ?? 0);
            $eliteMode = (string)($_POST['elite_status_override'] ?? 'keep');
            $adjustInput = ['xp_delta' => $xpDelta];
            if ($eliteMode === 'unlock') {
                $adjustInput['set_elite'] = true;
            } elseif ($eliteMode === 'revoke') {
                $adjustInput['set_elite'] = false;
            }
            $bpAdminApp->adminAdjustAccount($targetAccount, $adjustInput, $bpStaff, $bpIp);
            $bpNotice = 'Player BattlePass progress updated for account "' . htmlspecialchars($targetAccount, ENT_QUOTES, 'UTF-8') . '".';
        }
    } catch (\Throwable $e) {
        $bpError = $e->getMessage();
    }
}

$hydrated = $bpAdminApp->hydratedConfiguration();
$rawSettings = BattlePassSettings::read();
$editTierNum = isset($_GET['edit_tier']) ? max(1, min(100, (int)$_GET['edit_tier'])) : 1;
$editTierData = $rawSettings['tiers'][0] ?? [];
foreach ($rawSettings['tiers'] as $tRow) {
    if ((int)($tRow['tier'] ?? 0) === $editTierNum) {
        $editTierData = $tRow;
        break;
    }
}

$recentLogs = ($bpAdminApp instanceof BattlePassApplication)
    ? $bpAdminApp->adminRecentLogs(30)
    : [];

$csrfField = function_exists('csrf_field') ? (string)csrf_field() : '';
// The tier the editor is working on travels with the form. Without it the
// answer of a save redraws the page on the first tier, and the administrator
// is thrown out of the tier they were editing.
$bpTierQuery = '&edit_tier=' . (int)$editTierNum;
$bpFormAction = isset($commerceUrl) && is_callable($commerceUrl) ? (string)$commerceUrl('battlepass') . $bpTierQuery : '';
$bpPreviewEndpoint = isset($commerceUrl) && is_callable($commerceUrl) ? (string)$commerceUrl('battlepass') . $bpTierQuery . '&battlepass_preview=1' : '';
?>
<div class="battlepass-admin-section">
    <?php if ($bpNotice !== null): ?>
        <div class="alert alert-success"><strong>Success:</strong> <?php echo htmlspecialchars($bpNotice, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>
    <?php if ($bpError !== null): ?>
        <div class="alert alert-danger"><strong>Error:</strong> <?php echo htmlspecialchars($bpError, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <form method="post" action="<?php echo htmlspecialchars($bpFormAction, ENT_QUOTES, 'UTF-8'); ?>">
        <?php echo $csrfField; ?>
        <input type="hidden" name="commerce_action" value="battlepass_admin">
        <input type="hidden" name="commerce_complete" value="1">
        <input type="hidden" name="bp_admin_action" value="save_general">

        <div class="row">
            <!-- Season Configuration -->
            <div class="col-md-6">
                <div class="card admin-config-card mb-3">
                    <div class="card-body">
                        <h3 class="h5 mb-3">1. Season &amp; Warehouse Delivery Settings</h3>
                        <div class="checkbox mb-2">
                            <label>
                                <input type="checkbox" name="is_active" value="1" <?php echo !empty($rawSettings['is_active']) ? 'checked' : ''; ?>>
                                <strong>Enable BattlePass Season</strong>
                            </label>
                        </div>
                        <div class="form-group mb-2">
                            <label>Season ID (Database Key)</label>
                            <input type="number" class="form-control" name="season_id" value="<?php echo (int)$rawSettings['season_id']; ?>" required>
                        </div>
                        <div class="form-group mb-2">
                            <label>Season Display Name</label>
                            <input type="text" class="form-control" name="season_name" value="<?php echo htmlspecialchars((string)$rawSettings['season_name'], ENT_QUOTES, 'UTF-8'); ?>" required>
                        </div>
                        <div class="row">
                            <div class="col-sm-6 form-group mb-2">
                                <label>Start Date (UTC)</label>
                                <input type="text" class="form-control" name="start_time" value="<?php echo htmlspecialchars($bpUtcToCalendar((string)$rawSettings['start_time']), ENT_QUOTES, 'UTF-8'); ?>" data-bp-calendar autocomplete="off" placeholder="YYYY-MM-DD HH:MM">
                            </div>
                            <div class="col-sm-6 form-group mb-2">
                                <label>End Date (UTC)</label>
                                <input type="text" class="form-control" name="end_time" value="<?php echo htmlspecialchars($bpUtcToCalendar((string)$rawSettings['end_time']), ENT_QUOTES, 'UTF-8'); ?>" data-bp-calendar autocomplete="off" placeholder="YYYY-MM-DD HH:MM">
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-sm-6 form-group mb-2">
                                <label>BP XP Required Per Tier</label>
                                <input type="number" class="form-control" name="xp_per_tier" min="100" max="1000000" value="<?php echo (int)$rawSettings['xp_per_tier']; ?>">
                            </div>
                            <div class="col-sm-6 form-group mb-2">
                                <label>Warehouse Target Mode</label>
                                <select class="form-control" name="delivery_vault_mode">
                                    <option value="selected_or_primary" <?php echo ($rawSettings['delivery_vault_mode'] ?? '') === 'selected_or_primary' ? 'selected' : ''; ?>>Player Selected Vault (or Vault #0)</option>
                                    <option value="primary_only" <?php echo ($rawSettings['delivery_vault_mode'] ?? '') === 'primary_only' ? 'selected' : ''; ?>>Primary Warehouse Only (Vault #0)</option>
                                </select>
                            </div>
                        </div>
                        <div class="checkbox mt-2">
                            <label>
                                <input type="checkbox" name="require_offline" value="1" <?php echo !empty($rawSettings['require_offline']) ? 'checked' : ''; ?>>
                                <strong>Strict Offline Account Enforcement (ConnectStat = 0)</strong>
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Elite Pass Unlock Pricing & VIP Rules -->
            <div class="col-md-6">
                <div class="card admin-config-card mb-3">
                    <div class="card-body">
                        <h3 class="h5 mb-3">2. Elite Pass Unlock Criteria (Coins / VIP / Combined)</h3>
                        <?php $uCfg = $rawSettings['elite_unlock'] ?? $rawSettings['unlock_elite'] ?? []; ?>
                        <div class="checkbox mb-2">
                            <label>
                                <input type="checkbox" name="elite_enabled" value="1" <?php echo !empty($uCfg['enabled']) ? 'checked' : ''; ?>>
                                <strong>Allow Players to Unlock Elite Pass Track</strong>
                            </label>
                        </div>
                        <div class="form-group mb-2">
                            <label>Unlock Requirement Mode</label>
                            <select class="form-control" name="unlock_mode">
                                <option value="coins" <?php echo ($uCfg['unlock_mode'] ?? '') === 'coins' ? 'selected' : ''; ?>>Coins Only (Pay configured currency price)</option>
                                <option value="vip" <?php echo ($uCfg['unlock_mode'] ?? '') === 'vip' ? 'selected' : ''; ?>>VIP Rank Only (Require minimum VIP level, no coin charge)</option>
                                <option value="both" <?php echo ($uCfg['unlock_mode'] ?? '') === 'both' ? 'selected' : ''; ?>>Both VIP Rank AND Coin Price</option>
                                <option value="vip_discount" <?php echo ($uCfg['unlock_mode'] ?? '') === 'vip_discount' ? 'selected' : ''; ?>>Coins + Automatic VIP Discount %</option>
                                <option value="free" <?php echo ($uCfg['unlock_mode'] ?? '') === 'free' ? 'selected' : ''; ?>>Free Promotional Unlock for All Players</option>
                            </select>
                        </div>
                        <div class="row">
                            <div class="col-sm-6 form-group mb-2">
                                <label>Currency</label>
                                <?php $bpEliteCurrency=(string)($uCfg['currency_code'] ?? 'WCOINC'); ?>
                                <?php echo $bpCurrencySelect('currency_code', $bpCurrencyValue($bpEliteCurrency)); ?>
                                <?php echo $bpCurrencyNotice($bpEliteCurrency); ?>
                                <p class="setting-description">The currencies this website offers (AdminCP &rarr; Credits Configurations and Commerce Core &rarr; Currencies). A saved code the website does not know stays listed until it is bound.</p>
                            </div>
                            <div class="col-sm-6 form-group mb-2">
                                <label>Currency Display Label</label>
                                <input type="text" class="form-control" name="currency_label" value="<?php echo htmlspecialchars((string)($uCfg['currency_label'] ?? 'WCoinC'), ENT_QUOTES, 'UTF-8'); ?>">
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-sm-4 form-group mb-2">
                                <label>Coin Price</label>
                                <input type="number" class="form-control" name="elite_price" min="0" value="<?php echo (int)($uCfg['price'] ?? 1500); ?>">
                            </div>
                            <div class="col-sm-4 form-group mb-2">
                                <label>Minimum VIP Level</label>
                                <input type="number" class="form-control" name="min_vip_level" min="0" max="10" value="<?php echo (int)($uCfg['min_vip_level'] ?? 1); ?>">
                            </div>
                            <div class="col-sm-4 form-group mb-2">
                                <label>VIP Discount (%)</label>
                                <input type="number" class="form-control" name="vip_discount_percent" min="0" max="100" value="<?php echo (int)($uCfg['vip_discount_percent'] ?? 25); ?>">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Sacrifice Sources Configuration -->
        <div class="card admin-config-card mb-3">
            <div class="card-body">
                <h3 class="h5 mb-3">3. Sacrifice Sources &amp; Conversion Rates (EXP / Resets / Grand Resets)</h3>
                <div class="row">
                    <?php foreach (BattlePassSettings::SACRIFICE_KEYS as $sKey):
                        $sCfg = $rawSettings['sacrifices'][$sKey] ?? [];
                    ?>
                        <div class="col-md-4">
                            <div class="p-3 border rounded mb-2">
                                <h4>
                                    <label style="cursor:pointer;">
                                        <input type="checkbox" name="sacrifices[<?php echo $sKey; ?>][enabled]" value="1" <?php echo !empty($sCfg['enabled']) ? 'checked' : ''; ?>>
                                        <?php echo htmlspecialchars(strtoupper($sKey), ENT_QUOTES, 'UTF-8'); ?>
                                    </label>
                                </h4>
                                <div class="form-group mb-2">
                                    <label>Display Label</label>
                                    <input type="text" class="form-control input-sm" name="sacrifices[<?php echo $sKey; ?>][label]" value="<?php echo htmlspecialchars((string)($sCfg['label'] ?? $sKey), ENT_QUOTES, 'UTF-8'); ?>">
                                </div>
                                <div class="row">
                                    <div class="col-sm-6 form-group mb-2">
                                        <label>Cost Per Unit</label>
                                        <input type="number" class="form-control input-sm" name="sacrifices[<?php echo $sKey; ?>][cost_per_unit]" min="1" value="<?php echo (int)($sCfg['cost_per_unit'] ?? 1); ?>">
                                    </div>
                                    <div class="col-sm-6 form-group mb-2">
                                        <label>BP XP Awarded</label>
                                        <input type="number" class="form-control input-sm" name="sacrifices[<?php echo $sKey; ?>][bpxp_awarded]" min="1" value="<?php echo (int)($sCfg['bpxp_awarded'] ?? 100); ?>">
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-sm-6 form-group mb-2">
                                        <label>Max Units / Tx</label>
                                        <input type="number" class="form-control input-sm" name="sacrifices[<?php echo $sKey; ?>][max_units_per_tx]" min="1" value="<?php echo (int)($sCfg['max_units_per_tx'] ?? 20); ?>">
                                    </div>
                                    <div class="col-sm-6 form-group mb-2">
                                        <?php if ($sKey === 'exp'): ?>
                                            <label>Min Char Level</label>
                                            <input type="number" class="form-control input-sm" name="sacrifices[exp][min_character_level]" min="1" max="2000" value="<?php echo (int)($sCfg['min_character_level'] ?? 200); ?>">
                                        <?php elseif ($sKey === 'resets'): ?>
                                            <label>Min Kept Resets</label>
                                            <input type="number" class="form-control input-sm" name="sacrifices[resets][min_remaining_resets]" min="0" value="<?php echo (int)($sCfg['min_remaining_resets'] ?? 0); ?>">
                                        <?php else: ?>
                                            <label>Min Kept GR</label>
                                            <input type="number" class="form-control input-sm" name="sacrifices[grand_resets][min_remaining_gr]" min="0" value="<?php echo (int)($sCfg['min_remaining_gr'] ?? 0); ?>">
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <button type="submit" class="btn btn-primary mt-2"><i class="fas fa-save"></i> Save Season, Unlock &amp; Sacrifice Configuration</button>
            </div>
        </div>
    </form>

    <!-- Single Tier Quick Editor -->
    <div class="card admin-config-card mb-3" id="tier-editor">
        <div class="card-body">
            <h3 class="h5 mb-3">4. Tier Reward Editor (Editing Tier #<?php echo $editTierNum; ?>)</h3>
            <form method="post" action="<?php echo htmlspecialchars($bpFormAction, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $bpPreviewEndpoint !== '' ? ' data-bp-preview-endpoint="' . htmlspecialchars($bpPreviewEndpoint, ENT_QUOTES, 'UTF-8') . '"' : ''; ?>>
                <?php echo $csrfField; ?>
                <input type="hidden" name="commerce_action" value="battlepass_admin">
        <input type="hidden" name="commerce_complete" value="1">
                <input type="hidden" name="bp_admin_action" value="save_tier">
                <div class="row">
                    <div class="col-sm-3 form-group mb-2">
                        <label>Tier Number (1 - 40)</label>
                        <input type="number" class="form-control" name="tier_number" min="1" max="100" value="<?php echo $editTierNum; ?>">
                    </div>
                    <div class="col-sm-4 form-group mb-2" style="padding-top:24px;">
                        <label>
                            <input type="checkbox" name="tier_milestone" value="1" <?php echo !empty($editTierData['milestone']) ? 'checked' : ''; ?>>
                            Highlight as Milestone Tier (✦)
                        </label>
                    </div>
                </div>
                <div class="row">
                    <?php foreach (['free' => 'Free Track Reward', 'elite' => 'Elite Track Reward'] as $tKey => $tLabel):
                        $rData = $editTierData[$tKey . '_reward'] ?? [];
                    ?>
                        <div class="col-md-6">
                            <div class="p-3 border rounded mb-2">
                                <h4><?php echo htmlspecialchars($tLabel, ENT_QUOTES, 'UTF-8'); ?></h4>
                                <div class="row">
                                    <div class="col-sm-4 form-group mb-2">
                                        <label>Reward Type</label>
                                        <select class="form-control input-sm" name="<?php echo $tKey; ?>_type">
                                            <option value="item" <?php echo ($rData['type'] ?? '') === 'item' ? 'selected' : ''; ?>>MU Item (Warehouse)</option>
                                            <option value="coins" <?php echo ($rData['type'] ?? '') === 'coins' ? 'selected' : ''; ?>>Coins / Credits</option>
                                            <option value="zen" <?php echo ($rData['type'] ?? '') === 'zen' ? 'selected' : ''; ?>>Zen</option>
                                        </select>
                                    </div>
                                    <div class="col-sm-4 form-group mb-2">
                                        <label>Title</label>
                                        <input type="text" class="form-control input-sm" name="<?php echo $tKey; ?>_title" value="<?php echo htmlspecialchars((string)($rData['title'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                                    </div>
                                    <div class="col-sm-4 form-group mb-2">
                                        <label>Subtitle</label>
                                        <input type="text" class="form-control input-sm" name="<?php echo $tKey; ?>_subtitle" value="<?php echo htmlspecialchars((string)($rData['subtitle'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-sm-3 form-group mb-2">
                                        <label>Amount / Qty</label>
                                        <input type="number" class="form-control input-sm" name="<?php echo $tKey; ?>_amount" min="1" value="<?php echo (int)($rData['amount'] ?? 1); ?>">
                                    </div>
                                    <div class="col-sm-3 form-group mb-2">
                                        <label>Currency</label>
                                        <?php $bpTierCurrency=(string)($rData['currency_code'] ?? 'WCOINC'); ?>
                                        <?php echo $bpCurrencySelect($tKey . '_currency_code', $bpCurrencyValue($bpTierCurrency)); ?>
                                        <?php echo $bpCurrencyNotice($bpTierCurrency); ?>
                                    </div>
                                    <div class="col-sm-3 form-group mb-2">
                                        <label>Item Group (0-15)</label>
                                        <input type="number" class="form-control input-sm" name="<?php echo $tKey; ?>_group" min="0" max="15" value="<?php echo (int)($rData['item_group'] ?? 14); ?>">
                                    </div>
                                    <div class="col-sm-3 form-group mb-2">
                                        <label>Item Index (0-511)</label>
                                        <input type="number" class="form-control input-sm" name="<?php echo $tKey; ?>_index" min="0" max="511" value="<?php echo (int)($rData['item_index'] ?? 13); ?>">
                                    </div>
                                </div>
                                <div class="form-group mb-2">
                                    <label><i class="fas fa-boxes" aria-hidden="true"></i> Load from Commerce Catalog</label>
                                    <div class="input-group input-group-sm">
                                        <select class="form-control input-sm" data-bp-catalog-select="<?php echo $tKey; ?>" aria-label="Select item from loaded Commerce Catalog">
                                            <option value="">-- Choose item from loaded catalog (<?php echo count($bpCatalogItems); ?> items) --</option>
                                            <?php foreach ($bpCatalogItems as $cItem):
                                                $cGrp = (int)($cItem['item_group'] ?? $cItem['group'] ?? 0);
                                                $cIdx = (int)($cItem['item_index'] ?? $cItem['index'] ?? 0);
                                                $cName = (string)($cItem['name'] ?? ('Item (' . $cGrp . ',' . $cIdx . ')'));
                                                $isSelected = ($cGrp === (int)($rData['item_group'] ?? -1) && $cIdx === (int)($rData['item_index'] ?? -1));
                                            ?>
                                                <option value="<?php echo $cGrp . ':' . $cIdx; ?>" data-group="<?php echo $cGrp; ?>" data-index="<?php echo $cIdx; ?>" data-name="<?php echo htmlspecialchars($cName, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $isSelected ? 'selected' : ''; ?>>
                                                    [<?php echo $cGrp; ?>, <?php echo $cIdx; ?>] <?php echo htmlspecialchars($cName, ENT_QUOTES, 'UTF-8'); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <span class="input-group-btn">
                                            <button type="button" class="btn btn-sm btn-info" data-bp-open-picker="<?php echo $tKey; ?>" title="Search all loaded catalog items">
                                                <i class="fas fa-search" aria-hidden="true"></i> Search
                                            </button>
                                        </span>
                                    </div>
                                    <small class="text-muted">
                                        <?php if ($bpActiveCatalog): ?>
                                            Commerce Catalog: <strong>#<?php echo (int)($bpActiveCatalog['id'] ?? 0); ?> <?php echo htmlspecialchars((string)($bpActiveCatalog['version_tag'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></strong> &middot; Selecting an item populates group, index, and catalog name.
                                        <?php else: ?>
                                            No active catalog in Commerce Configuration. Import/activate one in Commerce Configuration &rarr; Item catalog.
                                        <?php endif; ?>
                                    </small>
                                </div>
                                <div class="row">
                                    <div class="col-sm-3 form-group mb-2">
                                        <label>Item Level (+0..15)</label>
                                        <input type="number" class="form-control input-sm" name="<?php echo $tKey; ?>_level" min="0" max="15" value="<?php echo (int)($rData['item_level'] ?? 0); ?>">
                                    </div>
                                    <div class="col-sm-3 form-group mb-2">
                                        <label>Add Option (0-7)</label>
                                        <input type="number" class="form-control input-sm" name="<?php echo $tKey; ?>_opt" min="0" max="7" value="<?php echo (int)($rData['item_additional'] ?? 0); ?>">
                                    </div>
                                    <div class="col-sm-3 form-group mb-2">
                                        <label>Exc Mask (0-63)</label>
                                        <input type="number" class="form-control input-sm" name="<?php echo $tKey; ?>_exc" min="0" max="63" value="<?php echo (int)($rData['item_excellent'] ?? 0); ?>">
                                    </div>
                                    <div class="col-sm-3 form-group mb-2">
                                        <label>Ancient (0/5/10)</label>
                                        <input type="number" class="form-control input-sm" name="<?php echo $tKey; ?>_ancient" min="0" max="255" value="<?php echo (int)($rData['item_ancient'] ?? 0); ?>">
                                    </div>
                                </div>
                                <div class="checkbox">
                                    <label style="margin-right:14px;"><input type="checkbox" name="<?php echo $tKey; ?>_skill" value="1" <?php echo !empty($rData['item_skill']) ? 'checked' : ''; ?>> +Skill</label>
                                    <label style="margin-right:14px;"><input type="checkbox" name="<?php echo $tKey; ?>_luck" value="1" <?php echo !empty($rData['item_luck']) ? 'checked' : ''; ?>> +Luck</label>
                                    <label><input type="checkbox" name="<?php echo $tKey; ?>_opt380" value="1" <?php echo !empty($rData['item_option380']) ? 'checked' : ''; ?>> +380 PvP Option</label>
                                </div>
                                <?php $bpSockets=implode(', ', array_values(array_filter(array_map('intval', (array)($rData['item_sockets'] ?? [])), static fn(int $bpSocket): bool => $bpSocket !== 255))); ?>
                                <div class="form-group mb-2">
                                    <label>Sockets</label>
                                    <input type="text" class="form-control input-sm" name="<?php echo $tKey; ?>_sockets" value="<?php echo htmlspecialchars($bpSockets, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Leave empty for no sockets">
                                    <p class="setting-description">The socket options of the item, comma separated (for example 1, 3). An item without sockets leaves this empty.</p>
                                </div>
                                <aside class="commerce-catalog-preview bp-reward-preview mt-3" data-bp-preview="<?php echo htmlspecialchars($tKey, ENT_QUOTES, 'UTF-8'); ?>" aria-live="polite">
                                    <h4><i class="fas fa-eye" aria-hidden="true"></i> Live preview</h4>
                                    <p class="commerce-catalog-hint">
                                        What this reward looks like in the BattlePass. The preview reads the draft
                                        with the rules the save uses and never writes, allocates a serial or
                                        delivers anything.
                                    </p>
                                    <div class="commerce-catalog-preview-image">
                                        <img data-bp-preview-image alt="" src="">
                                    </div>
                                    <div data-bp-preview-tooltip class="commerce-catalog-preview-tooltip">
                                        <p class="commerce-catalog-hint">Fill the reward to see it.</p>
                                    </div>
                                    <div class="commerce-catalog-preview-facts">
                                        <div><span>Title</span><strong data-bp-preview-title>-</strong></div>
                                        <div><span>Rarity</span><strong data-bp-preview-rarity>-</strong></div>
                                    </div>
                                    <div data-bp-preview-state class="commerce-catalog-preview-state"></div>
                                </aside>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <button type="submit" class="btn btn-primary mt-2"><i class="fas fa-check"></i> Update Tier Rewards</button>
            </form>
        </div>
    </div>

    <!-- 40-Tier Catalog Table with Live Previews -->
    <div class="card admin-config-card mb-3">
        <div class="card-body">
            <h3 class="h5 mb-3">5. 40-Tier Rewards Catalog (Live Item Images &amp; Rarity Summary)</h3>
            <div style="max-height:420px;overflow-y:auto;">
                <table class="table table-hover table-condensed">
                    <thead>
                        <tr>
                            <th>Tier</th>
                            <th>Free Reward</th>
                            <th>Free Type / Spec</th>
                            <th>Elite Reward</th>
                            <th>Elite Type / Spec</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (($hydrated['tiers'] ?? []) as $hTier):
                            $tNum = (int)($hTier['tier'] ?? 1);
                            $fRew = $hTier['free_reward'] ?? [];
                            $eRew = $hTier['elite_reward'] ?? [];
                        ?>
                            <tr>
                                <td><strong>#<?php echo $tNum; ?></strong> <?php echo !empty($hTier['milestone']) ? '✦' : ''; ?></td>
                                <td>
                                    <?php if (!empty($fRew['image_url'])): ?>
                                        <img src="<?php echo htmlspecialchars((string)$fRew['image_url'], ENT_QUOTES, 'UTF-8'); ?>" alt="" style="height:24px;vertical-align:middle;margin-right:6px;">
                                    <?php endif; ?>
                                    <strong><?php echo htmlspecialchars((string)($fRew['title'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?></strong>
                                </td>
                                <td><code><?php echo htmlspecialchars(strtoupper((string)($fRew['type'] ?? 'item')) . ' · ' . (string)($fRew['rarity'] ?? 'normal'), ENT_QUOTES, 'UTF-8'); ?></code></td>
                                <td>
                                    <?php if (!empty($eRew['image_url'])): ?>
                                        <img src="<?php echo htmlspecialchars((string)$eRew['image_url'], ENT_QUOTES, 'UTF-8'); ?>" alt="" style="height:24px;vertical-align:middle;margin-right:6px;">
                                    <?php endif; ?>
                                    <strong><?php echo htmlspecialchars((string)($eRew['title'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?></strong>
                                </td>
                                <td><code><?php echo htmlspecialchars(strtoupper((string)($eRew['type'] ?? 'item')) . ' · ' . (string)($eRew['rarity'] ?? 'normal'), ENT_QUOTES, 'UTF-8'); ?></code></td>
                                <td>
                                    <a href="<?php echo htmlspecialchars(admincp_base('backend_commerce&member=battlepass&tab=battlepass&edit_tier=' . $tNum) . '#tier-editor', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-xs btn-secondary">Edit Tier</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Player Progress & Audit Logs -->
    <div class="row">
        <div class="col-md-5">
            <div class="card admin-config-card mb-3">
                <div class="card-body">
                    <h3 class="h5 mb-3">6. Player Progress Support Tool</h3>
                    <form method="post" action="<?php echo htmlspecialchars($bpFormAction, ENT_QUOTES, 'UTF-8'); ?>">
                        <?php echo $csrfField; ?>
                        <input type="hidden" name="commerce_action" value="battlepass_admin">
        <input type="hidden" name="commerce_complete" value="1">
                        <input type="hidden" name="bp_admin_action" value="adjust_player">
                        <div class="form-group mb-2">
                            <label>Account Username</label>
                            <input type="text" class="form-control" name="target_account" placeholder="e.g. player1" required>
                        </div>
                        <div class="form-group mb-2">
                            <label>BP XP Delta (+ to grant, - to deduct)</label>
                            <input type="number" class="form-control" name="xp_delta" value="1000">
                        </div>
                        <div class="form-group mb-2">
                            <label>Elite Pass Track Override</label>
                            <select class="form-control" name="elite_status_override">
                                <option value="keep">Keep Current Status</option>
                                <option value="unlock">Grant Elite Pass Track</option>
                                <option value="revoke">Revoke Elite Pass Track</option>
                            </select>
                        </div>
                        <button type="submit" class="btn btn-warning mt-2"><i class="fas fa-wrench"></i> Apply Account Adjustment</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-md-7">
            <div class="card admin-config-card mb-3">
                <div class="card-body">
                    <h3 class="h5 mb-3">7. Recent BattlePass Sacrifices &amp; Reward Claims</h3>
                    <div style="max-height:290px;overflow-y:auto;">
                        <?php if (empty($recentLogs)): ?>
                            <p class="text-muted">No BattlePass transactions recorded yet or database offline.</p>
                        <?php else: ?>
                            <table class="table table-condensed table-striped">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Account / Char</th>
                                        <th>Action</th>
                                        <th>BP XP</th>
                                        <th>Summary</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recentLogs as $logRow): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars((string)($logRow['created_at'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><strong><?php echo htmlspecialchars((string)($logRow['account_id'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></strong> <?php echo !empty($logRow['character_name']) ? '(' . htmlspecialchars((string)$logRow['character_name'], ENT_QUOTES, 'UTF-8') . ')' : ''; ?></td>
                                            <td><code><?php echo htmlspecialchars((string)($logRow['action_type'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></code></td>
                                            <td><?php echo (int)($logRow['bpxp_delta'] ?? 0); ?></td>
                                            <td><?php echo htmlspecialchars((string)($logRow['resource_label'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Item Picker for BattlePass -->
    <div class="commerce-modal" id="modal-bp-item-picker" role="dialog" aria-modal="true" aria-labelledby="modal-bp-item-picker-title" style="display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,0.75); z-index:1050; overflow-y:auto; padding:20px;">
        <div class="commerce-modal-dialog commerce-modal-lg" style="max-width:850px; margin:30px auto; background:#0e1a2b; border:1px solid #29415f; border-radius:8px; box-shadow:0 10px 30px rgba(0,0,0,0.6);">
            <div class="commerce-modal-header" style="padding:15px 20px; border-bottom:1px solid #22374f; display:flex; align-items:center; justify-content:space-between;">
                <h5 id="modal-bp-item-picker-title" style="margin:0; font-size:16px; color:#fff;"><i class="fas fa-cubes"></i> Pick an item from Commerce Catalog</h5>
                <button type="button" class="close text-white" data-bp-close-picker aria-label="Close dialog" style="background:none; border:none; font-size:24px; color:#9eb6d1; cursor:pointer;"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="commerce-modal-body" style="padding:20px;">
                <p class="commerce-recipe-help text-muted mb-3">Select an item from the active Commerce Configuration catalog for <strong id="bp-picker-target-title" class="text-white">this reward</strong>.</p>
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                    <input type="search" id="bp-picker-search" class="form-control form-control-sm" placeholder="Search by name, group, or index…" style="max-width:320px; font-size:12px;" aria-label="Search catalog items">
                    <span class="text-muted small" id="bp-picker-count"><?php echo count($bpCatalogItems); ?> item(s) available</span>
                </div>
                <div style="max-height: 420px; overflow-y: auto; border: 1px solid #22374f; border-radius: 6px; background: #0a1320;">
                    <table class="table table-hover table-striped mb-0" id="bp-picker-table" style="font-size:12px; margin:0;">
                        <thead style="position: sticky; top: 0; background: #142238; border-bottom: 2px solid #29415f; z-index: 2;">
                            <tr>
                                <th style="width:70px; color:#9eb6d1; padding:8px 10px;">Group</th>
                                <th style="width:70px; color:#9eb6d1; padding:8px 10px;">Index</th>
                                <th style="color:#9eb6d1; padding:8px 10px;">Item Name</th>
                                <th style="width:70px; color:#9eb6d1; padding:8px 10px;">Size</th>
                                <th style="width:90px; color:#9eb6d1; padding:8px 10px; text-align:right;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($bpCatalogItems)): ?>
                                <tr><td colspan="5" style="padding:16px; text-align:center; color:#94a3b8;">No items in active Commerce Catalog. Import or activate a catalog in Commerce Configuration.</td></tr>
                            <?php else: ?>
                                <?php foreach ($bpCatalogItems as $cItem):
                                    $cGrp = (int)($cItem['item_group'] ?? $cItem['group'] ?? 0);
                                    $cIdx = (int)($cItem['item_index'] ?? $cItem['index'] ?? 0);
                                    $cName = (string)($cItem['name'] ?? ('Item (' . $cGrp . ',' . $cIdx . ')'));
                                    $cW = (int)($cItem['width'] ?? 1);
                                    $cH = (int)($cItem['height'] ?? 1);
                                ?>
                                    <tr data-bp-item-row data-group="<?php echo $cGrp; ?>" data-index="<?php echo $cIdx; ?>" data-name="<?php echo htmlspecialchars($cName, ENT_QUOTES, 'UTF-8'); ?>">
                                        <td style="padding:6px 10px; vertical-align:middle;"><?php echo $cGrp; ?></td>
                                        <td style="padding:6px 10px; vertical-align:middle;"><?php echo $cIdx; ?></td>
                                        <td style="padding:6px 10px; vertical-align:middle;"><strong class="bp-picker-row-name"><?php echo htmlspecialchars($cName, ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                        <td style="padding:6px 10px; vertical-align:middle;"><?php echo $cW . '×' . $cH; ?></td>
                                        <td style="padding:6px 10px; vertical-align:middle; text-align:right;">
                                            <button type="button" class="btn btn-xs btn-primary" data-bp-select-item data-group="<?php echo $cGrp; ?>" data-index="<?php echo $cIdx; ?>" data-name="<?php echo htmlspecialchars($cName, ENT_QUOTES, 'UTF-8'); ?>">
                                                Select
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
