<?php
/**
 * Currency mappings section of Commerce Core.
 *
 * A currency is a mapping: which database holds the balance, which column
 * carries it and who owns it. The form speaks the same vocabulary as the
 * adapter, so a balance never moves to another database because the screen
 * rewrote it.
 */
if (!defined('access') || access !== 'admincp' || !isset($commerceData)) return;

$currencyEntries = (array)($commerceValues['currencies'] ?? []);
$currencyDefault = '';
foreach ($currencyEntries as $currencyCode => $currencyEntry) {
    if (is_array($currencyEntry) && !empty($currencyEntry['default'])) {
        $currencyDefault = (string)$currencyCode;
        break;
    }
}
$currencyDatabases = ['game' => 'Game database', 'account' => 'Account database'];
$currencyOwners = ['account' => 'Account balance', 'character' => 'Character balance'];

// The balances the credits configuration screen owns. A mapping points at
// one of them, so the operator picks a balance that really exists instead of
// naming a table the deployment cannot verify.
$backendCurrencies = (array)($commerceData['backend_currencies'] ?? []);
$backendCurrencyTitles = [];
foreach ($backendCurrencies as $backendCurrencyId => $backendCurrencyRow) {
    if (!is_array($backendCurrencyRow)) continue;
    $backendCurrencyTitles[(int)$backendCurrencyId] = (string)($backendCurrencyRow['config_title'] ?? ('Configuration ' . (int)$backendCurrencyId));
}

echo '<section class="commerce-currencies-workspace" aria-label="Currency mappings">';
echo '<div class="server-mode-panel">';
echo '<div class="commerce-recipe-section-head"><h4>Currency Mappings</h4></div>';
echo '<p class="commerce-recipe-help">A currency is a mapping: the database that holds the balance, the column that carries it and the owner it belongs to. Saving a mapping changes no player balance.</p>';

