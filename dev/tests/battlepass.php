<?php
declare(strict_types=1);

/**
 * Offline test suite for the OmniDragon BattlePass Module (Altar of Ascension).
 * Verifies:
 *  - BattlePassSettings validation, 40-tier catalog, and XP/level math.
 *  - Live MU Online item tooltip hydration (.mu-item-tooltip, rarity, images).
 *  - Elite Pass unlock quote evaluation across coins, vip, both, vip_discount, and free modes.
 *  - BattlePassApplication request normalization and bounds guards.
 *  - Template view rendering with bootstrap JSON, tooltip portal, and vault selector.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use WebEngine\Backend\Commerce\Application\BattlePassApplication;
use WebEngine\Backend\Commerce\Config\BattlePassSettings;
use WebEngine\Backend\Commerce\Domain\BattlePass\BattlePassService;

function bpAssert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "[FAIL] {$message}\n");
        exit(1);
    }
}

$root = dirname(__DIR__, 2);

// 1. Verify BattlePassSettings validation and level math
$defaults = BattlePassSettings::defaults();
$validated = BattlePassSettings::validate($defaults);
bpAssert(count($validated['tiers']) === 40, 'Default BattlePass catalog must contain 40 tiers.');
bpAssert($validated['xp_per_tier'] === 1000, 'Default XP per tier must be 1000.');
bpAssert(BattlePassSettings::levelForXp(0, $validated)['level'] === 1, '0 XP should correspond to Tier 1.');
bpAssert(BattlePassSettings::levelForXp(1000, $validated)['level'] === 2, '1000 XP should correspond to Tier 2.');
bpAssert(BattlePassSettings::levelForXp(12750, $validated)['level'] === 13, '12750 XP should correspond to Tier 13.');
bpAssert(BattlePassSettings::levelForXp(999999, $validated)['level'] === 40, 'XP above cap should clamp to Tier 40.');

// 2. Verify live MU Online item tooltip hydration & image resolution (zero-DB safe)
$service = new BattlePassService(null, null, null, null, null, null, null, 'dbo', null);
$hydrated = $service->hydratedConfig();
bpAssert(count($hydrated['tiers']) === 40, 'Hydrated configuration must return 40 tiers.');

$tier10Elite = $hydrated['tiers'][9]['elite_reward'];
bpAssert($tier10Elite['type'] === 'item', 'Tier 10 Elite reward must be an item.');
bpAssert(strpos((string)$tier10Elite['tooltip_html'], 'mu-item-tooltip') !== false, 'Hydrated item reward must include .mu-item-tooltip HTML.');
bpAssert($tier10Elite['rarity'] === 'excellent', 'Tier 10 Bone Blade with exc flags must resolve to excellent rarity.');
bpAssert(!empty($tier10Elite['image_url']), 'Hydrated item reward must resolve a public item image URL.');

$tier13Elite = $hydrated['tiers'][12]['elite_reward'];
bpAssert($tier13Elite['rarity'] === 'ancient', 'Tier 13 Ancient item reward must resolve to ancient rarity.');

$tier2Free = $hydrated['tiers'][1]['free_reward'];
bpAssert($tier2Free['type'] === 'zen', 'Tier 2 Free reward must be Zen.');
bpAssert(strpos((string)$tier2Free['tooltip_html'], 'mu-item-tooltip') !== false, 'Zen reward must also include a tooltip preview.');

// 3. Verify Elite Pass unlock criteria across all 5 unlock modes
$vipNone = ['is_vip' => false, 'vip_level' => 0, 'vip_name' => 'Standard'];
$vipTier2 = ['is_vip' => true, 'vip_level' => 2, 'vip_name' => 'Gold VIP'];

// Mode: coins
$quoteCoins = $service->evaluateUnlockQuote([
    'enabled' => true,
    'unlock_mode' => 'coins',
    'currency_code' => 'WCOINC',
    'currency_label' => 'WCoinC',
    'price' => 1500,
    'min_vip_level' => 1,
    'vip_discount_percent' => 25,
], $vipNone, 2000, false);
bpAssert($quoteCoins['can_unlock'] === true && $quoteCoins['effective_price'] === 1500, 'Coins mode with sufficient balance must allow unlock at full price.');

// Mode: vip
$quoteVipDenied = $service->evaluateUnlockQuote([
    'enabled' => true,
    'unlock_mode' => 'vip',
    'currency_code' => 'WCOINC',
    'price' => 1500,
    'min_vip_level' => 2,
], $vipNone, 5000, false);
bpAssert($quoteVipDenied['can_unlock'] === false, 'VIP-only mode must reject non-VIP players even with coins.');

$quoteVipAllowed = $service->evaluateUnlockQuote([
    'enabled' => true,
    'unlock_mode' => 'vip',
    'currency_code' => 'WCOINC',
    'price' => 1500,
    'min_vip_level' => 2,
], $vipTier2, 0, false);
bpAssert($quoteVipAllowed['can_unlock'] === true && $quoteVipAllowed['effective_price'] === 0, 'VIP-only mode must allow eligible VIP players with 0 coin cost.');

// Mode: both (VIP + Coins)
$quoteBoth = $service->evaluateUnlockQuote([
    'enabled' => true,
    'unlock_mode' => 'both',
    'currency_code' => 'WCOINC',
    'price' => 1200,
    'min_vip_level' => 2,
], $vipTier2, 1500, false);
bpAssert($quoteBoth['can_unlock'] === true && $quoteBoth['effective_price'] === 1200, 'Both mode must allow player who satisfies both VIP and coin requirements.');

// Mode: vip_discount
$quoteDiscount = $service->evaluateUnlockQuote([
    'enabled' => true,
    'unlock_mode' => 'vip_discount',
    'currency_code' => 'WCOINC',
    'price' => 1000,
    'min_vip_level' => 1,
    'vip_discount_percent' => 30,
], $vipTier2, 750, false);
bpAssert($quoteDiscount['can_unlock'] === true && $quoteDiscount['effective_price'] === 700, 'VIP discount mode must apply 30% discount (1000 -> 700) for VIP players.');

// Mode: free
$quoteFree = $service->evaluateUnlockQuote([
    'enabled' => true,
    'unlock_mode' => 'free',
    'currency_code' => 'WCOINC',
    'price' => 1500,
], $vipNone, 0, false);
bpAssert($quoteFree['can_unlock'] === true && $quoteFree['effective_price'] === 0, 'Free mode must allow any player at 0 cost.');

// 3b. The currency a configured code names
$registeredCurrencies = [
    'CHAR_ZEN' => ['code' => 'CHAR_ZEN', 'name' => 'Character Zen', 'owner' => 'character', 'active' => true, 'is_native' => true],
    'WCOIN' => ['code' => 'WCOIN', 'name' => 'WCoinC', 'owner' => 'account', 'active' => true, 'is_native' => false],
];
bpAssert(BattlePassService::resolveCurrencyCode('WCOIN', $registeredCurrencies) === 'WCOIN', 'A registered currency is the currency the administrator chose.');
bpAssert(BattlePassService::resolveCurrencyCode('wcoin', $registeredCurrencies) === 'WCOIN', 'The currency code is read without regard to its case.');
bpAssert(BattlePassService::resolveCurrencyCode('ZEN', $registeredCurrencies) === 'CHAR_ZEN', 'The Zen of the game is the Zen the site registered under its own name.');
$unknownCurrencyRefused = false;
try {
    BattlePassService::resolveCurrencyCode('WCOINC', $registeredCurrencies);
} catch (\DomainException $currencyProblem) {
    $unknownCurrencyRefused = true;
}
bpAssert($unknownCurrencyRefused, 'A currency the site does not know is refused instead of being paid with another one.');
$emptyCurrencyRefused = false;
try {
    BattlePassService::resolveCurrencyCode('', $registeredCurrencies);
} catch (\DomainException $currencyProblem) {
    $emptyCurrencyRefused = true;
}
bpAssert($emptyCurrencyRefused, 'A pass without a configured currency refuses to charge one.');

// 3c. The currencies the pass offers the administrator
$payableCurrencies=$service->payableCurrencies();
bpAssert(isset($payableCurrencies['ZEN']), 'The pass always offers the Zen of the game.');
bpAssert($service->currencyIsPayable('ZEN')===false,'A pass without a runtime resolves no currency at all.');

// 3f. Sockets and the item name
$socketedReward=BattlePassSettings::normaliseReward(['type'=>'item','item_group'=>12,'item_index'=>30,'item_sockets'=>'1, 2']);
bpAssert($socketedReward!==null&&$socketedReward['item_sockets']===[1,2,255,255,255],'An editor writes the socket options as one line and the configuration keeps them.');
$emptySockets=BattlePassSettings::normaliseReward(['type'=>'item','item_group'=>12,'item_index'=>30,'item_sockets'=>'']);
bpAssert($emptySockets!==null&&$emptySockets['item_sockets']===[255,255,255,255,255],'An item without sockets keeps the five empty sockets.');
$serviceSource=(string)file_get_contents($root.'/includes/backend/src/Commerce/Domain/BattlePass/BattlePassService.php');
bpAssert(strpos($serviceSource,"'item_name'] = \$this->itemNameFor(")!==false,'The preview answers with the name the catalogue gives the item.');
bpAssert(strpos($serviceSource,'function itemNameFor(')!==false,'The catalogue owns the name of an item.');
bpAssert(strpos($serviceSource,'/\Acredit:[1-9][0-9]{0,9}\z/Di')!==false,'A currency reference is recognised in the case the configuration keeps.');

// 3g. The pass and the wallet it pays with share one session
$runtimeSource=(string)file_get_contents($root.'/includes/backend/src/Commerce/ItemCommerceRuntime.php');
bpAssert(strpos($runtimeSource,"\$session=\$kernel->connections()->get('ZendaWeb');")!==false,'The commerce runtime resolves one session for everything it owns.');
bpAssert(strpos($runtimeSource,'new CreditCurrencies($session,')!==false,'The configured wallet shares the session of the transactions that pay with it.');
bpAssert(strpos($serviceSource,'@LockTimeout = 3000')!==false,'A busy account waits briefly and is told to try again instead of freezing the page.');
bpAssert(strpos($serviceSource,'Otra operacion del Pase de Batalla esta en curso')!==false,'A refused lock says what happened and what to do.');

// 3i. The account Zen answers with the Zen the deployment registered
$providerSource=(string)file_get_contents($root.'/includes/backend/src/Database/Universal/Commerce/MssqlCurrencyProvider.php');
bpAssert(strpos($providerSource,'private function zenDefinition()')!==false,'The account Zen answers with the Zen the deployment registered.');
bpAssert(strpos($providerSource,'$map=$this->zenDefinition();')!==false,'The Zen balance reads the registered Zen.');
bpAssert(strpos($providerSource,"foreach(['ZEN','CHAR_ZEN'] as \$code)")!==false,'A deployment may publish the account Zen or the character Zen it keeps.');

// 3j. The sockets an editor writes reach the item bytes
$socketedReward=BattlePassSettings::normaliseReward(['type'=>'item','item_group'=>12,'item_index'=>30,'item_sockets'=>'1, 3']);
bpAssert($socketedReward!==null&&$socketedReward['item_sockets']===[1,3,255,255,255],'The sockets an editor writes as one line become the five sockets of the item.');
$emptySockets=BattlePassSettings::normaliseReward(['type'=>'item','item_group'=>12,'item_index'=>30,'item_sockets'=>'']);
bpAssert($emptySockets!==null&&$emptySockets['item_sockets']===[255,255,255,255,255],'An item without sockets keeps the five empty sockets.');
$adminView=(string)file_get_contents($root.'/admincp/modules/commerce_core/battlepass.php');
bpAssert(strpos($adminView,"trim((string)(\$_POST[\$prefix . '_sockets']")!==false,'The editor publishes the sockets the administrator wrote.');
$adminScript=(string)file_get_contents($root.'/admincp/js/battlepass-admin.js');
bpAssert(strpos($adminScript,"item_sockets: text(track + '_sockets')")!==false,'The live preview asks with the sockets of the draft.');

// 3h. Every live answer speaks one contract: a success carries "ok"
$moduleSource=(string)file_get_contents($root.'/modules/battlepass.php');bpAssert(strpos($moduleSource,"'ok' => true")!==false,'The live endpoint answers with the success marker.');
foreach(["unlockElite","sacrifice","claimReward"] as $liveOperation){
    bpAssert(strpos($moduleSource,'$battlePassApp->'.$liveOperation.'(')!==false,'The live endpoint owns the '.$liveOperation.' operation.');
}
bpAssert(substr_count($moduleSource,'echo json_encode($ok($result)')===3,'Every live transaction answers with the success marker.');

// 3e. The interface waits for that marker
$interfaceSource=(string)file_get_contents($root.'/templates/default/js/battlepass.js');
bpAssert(substr_count($interfaceSource,'if (!res || !res.ok)')===4,'Every live action asks for the success marker before it reports a failure.');

// 3k. The interface is loaded once, so one click claims one reward
$pageView=(string)file_get_contents($root.'/templates/default/inc/battlepass.php');
bpAssert(preg_match('/<script[^>]*battlepass\.js/i',$pageView)!==1,'The view does not load the interface a second time.');
bpAssert(strpos($interfaceSource,'__battlePassAppLoaded')!==false,'The interface refuses to load itself twice.');
bpAssert(strpos($interfaceSource,"'SIN PREMIO'")!==false,'A tier without a reward says so instead of offering a claim that cannot succeed.');
bpAssert(strpos($interfaceSource,'if (!r[t] || r[t].empty) return false;')!==false,'A tier without a reward is never claimable.');

// 3c. The sacrifice records the character it used, never as an address
$serviceSource = (string)file_get_contents($root . '/includes/backend/src/Commerce/Domain/BattlePass/BattlePassService.php');
$sacrificeAudit = '';
if (preg_match("/Audit::record\((?:[^;]*?)'BATTLEPASS_SACRIFICE'(?:[^;]*?)\);/s", $serviceSource, $auditMatch) === 1) {
    $sacrificeAudit = $auditMatch[0];
}
bpAssert($sacrificeAudit !== '', 'The sacrifice is recorded in the audit trail.');
bpAssert(strpos($sacrificeAudit, "'BATTLEPASS_SACRIFICE'") !== false, 'The sacrifice keeps its own audit action.');
$sacrificeAddressSlot = substr($sacrificeAudit, 0, (int)strpos($sacrificeAudit, "'BATTLEPASS_SACRIFICE'"));
bpAssert(strpos($sacrificeAddressSlot, '$character') === false, 'The sacrificed character is not recorded as the audit address.');
bpAssert(strpos($sacrificeAudit, "'character' => \$character") !== false, 'The sacrificed character is recorded in the audit state.');

// 4. Verify BattlePassApplication contract & previewRewardTooltip
$app = new BattlePassApplication($service, $root);
$preview = $app->previewRewardTooltip([
    'type' => 'item',
    'title' => 'Bone Blade +13',
    'item' => ['group' => 0, 'index' => 22, 'level' => 13, 'skill' => true, 'luck' => true, 'opt' => 4, 'exc' => 7],
]);
bpAssert($preview['rarity'] === 'excellent', 'Application previewRewardTooltip must hydrate item rarity.');
bpAssert(strpos((string)$preview['tooltip_html'], 'Bone Blade') !== false, 'Application previewRewardTooltip must render item name in tooltip HTML.');

// 5. Verify Template Rendering
if (!defined('access')) define('access', 'index');
if (!defined('__BASE_URL__')) define('__BASE_URL__', 'https://omnidragon.test/');
if (!defined('__PATH_TEMPLATE_ROOT__')) define('__PATH_TEMPLATE_ROOT__', $root . '/templates/default/');
if (!defined('__PATH_TEMPLATE_IMG__')) define('__PATH_TEMPLATE_IMG__', __BASE_URL__ . 'templates/default/img/');
if (!defined('__PATH_TEMPLATE_JS__')) define('__PATH_TEMPLATE_JS__', __BASE_URL__ . 'templates/default/js/');

$battlePassBootstrapCharacters = [
    ['id' => 'char-1', 'name' => 'TestDK', 'className' => 'Blade Master', 'level' => 400, 'balances' => ['exp' => 25000000, 'resets' => 15, 'grandResets' => 2]],
];
$battlePassBootstrapPayload = [
    'isAuthenticated' => true,
    'account' => 'tester',
    'liveBackend' => false,
    'ajaxEndpoint' => '?page=battlepass&ajax=1',
    'config' => $hydrated,
    'player' => null,
    'characters' => $battlePassBootstrapCharacters,
];

ob_start();
require $root . '/templates/default/inc/battlepass.php';
$renderedHtml = (string)ob_get_clean();

bpAssert(strpos($renderedHtml, 'id="battlepassApp"') !== false, 'Rendered view must contain #battlepassApp.');
bpAssert(strpos($renderedHtml, 'id="battlepassBootstrapData"') !== false, 'Rendered view must contain #battlepassBootstrapData JSON script.');
bpAssert(strpos($renderedHtml, 'id="bpItemTooltipPortal"') !== false, 'Rendered view must contain #bpItemTooltipPortal floating tooltip container.');
bpAssert(strpos($renderedHtml, 'id="bpVaultSelect"') !== false, 'Rendered view must contain #bpVaultSelect warehouse target selector.');

// 6. Verify Schema-Driven Configuration Engine Integration for BattlePass
$bpSchema = BattlePassSettings::schemaRegistry();
$bpGrouped = $bpSchema->grouped();
bpAssert(isset($bpGrouped['Season & Delivery'], $bpGrouped['Elite Pass & VIP Rules'], $bpGrouped['Altar Sacrifices']), 'BattlePass SchemaRegistry must expose Season & Delivery, Elite Pass & VIP Rules, and Altar Sacrifices categories.');
$bpSchemaValues = BattlePassSettings::toSchemaValues($defaults);
bpAssert($bpSchemaValues['battlepass_is_active'] === true && $bpSchemaValues['battlepass_xp_per_tier'] === 1000, 'BattlePassSettings::toSchemaValues projects nested settings into flat schema keys.');
$bpHandler = new \WebEngine\Backend\Config\SchemaHandler(new \WebEngine\Backend\Config\LookupRegistry());
$bpSubmission = [
    'battlepass_is_active' => '1',
    'battlepass_season_id' => '2',
    'battlepass_season_id_confirm' => '1',
    'battlepass_xp_per_tier' => '1500',
    'battlepass_require_offline' => '1',
    'battlepass_delivery_vault_mode' => 'vault_0',
    'battlepass_elite_enabled' => '1',
    'battlepass_elite_unlock_mode' => 'vip_discount',
    'battlepass_elite_currency' => 'wcoinp',
    'battlepass_elite_price' => '2500',
    'battlepass_elite_min_vip_level' => '2',
    'battlepass_vip_discount_percent' => '35',
    'battlepass_sacrifice_exp_enabled' => '1',
    'battlepass_sacrifice_exp_min_level' => '380',
    'battlepass_sacrifice_exp_reward' => '600',
    'battlepass_sacrifice_reset_enabled' => '0',
    'battlepass_sacrifice_reset_cost' => '999', // Inactive child preserved as safe default
    'battlepass_sacrifice_reset_reward' => '999999',
    'battlepass_sacrifice_greset_enabled' => '1',
    'battlepass_sacrifice_greset_cost' => '2',
    'battlepass_sacrifice_greset_reward' => '7500',
];
$bpValidatedSchema = $bpHandler->validate($bpSchema, $bpSubmission, $bpSchemaValues);
$bpApplied = BattlePassSettings::applySchemaValues($bpValidatedSchema, $defaults);
bpAssert($bpApplied['season_id'] === 2 && $bpApplied['xp_per_tier'] === 1500 && $bpApplied['delivery_vault_mode'] === 'vault_0', 'BattlePassSettings::applySchemaValues updates seasonal and vault delivery settings.');
bpAssert($bpApplied['elite_unlock']['unlock_mode'] === 'vip_discount' && $bpApplied['elite_unlock']['vip_discount_percent'] === 35, 'BattlePassSettings::applySchemaValues updates Elite Pass unlock mode and VIP discount.');
bpAssert($bpApplied['sacrifices']['resets']['enabled'] === false && $bpApplied['sacrifices']['resets']['cost_per_unit'] === 1, 'Disabled sacrifice child controls preserve safe default values.');
bpAssert(count($bpApplied['tiers']) === 40, 'BattlePassSettings::applySchemaValues preserves all 40 seasonal reward tiers.');

echo "OK: BattlePass module unit & view suite passed all checks.\n";
