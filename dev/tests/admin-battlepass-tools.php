<?php
declare(strict_types=1);
/**
 * The BattlePass administration tools: the season calendar, the currency
 * selector and the live reward preview.
 *
 * The season window belongs to the configuration, so the conversion is
 * proven there. The editor itself is proven by its own source: the season
 * fields carry the calendar, the currencies are a selector instead of a free
 * text field, and the reward tracks carry a live preview that asks a reader.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
require_once $root . '/includes/backend/autoload.php';
require_once $root . '/includes/backend/src/Commerce/Config/BattlePassSettings.php';

use WebEngine\Backend\Commerce\Config\BattlePassSettings;

$checks = 0;
$check = static function (bool $ok, string $label): void {
    global $checks;
    if (!$ok) { fwrite(STDERR, 'FAIL: ' . $label . PHP_EOL); exit(1); }
    $checks++;
};

// -- The season window is one instant, edited and stored in UTC -------------
$check(BattlePassSettings::seasonWindowForEditor('2026-10-01T00:00:00Z') === '2026-10-01 00:00', 'The season window is edited as the UTC wall time.');
$check(BattlePassSettings::seasonWindowForEditor('2026-12-15T23:59:59Z') === '2026-12-15 23:59', 'The end of the season is edited as the UTC wall time.');
$check(BattlePassSettings::seasonWindowFromEditor('2026-10-01 00:00') === '2026-10-01T00:00:00Z', 'The edited window is stored as the UTC instant it names.');
$check(BattlePassSettings::seasonWindowFromEditor('2026-12-15 23:59') === '2026-12-15T23:59:00Z', 'The edited end of the season is stored as a UTC instant.');
$check(BattlePassSettings::seasonWindowFromEditor('2026-10-01T00:00:00Z') === '2026-10-01T00:00:00Z', 'A stored instant that is posted back is kept exactly.');
$check(BattlePassSettings::seasonWindowFromEditor('') === '', 'An empty window stays empty.');
$check(BattlePassSettings::seasonWindowFromEditor('when the season opens') === 'when the season opens', 'A window that is not a moment is kept as it was written.');
$check(
    BattlePassSettings::seasonWindowFromEditor(BattlePassSettings::seasonWindowForEditor(BattlePassSettings::defaults()['start_time'])) === BattlePassSettings::defaults()['start_time'],
    'The default season window survives an edit round trip.'
);

// -- The editor ships the calendar, the selector and the live preview ------
$view = (string)file_get_contents($root . '/admincp/modules/commerce_core/battlepass.php');
$check(strpos($view, 'data-bp-calendar') !== false, 'The season window is edited with a calendar.');
$check(substr_count($view, 'data-bp-calendar') === 2, 'Both the start and the end of the season have a calendar.');
$check(strpos($view, 'name="start_time"') !== false && strpos($view, 'name="end_time"') !== false, 'The season window keeps its configuration fields.');
$check(strpos($view, "\$bpCurrencySelect('currency_code'") !== false, 'The elite unlock currency is chosen from a selector.');
$check(strpos($view, "\$bpCurrencySelect(\$tKey . '_currency_code'") !== false, 'The reward currency is chosen from a selector.');
$check(strpos($view, 'name="currency_code" value=') === false, 'The elite unlock currency is not a free text field anymore.');
$check(strpos($view, '_currency_code" value=') === false, 'The reward currency is not a free text field anymore.');
$check(strpos($view, 'data-bp-preview=') !== false, 'The reward tracks carry a live preview.');
$check(strpos($view, 'data-bp-preview="<?php echo htmlspecialchars($tKey, ENT_QUOTES, \'UTF-8\'); ?>"') !== false, 'The live preview is rendered for every reward track.');
$check(strpos($view, "foreach (['free' => 'Free Track Reward', 'elite' => 'Elite Track Reward']") !== false, 'Both reward tracks are edited by the same editor.');
$check(strpos($view, 'data-bp-preview-endpoint') !== false, 'The live preview asks the administration for its answer.');

// -- The preview is a reader ----------------------------------------------
$dispatcher = (string)file_get_contents($root . '/admincp/modules/commerce_core.php');
$check(strpos($dispatcher, "isset(\$_GET['battlepass_preview'])") !== false, 'The administration answers a reward preview.');
$check(strpos($dispatcher, 'previewRewardTooltip') !== false, 'The reward preview is the BattlePass own reader.');
$previewStart = strpos($dispatcher, "isset(\$_GET['battlepass_preview'])");
$previewBlock = substr($dispatcher, $previewStart, 2200);
$check(strpos($previewBlock, 'saveSettings') === false && strpos($previewBlock, '->save(') === false, 'The reward preview writes nothing.');
$check(strpos($previewBlock, 'Guard::mutation') === false && strpos($previewBlock, 'csrf') === false, 'The reward preview carries the page security token instead of asking for a second one.');

// -- The live preview shows the item once -------------------------------
$check(strpos($view, 'bp-reward-preview') !== false, 'The reward preview has its own scope, so the catalogue editor keeps its own look.');
$adminStyles = (string)file_get_contents($root . '/admincp/css/components/admin-commerce-core.css');
$check(strpos($adminStyles, '.bp-reward-preview .commerce-catalog-preview-tooltip .mu-tt-img{display:none}') !== false, 'The reward preview does not repeat the item image inside its tooltip.');
$check(strpos($adminStyles, "\n.commerce-catalog-preview-tooltip .mu-tt-img{display:none}") === false, 'The tooltip image of other administration previews is left alone.');
$previewScript = (string)file_get_contents($root . '/admincp/js/battlepass-admin.js');
$check(strpos($previewScript, "closest('.commerce-catalog-preview-image')") !== false, 'A reward without a picture leaves no empty frame in the preview.');

// -- The editor offers the sockets and the name of the item ---------------
$check(substr_count($view, '_sockets"') >= 1, 'The reward tracks carry the sockets of their item.');
$check(strpos($view, "name=\"<?php echo \$tKey; ?>_sockets\"") !== false, 'The sockets are part of the reward the editor publishes.');
$check(strpos($view, "'item_sockets' => trim((string)(\$_POST[\$prefix . '_sockets'] ?? ''))") !== false, 'The editor publishes the sockets the administrator wrote.');
$previewScript = (string)file_get_contents($root . '/admincp/js/battlepass-admin.js');
$check(strpos($previewScript, "item_sockets: text(track + '_sockets')") !== false, 'The live preview asks with the sockets of the draft.');
$check(strpos($previewScript, 'applyDefaultTitle') !== false, 'The live preview names the reward after the item it shows.');
$check(strpos($previewScript, 'reward.item_name') !== false, 'The default title comes from the name the catalogue gives the item.');

// -- The editor connects to the loaded Item Catalog from Commerce Configuration --
$check(strpos($view, 'data-bp-catalog-select') !== false, 'The reward tracks carry a selector for the loaded Commerce Catalog.');
$check(strpos($view, 'data-bp-open-picker') !== false, 'The reward tracks offer a search button for the Commerce Catalog.');
$check(strpos($view, 'modal-bp-item-picker') !== false, 'The editor provides a modal item picker for the loaded Commerce Catalog.');
$check(strpos($previewScript, 'initCatalogPickers') !== false, 'The administration script wires the Commerce Catalog picker.');
$check(strpos($previewScript, 'data-bp-catalog-select') !== false, 'The administration script syncs the Commerce Catalog select.');

// -- The calendar and the preview script are loaded for this member -------
$scripts = (string)file_get_contents($root . '/admincp/inc/scripts.php');
$check(strpos($scripts, 'bootstrap-datepicker.min.js') !== false, 'The calendar library is loaded for the BattlePass administration.');
$check(strpos($scripts, 'js/battlepass-admin.js') !== false, 'The BattlePass administration script is loaded.');
$styles = (string)file_get_contents($root . '/admincp/inc/stylesheets.php');
$check(strpos($styles, 'bootstrap-datepicker3.min.css') !== false, 'The calendar stylesheet is loaded for the BattlePass administration.');
$check(is_file($root . '/admincp/js/battlepass-admin.js'), 'The BattlePass administration script exists.');

echo "PASS: " . $checks . " BattlePass administration checks. Configuration and editor source only; no database, HTTP or writes.\n";