$commerceStart('save_currencies', 'currencies');
echo '<div class="table-responsive"><table class="table table-hover">';
echo '<thead><tr><th>Currency</th><th>Database</th><th>Schema</th><th>Table</th><th>Key column</th><th>Balance column</th><th>Owner</th><th>Maximum</th><th>Active</th><th>Actions</th></tr></thead>';
echo '<tbody>';
if ($currencyEntries === []) {
    echo '<tr><td colspan="10" class="text-muted">No currency is mapped yet.</td></tr>';
}
foreach ($currencyEntries as $currencyCode => $currencyEntry) {
    if (!is_array($currencyEntry)) continue;
    $currencyCode = (string)$currencyCode;
    $currencyDatabase = (string)($currencyEntry['database'] ?? 'game');
    $currencyOwner = (string)($currencyEntry['owner'] ?? 'account');
    $currencyNative = !empty($currencyEntry['is_native']) || in_array($currencyCode, ['ZEN', 'CHAR_ZEN'], true);
    $currencyLabel = (string)($currencyEntry['title'] ?? $currencyCode);
    echo '<tr>';
    echo '<td><strong>' . admincfg_escape($currencyLabel) . '</strong><br><small>' . admincfg_escape($currencyCode) . '</small>';
    echo '<input type="hidden" name="currencies_form[' . admincfg_escape($currencyCode) . '][code]" value="' . admincfg_escape($currencyCode) . '">';
    if (isset($currencyEntry['credit_config']) && (string)$currencyEntry['credit_config'] !== '') {
        // The configured balance this mapping points at. The reference travels
        // with the form, so a mapping keeps the balance it was made for.
        $currencyCreditRef = (string)$currencyEntry['credit_config'];
        if ($backendCurrencyTitles !== []) {
            echo '<select class="form-select form-select-sm" name="currencies_form[' . admincfg_escape($currencyCode) . '][credit_config]" aria-label="The configured balance of the ' . admincfg_escape($currencyLabel) . ' mapping">';
            echo '<option value="">No configured balance</option>';
            foreach ($backendCurrencyTitles as $backendCurrencyId => $backendCurrencyTitle) {
                $backendCurrencyRef = 'credit:' . (int)$backendCurrencyId;
                $backendCurrencySelected = ($currencyCreditRef === $backendCurrencyRef || (int)$currencyCreditRef === (int)$backendCurrencyId) ? ' selected' : '';
                echo '<option value="' . admincfg_escape($backendCurrencyRef) . '"' . $backendCurrencySelected . '>' . admincfg_escape($backendCurrencyTitle) . ' (' . (int)$backendCurrencyId . ')</option>';
            }
            echo '</select>';
        } else {
            echo '<input type="hidden" name="currencies_form[' . admincfg_escape($currencyCode) . '][credit_config]" value="' . admincfg_escape($currencyCreditRef) . '">';
        }
    }
    echo '</td>';
    // The database the balance lives in. A name this screen cannot resolve is
    // offered back untouched: only the adapter knows which physical database
    // names the deployment has in force.
    echo '<td><select class="form-select" name="currencies_form[' . admincfg_escape($currencyCode) . '][database]" aria-label="The database that holds the ' . admincfg_escape($currencyLabel) . ' balance">';
    if (!isset($currencyDatabases[$currencyDatabase])) {
        echo '<option value="' . admincfg_escape($currencyDatabase) . '" selected>' . admincfg_escape($currencyDatabase) . '</option>';
    }
    foreach ($currencyDatabases as $currencyDatabaseValue => $currencyDatabaseTitle) {
        echo '<option value="' . admincfg_escape($currencyDatabaseValue) . '"' . ($currencyDatabase === $currencyDatabaseValue ? ' selected' : '') . '>' . admincfg_escape($currencyDatabaseTitle) . '</option>';
    }
    echo '</select></td>';
    echo '<td><input type="text" class="form-control" name="currencies_form[' . admincfg_escape($currencyCode) . '][schema]" value="' . admincfg_escape((string)($currencyEntry['schema'] ?? 'dbo')) . '" aria-label="The schema that holds the ' . admincfg_escape($currencyLabel) . ' table"></td>';
    echo '<td><input type="text" class="form-control" name="currencies_form[' . admincfg_escape($currencyCode) . '][table]" value="' . admincfg_escape((string)($currencyEntry['table'] ?? '')) . '" aria-label="The table that holds the ' . admincfg_escape($currencyLabel) . ' balance"></td>';
    echo '<td><input type="text" class="form-control" name="currencies_form[' . admincfg_escape($currencyCode) . '][key]" value="' . admincfg_escape((string)($currencyEntry['key'] ?? '')) . '" aria-label="The key column of the ' . admincfg_escape($currencyLabel) . ' balance"></td>';
    echo '<td><input type="text" class="form-control" name="currencies_form[' . admincfg_escape($currencyCode) . '][column]" value="' . admincfg_escape((string)($currencyEntry['column'] ?? '')) . '" aria-label="The balance column of the ' . admincfg_escape($currencyLabel) . '"></td>';
    // The owner of the balance. The vocabulary is closed, but the field stays
    // a text input so a deployment that still carries an older owner name can
    // be seen and kept; the server refuses a name it cannot resolve.
    echo '<td><input type="text" class="form-control" name="currencies_form[' . admincfg_escape($currencyCode) . '][owner]" list="commerce-currency-owner-vocabulary" value="' . admincfg_escape($currencyOwner) . '" aria-label="The owner of the ' . admincfg_escape($currencyLabel) . ' balance"></td>';
    echo '<td><input type="number" class="form-control" name="currencies_form[' . admincfg_escape($currencyCode) . '][maximum]" min="1" max="2000000000" value="' . (int)($currencyEntry['maximum'] ?? 2000000000) . '" aria-label="The maximum ' . admincfg_escape($currencyLabel) . ' balance"></td>';
    echo '<td><input type="hidden" name="currencies_form[' . admincfg_escape($currencyCode) . '][active]" value="0">';
    echo '<input type="checkbox" name="currencies_form[' . admincfg_escape($currencyCode) . '][active]" value="1"' . (!empty($currencyEntry['active']) ? ' checked' : '') . ' aria-label="Whether the ' . admincfg_escape($currencyLabel) . ' mapping is active"></td>';
    echo '<td>';
    if ($currencyNative) {
        echo '<span class="text-muted">Native currency</span>';
    } else {
        echo '<button type="submit" form="delete_form_' . admincfg_escape($currencyCode) . '" class="btn btn-sm btn-outline-danger">Fast delete</button>';
    }
    echo '</td>';
    echo '</tr>';
}
echo '</tbody></table></div>';

echo '<div class="commerce-recipe-field mt-3" style="max-width:320px">';
echo '<label for="commerce-default-currency">The store default currency</label>';
echo '<select class="form-select" id="commerce-default-currency" name="commerce_default_currency">';
echo '<option value="">No default currency</option>';
foreach ($currencyEntries as $currencyCode => $currencyEntry) {
    if (!is_array($currencyEntry)) continue;
    echo '<option value="' . admincfg_escape((string)$currencyCode) . '"' . ((string)$currencyCode === $currencyDefault ? ' selected' : '') . '>' . admincfg_escape((string)($currencyEntry['title'] ?? $currencyCode)) . '</option>';
}
echo '</select>';
echo '<small>The store quotes this currency. It must be one of the mappings above.</small>';
echo '</div>';
echo '<div class="commerce-recipe-section-head mt-4"><h4>Map a configured balance</h4></div>';
if ($backendCurrencyTitles === []) {
    echo '<p class="commerce-recipe-help">No balance is configured at the credits configuration screen yet. A balance configured there becomes available here.</p>';
} else {
    echo '<p class="commerce-recipe-help">The balances configured at the credits configuration screen. Mapping one gives the store a currency that already exists, with the table and column the deployment declared.</p>';
    echo '<div class="commerce-recipe-fields">';
    echo '<div class="commerce-recipe-field"><label for="commerce-new-currency-credit">Configured balance</label>';
    echo '<select class="form-select" id="commerce-new-currency-credit" name="new_currency_credit_id">';
    echo '<option value="">Choose a configured balance</option>';
    foreach ($backendCurrencyTitles as $backendCurrencyId => $backendCurrencyTitle) {
        echo '<option value="' . admincfg_escape((string)(int)$backendCurrencyId) . '">' . admincfg_escape($backendCurrencyTitle) . ' (' . (int)$backendCurrencyId . ')</option>';
    }
    echo '</select><small>The mapping is added when the mappings are saved.</small></div>';
    echo '<div class="commerce-recipe-field"><label for="commerce-new-currency-code">Currency code</label><input type="text" class="form-control" id="commerce-new-currency-code" name="new_currency_code" maxlength="20" placeholder="Taken from the balance name"><small>Leave empty to use the name of the configured balance.</small></div>';
    echo '<div class="commerce-recipe-field"><label for="commerce-new-currency-max">Maximum balance</label><input type="number" class="form-control" id="commerce-new-currency-max" name="new_currency_max" min="1" max="2000000000" value="2000000000"></div>';
    echo '</div>';
}
echo '<div class="mt-3"><button type="submit" class="btn btn-primary">Save currency mappings</button></div>';
echo '</form>';
echo '<datalist id="commerce-currency-owner-vocabulary">';
foreach ($currencyOwners as $currencyOwnerValue => $currencyOwnerTitle) {
    echo '<option value="' . admincfg_escape($currencyOwnerValue) . '">' . admincfg_escape($currencyOwnerTitle) . '</option>';
}
echo '</datalist>';

// -- Fast deletion -----------------------------------------------------------
// A native currency is never deleted here. A custom mapping is, and the
// request that deletes it carries the confirmation the server requires.
foreach ($currencyEntries as $currencyCode => $currencyEntry) {
    if (!is_array($currencyEntry)) continue;
    $currencyCode = (string)$currencyCode;
    if (!empty($currencyEntry['is_native']) || in_array($currencyCode, ['ZEN', 'CHAR_ZEN'], true)) continue;
    echo '<form method="post" action="' . admincfg_escape($commerceUrl('currencies')) . '" id="delete_form_' . admincfg_escape($currencyCode) . '">';
    echo csrf_field();
    echo '<input type="hidden" name="commerce_action" value="delete_currency">';
    echo '<input type="hidden" name="commerce_complete" value="1">';
    echo '<input type="hidden" name="currency_code" value="' . admincfg_escape($currencyCode) . '">';
    echo '<input type="hidden" name="confirm" value="1">';
    echo '</form>';
}

echo '</div>';
echo '</section>';
