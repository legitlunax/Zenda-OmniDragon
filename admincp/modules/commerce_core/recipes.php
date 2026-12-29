<?php
/**
 * Workshop recipes section of Commerce Core.
 *
 * The section owns the recipe builder. The browser edits the definition in the
 * textarea and the visual editor reads the same JSON, so what the operator
 * sees is what the server stores. Nothing here executes a recipe: a recipe is
 * a definition, and the Workshop is what runs it.
 */
if (!defined('access') || access !== 'admincp' || !isset($commerceData)) return;

// -- The definition the editor starts from -----------------------------------
$recipeDefaults = [
    'code' => '',
    'name' => '',
    'base_success_rate' => 5000,
    'max_success_rate' => 8000,
    'failure_behavior' => 'BURN',
    'is_enabled' => false,
    'active_from' => null,
    'active_until' => null,
    'restrictions' => [],
    'components' => [],
];
$recipeRows = (array)($commerceData['recipes'] ?? []);
$recipeTemplates = (array)($commerceData['templates'] ?? []);
$recipeCategories = (array)($commerceData['template_categories'] ?? []);
$recipeCatalogItems = (array)($commerceData['catalog_items'] ?? []);
$recipeDraftJson = (isset($commerceData['recipe_draft_json']) && is_string($commerceData['recipe_draft_json']))
    ? $commerceData['recipe_draft_json']
    : null;
$recipeSaved = (isset($commerceData['recipe']) && is_array($commerceData['recipe'])) ? $commerceData['recipe'] : null;
$recipeDefinition = ($recipeSaved !== null && $recipeSaved !== []) ? $recipeSaved : $recipeDefaults;
$recipeDefinitionText = '';
try {
    $recipeDefinitionText = (string)$commerceJson($recipeDefinition);
} catch (Throwable $recipeEncodingError) {
    $recipeDefinitionText = (string)json_encode($recipeDefaults, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
// A refused save keeps the definition the operator sent, byte for byte, so the
// editor never invents a replacement for what the server rejected.
if ($recipeDraftJson !== null) $recipeDefinitionText = $recipeDraftJson;

// -- The vocabulary the builder offers ---------------------------------------
$recipeWorkshopTypes = [
    'upgrade' => 'Upgrade',
    'exchange' => 'Exchange',
    'crafting' => 'Crafting',
    'recycling' => 'Recycling',
    'fusion' => 'Fusion',
    'evolution' => 'Evolution',
];
$recipeFailureBehaviors = [
    '' => 'Recipe default',
    'BURN' => 'Burn the materials',
    'KEEP' => 'Keep the materials',
    'DOWNGRADE_ZERO' => 'Downgrade the result to level 0',
    'DOWNGRADE_STEP' => 'Downgrade the result by a number of levels',
    'DOWNGRADE_RANDOM' => 'Downgrade the result by a random number of levels',
];
$recipeClasses = [
    0 => 'Dark Wizard',
    1 => 'Soul Master',
    16 => 'Dark Knight',
    17 => 'Blade Knight',
    32 => 'Fairy Elf',
    33 => 'Muse Elf',
    48 => 'Magic Gladiator',
    49 => 'Dark Lord',
    64 => 'Dark Summoner',
    65 => 'Master of Cerberus',
];
$recipeCurrencyCodes = array_keys((array)($commerceValues['currencies'] ?? []));
$recipeCatalogMap = [];
foreach ($recipeCatalogItems as $recipeCatalogItem) {
    if (!is_array($recipeCatalogItem)) continue;
    $recipeGroup = (int)($recipeCatalogItem['group'] ?? 0);
    $recipeIndex = (int)($recipeCatalogItem['index'] ?? 0);
    $recipeCatalogMap[$recipeGroup . ':' . $recipeIndex] = (string)($recipeCatalogItem['name'] ?? ($recipeGroup . ':' . $recipeIndex));
}
$recipeCatalogJson = (string)json_encode($recipeCatalogMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$recipeCurrencyJson = (string)json_encode(array_values($recipeCurrencyCodes), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$recipeImageJson = (string)json_encode(['items' => [], 'categories' => [], 'placeholder' => ''], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$recipeRestrictions = (is_array($recipeDefinition['restrictions'] ?? null) ? $recipeDefinition['restrictions'] : []);
$recipeFieldValue = static function (string $key, $fallback = '') use ($recipeDefinition, $recipeRestrictions) {
    if (array_key_exists($key, $recipeRestrictions)) return $recipeRestrictions[$key];
    return $recipeDefinition[$key] ?? $fallback;
};

echo '<section class="commerce-recipes-workspace" aria-label="Workshop recipes">';
echo '<div class="server-mode-panel">';

// -- Header ------------------------------------------------------------------
echo '<div class="commerce-recipe-section-head"><h4>Workshop Recipes</h4>';
echo '<div class="commerce-recipe-filters">';
echo '<button type="button" class="commerce-recipe-icon" id="btn-open-import-modal" aria-label="Import the Season 6 recipe templates" title="Import the Season 6 recipe templates"><i class="fas fa-file-import" aria-hidden="true"></i></button>';
echo '</div></div>';
echo '<p class="commerce-recipe-help">A recipe is a definition, never an execution. The visual editor and the JSON below are the same definition: the browser edits the JSON, and the server stores exactly what it receives.</p>';

$workshopSettings = (array)($commerceData['workshop_settings'] ?? ['active' => '1']);
$isWorkshopActive = in_array($workshopSettings['active'] ?? '1', ['1', 1, true, 'true'], true);

echo '<form method="post" action="' . admincfg_escape($commerceUrl('recipes')) . '" class="admin-workshop-settings-form" style="margin-bottom: 24px;">';
echo csrf_field();
echo '<input type="hidden" name="commerce_complete" value="1">';
echo '<input type="hidden" name="commerce_action" value="save_workshop_settings">';
echo '<div class="card admin-config-card" style="margin-bottom:20px; background:var(--gb-panel, #1e293b); border:1px solid var(--gb-line, #334155); border-radius:8px; padding:16px;">';
echo '<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">';
echo '<div>';
echo '<h4 style="margin:0 0 4px 0; font-size:1.1rem; color:var(--gb-cyan, #38bdf8);">';
echo '<i class="fas fa-hammer" aria-hidden="true"></i> Workshop Module Status';
echo '</h4>';
echo '<p class="text-muted" style="margin:0; font-size:0.9rem;">';
echo 'Controls player access to the crafting forge at /usercp/workshop and the recipe subsystem.';
echo '</p>';
echo '</div>';
echo '<div style="display:flex; align-items:center; gap:12px;">';
echo '<select name="active" class="form-control" style="width:auto; display:inline-block;">';
echo '<option value="1"' . ($isWorkshopActive ? ' selected' : '') . '>Enabled</option>';
echo '<option value="0"' . (!$isWorkshopActive ? ' selected' : '') . '>Disabled</option>';
echo '</select>';
echo '<button type="submit" class="btn btn-primary btn-sm">';
echo '<i class="fas fa-save" aria-hidden="true"></i> Save Status';
echo '</button>';
echo '</div>';
echo '</div>';
echo '</div>';
echo '</form>';

// -- Wizard steps ------------------------------------------------------------
echo '<div class="commerce-recipe-steps" role="group" aria-label="Recipe builder steps">';
$recipeSteps = [
    ['recipe-step-rules', '1 Rules &amp; identity'],
    ['recipe-step-ingredients', '2 Item ingredients <span class="step-num" id="step-badge-ingredients">0</span>'],
    ['recipe-step-currencies', '3 Currency costs <span class="step-num" id="step-badge-currencies">0</span>'],
    ['recipe-step-rewards', '4 Outputs &amp; rewards <span class="step-num" id="step-badge-rewards">0</span>'],
    ['recipe-step-preview', '5 Live preview &amp; save'],
];
foreach ($recipeSteps as $recipeStepIndex => $recipeStep) {
    echo '<button type="button" class="commerce-recipe-step-btn' . ($recipeStepIndex === 0 ? ' is-active' : '') . '" data-step-target="' . admincfg_escape($recipeStep[0]) . '">' . $recipeStep[1] . '</button>';
}
echo '</div>';

// -- Toolbar and filters -----------------------------------------------------
echo '<div class="commerce-recipe-toolbar">';
echo '<div class="commerce-recipe-search-wrap">';
echo '<input type="search" id="recipe-search-input" class="form-control" aria-label="Search recipes by code or name" placeholder="Search recipes by code or name">';
echo '<select id="recipe-category-filter" class="form-select" aria-label="Filter recipes by category"><option value="">All categories</option>';
foreach ($recipeCategories as $recipeCategoryKey => $recipeCategoryTitle) {
    echo '<option value="' . admincfg_escape((string)$recipeCategoryKey) . '">' . admincfg_escape((string)$recipeCategoryTitle) . '</option>';
}
echo '</select>';
echo '<select id="recipe-status-filter" class="form-select" aria-label="Filter recipes by status"><option value="">All statuses</option><option value="enabled">Enabled</option><option value="disabled">Disabled</option></select>';
echo '</div>';
echo '<div class="commerce-recipe-filters">';
echo '<a class="btn btn-sm btn-outline-secondary" href="' . admincfg_escape($commerceUrl('recipes')) . '">Refresh</a>';
echo '</div>';
echo '</div>';

// -- Bulk bar ----------------------------------------------------------------
echo '<div id="recipe-bulk-bar" class="commerce-recipe-bulk-bar" style="display:none">';
echo '<span id="recipe-bulk-count">0 selected</span>';
echo '<button type="button" class="btn btn-sm btn-danger" id="btn-bulk-delete"><i class="fas fa-trash" aria-hidden="true"></i> <span id="bulk-btn-count">0</span> Delete selected</button>';
echo '<label class="form-check"><input type="checkbox" id="recipe-select-all-bulk" class="form-check-input"> Select every visible recipe</label>';
echo '</div>';

// -- Recipe list -------------------------------------------------------------
echo '<div class="table-responsive"><table id="commerce-recipes-table" class="table table-hover">';
echo '<thead><tr><th><input type="checkbox" id="recipe-select-all" aria-label="Select every visible recipe"></th><th>Code</th><th>Name</th><th>Category</th><th>Success rate</th><th>Status</th><th>Actions</th></tr></thead>';
echo '<tbody>';
if ($recipeRows === []) {
    echo '<tr><td colspan="7" class="text-muted">No recipe is defined yet. The editor below creates the first one.</td></tr>';
}
foreach ($recipeRows as $recipeRow) {
    if (!is_array($recipeRow)) continue;
    $recipeRowId = (int)($recipeRow['id'] ?? 0);
    $recipeRowCode = (string)($recipeRow['code'] ?? '');
    $recipeRowName = (string)($recipeRow['name'] ?? '');
    $recipeRowCategory = (string)($recipeRow['category'] ?? '');
    $recipeRowEnabled = !empty($recipeRow['is_enabled']);
    $recipeRowStatus = $recipeRowEnabled ? 'enabled' : 'disabled';
    $recipeRowLabel = $recipeRowName !== '' ? $recipeRowName : $recipeRowCode;
    echo '<tr class="recipe-table-row" data-id="' . $recipeRowId . '" data-name="' . admincfg_escape($recipeRowName) . '" data-code="' . admincfg_escape($recipeRowCode) . '" data-category="' . admincfg_escape($recipeRowCategory) . '" data-status="' . admincfg_escape($recipeRowStatus) . '">';
    echo '<td><input type="checkbox" class="recipe-row-checkbox" value="' . $recipeRowId . '" aria-label="Select the recipe ' . admincfg_escape($recipeRowLabel) . '"></td>';
    echo '<td>' . admincfg_escape($recipeRowCode) . '</td>';
    echo '<td>' . admincfg_escape($recipeRowName) . '</td>';
    echo '<td>' . admincfg_escape($recipeRowCategory !== '' ? $recipeRowCategory : 'Uncategorised') . '</td>';
    echo '<td>' . (int)($recipeRow['base_success_rate'] ?? 0) . ' / ' . (int)($recipeRow['max_success_rate'] ?? 0) . '</td>';
    echo '<td>' . ($recipeRowEnabled ? 'Enabled' : 'Disabled') . '</td>';
    echo '<td>';
    echo '<a class="commerce-recipe-icon" href="' . admincfg_escape($commerceUrl('recipes') . '&edit=' . $recipeRowId) . '" aria-label="Edit the recipe ' . admincfg_escape($recipeRowLabel) . '" title="Edit the recipe ' . admincfg_escape($recipeRowLabel) . '"><i class="fas fa-pen" aria-hidden="true"></i></a>';
    echo '<button type="button" class="commerce-recipe-icon btn-recipe-toggle" data-id="' . $recipeRowId . '" data-enable="' . ($recipeRowEnabled ? '0' : '1') . '" aria-label="' . ($recipeRowEnabled ? 'Disable' : 'Enable') . ' the recipe ' . admincfg_escape($recipeRowLabel) . '" title="' . ($recipeRowEnabled ? 'Disable' : 'Enable') . ' this recipe"><i class="fas fa-power-off" aria-hidden="true"></i></button>';
    echo '<button type="button" class="commerce-recipe-icon btn-recipe-duplicate" data-id="' . $recipeRowId . '" aria-label="Duplicate the recipe ' . admincfg_escape($recipeRowLabel) . '" title="Duplicate this recipe"><i class="fas fa-copy" aria-hidden="true"></i></button>';
    echo '<button type="button" class="commerce-recipe-icon btn-recipe-delete" data-id="' . $recipeRowId . '" data-name="' . admincfg_escape($recipeRowLabel) . '" aria-label="Delete the recipe ' . admincfg_escape($recipeRowLabel) . '" title="Delete this recipe"><i class="fas fa-trash" aria-hidden="true"></i></button>';
    echo '</td></tr>';
}
echo '</tbody></table></div>';

// -- The builder -------------------------------------------------------------
$commerceStart('save_recipe', 'recipes');
echo '<div id="commerce-recipe-builder" class="commerce-recipe-builder" data-catalog-items="' . admincfg_escape($recipeCatalogJson) . '" data-image-assets="' . admincfg_escape($recipeImageJson) . '" data-currencies="' . admincfg_escape($recipeCurrencyJson) . '">';
echo '<div id="recipe-editor-status" class="commerce-recipe-notice" role="status" hidden></div>';

// Rules and identity
echo '<div class="commerce-recipe-section-head" id="recipe-step-rules"><h4>Rules &amp; identity</h4><span id="recipe-header-rate-pill" class="commerce-recipe-rate-badge">Base: 50% / Max: 80%</span></div>';
echo '<div class="commerce-recipe-fields">';
echo '<div class="commerce-recipe-field"><label for="recipe-field-name">Name</label><input type="text" class="form-control" id="recipe-field-name" name="recipe_name" value="' . admincfg_escape((string)($recipeDefinition['name'] ?? '')) . '"><small>The operator-facing name of the recipe.</small></div>';
echo '<div class="commerce-recipe-field"><label for="recipe-field-code">Code</label><input type="text" class="form-control" id="recipe-field-code" name="recipe_code" value="' . admincfg_escape((string)($recipeDefinition['code'] ?? '')) . '"><small>The stable identifier the Workshop calls the recipe by.</small></div>';
echo '<div class="commerce-recipe-field"><label for="recipe-field-status">Status</label><select class="form-select" id="recipe-field-status" name="recipe_status"><option value="0"' . (empty($recipeDefinition['is_enabled']) ? ' selected' : '') . '>Disabled</option><option value="1"' . (!empty($recipeDefinition['is_enabled']) ? ' selected' : '') . '>Enabled</option></select><small>A disabled recipe is never offered to a player.</small></div>';
echo '<div class="commerce-recipe-field"><label for="recipe-field-failure">Failure behaviour</label><select class="form-select" id="recipe-field-failure" name="recipe_failure">';
foreach ($recipeFailureBehaviors as $recipeFailureValue => $recipeFailureTitle) {
    echo '<option value="' . admincfg_escape((string)$recipeFailureValue) . '"' . ((string)($recipeDefinition['failure_behavior'] ?? '') === (string)$recipeFailureValue ? ' selected' : '') . '>' . admincfg_escape($recipeFailureTitle) . '</option>';
}
echo '</select><small>What happens to the materials when the attempt fails.</small></div>';
echo '<div class="commerce-recipe-field"><label for="recipe-field-base-rate">Base success rate</label><input type="number" class="form-control" id="recipe-field-base-rate" name="recipe_base_rate" min="0" max="10000" value="' . (int)($recipeDefinition['base_success_rate'] ?? 5000) . '"><span class="commerce-recipe-rate-badge" id="recipe-badge-base-rate">50%</span></div>';
echo '<div class="commerce-recipe-field"><label for="recipe-field-max-rate">Maximum success rate</label><input type="number" class="form-control" id="recipe-field-max-rate" name="recipe_max_rate" min="0" max="10000" value="' . (int)($recipeDefinition['max_success_rate'] ?? 8000) . '"><span class="commerce-recipe-rate-badge" id="recipe-badge-max-rate">80%</span></div>';
echo '<div class="commerce-recipe-field"><label for="recipe-field-active-from">Active from</label><input type="text" class="form-control" id="recipe-field-active-from" name="recipe_active_from" value="' . admincfg_escape((string)($recipeDefinition['active_from'] ?? '')) . '"><small>An empty value means the recipe is always available.</small></div>';
echo '<div class="commerce-recipe-field"><label for="recipe-field-active-until">Active until</label><input type="text" class="form-control" id="recipe-field-active-until" name="recipe_active_until" value="' . admincfg_escape((string)($recipeDefinition['active_until'] ?? '')) . '"><small>An empty value means the recipe never expires.</small></div>';
echo '</div>';

// Workshop category and restrictions
echo '<div class="commerce-recipe-section-head"><h4>Workshop category and restrictions</h4></div>';
echo '<div class="commerce-recipe-fields">';
echo '<div class="commerce-recipe-field"><label for="recipe-field-workshop-type">Workshop category</label><select class="form-select" id="recipe-field-workshop-type" name="recipe_workshop_type"><option value="">No category</option>';
foreach ($recipeWorkshopTypes as $recipeTypeValue => $recipeTypeTitle) {
    echo '<option value="' . admincfg_escape((string)$recipeTypeValue) . '"' . ((string)$recipeFieldValue('workshop_type', '') === (string)$recipeTypeValue ? ' selected' : '') . '>' . admincfg_escape($recipeTypeTitle) . '</option>';
}
echo '</select><small id="recipe-workshop-description">Choose an optional category. Item requirements, costs and output rules define every operation.</small></div>';
echo '<div class="commerce-recipe-field"><label for="recipe-field-limit-account">Account limit</label><input type="number" class="form-control" id="recipe-field-limit-account" name="recipe_limit_account" min="0" value="' . (int)$recipeFieldValue('account_limit', 0) . '"><small>How many times one account may run the recipe.</small></div>';
echo '<div class="commerce-recipe-field"><label for="recipe-field-limit-character">Character limit</label><input type="number" class="form-control" id="recipe-field-limit-character" name="recipe_limit_character" min="0" value="' . (int)$recipeFieldValue('character_limit', 0) . '"><small>How many times one character may run the recipe.</small></div>';
echo '<div class="commerce-recipe-field"><label for="recipe-field-min-level">Minimum level</label><input type="number" class="form-control" id="recipe-field-min-level" name="recipe_min_level" min="0" value="' . (int)$recipeFieldValue('min_level', 0) . '"><small>The lowest character level the recipe accepts.</small></div>';
echo '<div class="commerce-recipe-field"><label for="recipe-field-max-level">Maximum level</label><input type="number" class="form-control" id="recipe-field-max-level" name="recipe_max_level" min="0" value="' . (int)$recipeFieldValue('max_level', 0) . '"><small>The highest character level the recipe accepts.</small></div>';
echo '<div class="commerce-recipe-field"><label for="recipe-field-luck-bonus">Luck bonus</label><input type="number" class="form-control" id="recipe-field-luck-bonus" name="recipe_luck_bonus" min="0" value="' . (int)$recipeFieldValue('luck_bonus', 0) . '"><small>The luck the recipe adds to the roll.</small></div>';
echo '<div class="commerce-recipe-field"><label for="recipe-field-talisman-bonus">Talisman bonus</label><input type="number" class="form-control" id="recipe-field-talisman-bonus" name="recipe_talisman_bonus" min="0" value="' . (int)$recipeFieldValue('talisman_bonus', 0) . '"><small>The talisman bonus the recipe adds to the roll.</small></div>';
echo '<div class="commerce-recipe-field" id="recipe-downgrade-levels-wrap"><label for="recipe-field-downgrade-levels">Downgrade levels</label><input type="number" class="form-control" id="recipe-field-downgrade-levels" name="recipe_downgrade_levels" min="1" max="15" value="' . (int)$recipeFieldValue('downgrade_levels', 1) . '"><small>How many levels a failed attempt takes away.</small></div>';
echo '</div>';
echo '<div class="commerce-recipe-class-grid">';
foreach ($recipeClasses as $recipeClassValue => $recipeClassTitle) {
    echo '<label class="commerce-recipe-class-item"><input type="checkbox" class="recipe-class-checkbox" value="' . $recipeClassValue . '"' . (in_array($recipeClassValue, array_map('intval', (array)($recipeRestrictions['classes'] ?? [])), true) ? ' checked' : '') . '> ' . admincfg_escape($recipeClassTitle) . '</label>';
}
echo '<label class="commerce-recipe-class-item"><input type="checkbox" id="recipe-field-allow-extra" name="recipe_allow_extra"' . (!empty($recipeRestrictions['allow_extra_ingredients']) ? ' checked' : '') . '> Extra ingredients allowed</label>';
echo '</div>';

// Ingredients
echo '<div class="commerce-recipe-section-head" id="recipe-step-ingredients"><h4>Item ingredients</h4><div class="commerce-recipe-filters">';
echo '<button type="button" class="btn btn-sm btn-outline-primary" data-recipe-action="add-ingredient"><i class="fas fa-plus" aria-hidden="true"></i> Add ingredient</button>';
echo '</div></div>';
echo '<div id="recipe-ingredients-list" class="commerce-recipe-components"></div>';
echo '<p class="commerce-recipe-help">Ingredients: <span id="recipe-ingredient-count">0</span></p>';

// Currencies
echo '<div class="commerce-recipe-section-head" id="recipe-step-currencies"><h4>Currency costs</h4><div class="commerce-recipe-filters">';
echo '<button type="button" class="btn btn-sm btn-outline-primary" data-recipe-action="add-currency"><i class="fas fa-plus" aria-hidden="true"></i> Add currency cost</button>';
echo '</div></div>';
echo '<div id="recipe-currencies-list" class="commerce-recipe-components"></div>';
echo '<p class="commerce-recipe-help">Currency costs: <span id="recipe-currency-count">0</span></p>';

// Rewards
echo '<div class="commerce-recipe-section-head" id="recipe-step-rewards"><h4>Outputs and rewards</h4><div class="commerce-recipe-filters">';
echo '<button type="button" class="btn btn-sm btn-outline-primary" data-recipe-action="add-reward"><i class="fas fa-plus" aria-hidden="true"></i> Add output</button>';
echo '</div></div>';
echo '<div id="recipe-rewards-list" class="commerce-recipe-components"></div>';
echo '<p class="commerce-recipe-help">Outputs: <span id="recipe-reward-count">0</span></p>';

// Live preview and the definition that is stored
echo '<div class="commerce-recipe-section-head" id="recipe-step-preview"><h4>Live preview and save</h4></div>';
echo '<div id="recipe-live-preview-box" class="commerce-recipe-preview-box"></div>';
echo '<details class="commerce-recipe-detail"' . ($recipeDraftJson !== null ? ' open' : '') . '>';
echo '<summary>The definition the server stores</summary>';
echo '<p class="commerce-recipe-help">This is the definition that is sent and saved. The visual editor above reads and writes the same JSON.</p>';
echo '<textarea class="form-control" id="recipe_json_textarea" name="recipe" rows="18" spellcheck="false">' . admincfg_escape($recipeDefinitionText) . '</textarea>';
echo '</details>';
echo '<div class="d-flex justify-content-end gap-2 mt-3">';
echo '<button type="button" class="commerce-recipe-icon" data-recipe-action="sync-from-json" aria-label="Re-sync the visual editor from the definition below" title="Re-sync the visual editor from the definition below"><i class="fas fa-rotate" aria-hidden="true"></i></button>';
echo '<button type="submit" class="commerce-recipe-icon" aria-label="Save the recipe definition" title="Save the recipe definition"><i class="fas fa-save" aria-hidden="true"></i></button>';
echo '</div>';
echo '</div>';
echo '</form>';

// -- The confirmation dialogs and the auxiliary forms -------------------------
echo '<div class="commerce-modal" id="modal-recipe-delete" role="dialog" aria-modal="true" aria-labelledby="modal-recipe-delete-title">';
echo '<div class="commerce-modal-dialog">';
echo '<div class="commerce-modal-header"><h5 id="modal-recipe-delete-title">Delete recipe</h5><button type="button" class="close" data-close-modal="modal-recipe-delete" aria-label="Close the dialog"><span aria-hidden="true">&times;</span></button></div>';
echo '<div class="commerce-modal-body">';
echo '<p>Delete <strong id="delete-recipe-title-target">this recipe</strong> (id <span id="delete-recipe-id-target">-</span>) permanently? The definition cannot be recovered.</p>';
echo '<form method="post" action="' . admincfg_escape($commerceUrl('recipes')) . '" id="form-delete-recipe">';
echo csrf_field();
echo '<input type="hidden" name="commerce_action" value="delete_recipe">';
echo '<input type="hidden" name="commerce_complete" value="1">';
echo '<input type="hidden" name="recipe_id" id="form-delete-recipe-id" value="">';
echo '<input type="hidden" name="confirm" id="form-delete-recipe-confirm" value="0">';
echo '<div class="commerce-modal-btn-row d-flex justify-content-end gap-2"><button type="button" class="btn btn-sm btn-outline-secondary" data-recipe-action="close-modal">Keep the recipe</button>';
echo '<button type="submit" class="btn btn-sm btn-danger" id="btn-confirm-delete-recipe">Delete permanently</button></div>';
echo '</form>';
echo '</div></div></div>';

echo '<div class="commerce-modal" id="modal-recipe-bulk-delete" role="dialog" aria-modal="true" aria-labelledby="modal-recipe-bulk-delete-title">';
echo '<div class="commerce-modal-dialog">';
echo '<div class="commerce-modal-header"><h5 id="modal-recipe-bulk-delete-title">Delete selected recipes</h5><button type="button" class="close" data-close-modal="modal-recipe-bulk-delete" aria-label="Close the dialog"><span aria-hidden="true">&times;</span></button></div>';
echo '<div class="commerce-modal-body">';
echo '<p>Delete <strong id="bulk-delete-count-target">0</strong> selected recipes permanently? Their definitions cannot be recovered.</p>';
echo '<form method="post" action="' . admincfg_escape($commerceUrl('recipes')) . '" id="form-bulk-delete-recipes">';
echo csrf_field();
echo '<input type="hidden" name="commerce_action" value="bulk_delete_recipes">';
echo '<input type="hidden" name="commerce_complete" value="1">';
echo '<input type="hidden" name="recipe_ids" id="form-bulk-delete-ids" value="[]">';
echo '<input type="hidden" name="confirm" id="form-bulk-delete-confirm" value="0">';
echo '<div class="commerce-modal-btn-row d-flex justify-content-end gap-2"><button type="button" class="btn btn-sm btn-outline-secondary" data-recipe-action="close-modal">Keep them</button>';
echo '<button type="submit" class="btn btn-sm btn-danger" id="btn-confirm-bulk-delete">Delete selected recipes</button></div>';
echo '</form>';
echo '</div></div></div>';

echo '<form method="post" action="' . admincfg_escape($commerceUrl('recipes')) . '" id="form-toggle-recipe" class="d-none">';
echo csrf_field();
echo '<input type="hidden" name="commerce_action" value="toggle_recipe">';
echo '<input type="hidden" name="commerce_complete" value="1">';
echo '<input type="hidden" name="recipe_id" id="form-toggle-recipe-id" value="">';
echo '<input type="hidden" name="enabled" id="form-toggle-recipe-enable" value="0">';
echo '</form>';

echo '<form method="post" action="' . admincfg_escape($commerceUrl('recipes')) . '" id="form-duplicate-recipe" class="d-none">';
echo csrf_field();
echo '<input type="hidden" name="commerce_action" value="duplicate_recipe">';
echo '<input type="hidden" name="commerce_complete" value="1">';
echo '<input type="hidden" name="recipe_id" id="form-duplicate-recipe-id" value="">';
echo '</form>';

// The Season 6 template importer
echo '<div class="commerce-modal" id="modal-import-recipes" role="dialog" aria-modal="true" aria-labelledby="modal-import-recipes-title">';
echo '<div class="commerce-modal-dialog commerce-modal-lg">';
echo '<div class="commerce-modal-header"><h5 id="modal-import-recipes-title">Import the Season 6 recipe templates</h5><button type="button" class="close" data-close-modal="modal-import-recipes" aria-label="Close the dialog"><span aria-hidden="true">&times;</span></button></div>';
echo '<div class="commerce-modal-body">';
echo '<div class="commerce-recipe-filters mb-3">';
echo '<button type="button" class="btn btn-sm btn-outline-secondary tpl-cat-btn is-active" data-tpl-category="">All categories (' . count($recipeTemplates) . ')</button>';
foreach ($recipeCategories as $recipeCategoryKey => $recipeCategoryTitle) {
    echo '<button type="button" class="btn btn-sm btn-outline-secondary tpl-cat-btn" data-tpl-category="' . admincfg_escape((string)$recipeCategoryKey) . '">' . admincfg_escape((string)$recipeCategoryTitle) . '</button>';
}
echo '<button type="button" class="btn btn-sm btn-outline-secondary" id="btn-tpl-select-compatible">Select every compatible template</button>';
echo '<button type="button" class="btn btn-sm btn-outline-secondary" id="btn-tpl-deselect-all">Deselect all</button>';
echo '</div>';
echo '<div class="row g-2" id="template-grid">';
foreach ($recipeTemplates as $recipeTemplate) {
    if (!is_array($recipeTemplate)) continue;
    $recipeTemplateCode = (string)($recipeTemplate['code'] ?? '');
    $recipeTemplateTitle = (string)($recipeTemplate['title'] ?? $recipeTemplateCode);
    $recipeTemplateCategory = (string)($recipeTemplate['category'] ?? '');
    $recipeTemplateValid = !empty($recipeTemplate['is_valid']);
    $recipeTemplateMissing = (array)($recipeTemplate['missing_items'] ?? []);
    echo '<div class="col-12 col-md-6"><div class="commerce-template-card' . ($recipeTemplateValid ? '' : ' is-incompatible') . '" data-tpl-category="' . admincfg_escape($recipeTemplateCategory) . '" data-valid="' . ($recipeTemplateValid ? '1' : '0') . '">';
    echo '<label class="form-check"><input type="checkbox" class="tpl-checkbox" value="' . admincfg_escape($recipeTemplateCode) . '"' . ($recipeTemplateValid ? '' : ' disabled') . '> <strong>' . admincfg_escape($recipeTemplateTitle) . '</strong></label>';
    echo '<p class="commerce-recipe-help">' . admincfg_escape($recipeTemplateCode) . '</p>';
    if (!$recipeTemplateValid && $recipeTemplateMissing !== []) {
        echo '<p class="commerce-recipe-help">Missing: ' . admincfg_escape(implode(', ', array_map('strval', $recipeTemplateMissing))) . '</p>';
    }
    echo '</div></div>';
}
echo '</div>';
echo '<form method="post" action="' . admincfg_escape($commerceUrl('recipes')) . '" id="form-import-recipe-templates">';
echo csrf_field();
echo '<input type="hidden" name="commerce_action" value="import_default_recipes">';
echo '<input type="hidden" name="commerce_complete" value="1">';
echo '<input type="hidden" name="template_codes" id="form-import-template-codes" value="">';
echo '<div class="commerce-modal-btn-row d-flex justify-content-end gap-2"><span id="tpl-selected-badge" class="commerce-recipe-rate-badge">0 selected</span>';
echo '<button type="submit" class="btn btn-sm btn-primary" id="btn-submit-import-templates">Import the selected recipes (<span id="import-btn-count">0</span>)</button></div>';
echo '</form>';
echo '</div></div></div>';

// The item picker the editor opens when a component needs a catalogue item
echo '<div class="commerce-modal" id="modal-recipe-item-picker" role="dialog" aria-modal="true" aria-labelledby="modal-recipe-item-picker-title">';
echo '<div class="commerce-modal-dialog commerce-modal-lg">';
echo '<div class="commerce-modal-header"><h5 id="modal-recipe-item-picker-title">Pick a catalogue item</h5><button type="button" class="close" data-close-modal="modal-recipe-item-picker" aria-label="Close the dialog"><span aria-hidden="true">&times;</span></button></div>';
echo '<div class="commerce-modal-body">';
echo '<p class="commerce-recipe-help">Choosing an item for <strong id="recipe-picker-target-title">this component</strong>.</p>';
echo '<div class="commerce-recipe-search-wrap mb-2">';
echo '<input type="search" id="recipe-picker-search" class="form-control" aria-label="Search the catalogue items" placeholder="Search the catalogue items">';
echo '<select id="recipe-picker-category" class="form-select" aria-label="Filter the catalogue items by category"><option value="-1">All categories</option>';
foreach ($recipeCategories as $recipeCategoryKey => $recipeCategoryTitle) {
    echo '<option value="' . (int)$recipeCategoryKey . '">' . admincfg_escape((string)$recipeCategoryTitle) . '</option>';
}
echo '</select>';
echo '<button type="button" class="btn btn-sm btn-outline-secondary" id="recipe-picker-filter-btn">Filter items</button>';
echo '</div>';
echo '<p class="commerce-recipe-help" id="recipe-picker-count">Showing 0 of 0 matching item(s)</p>';
echo '<div class="row g-2" id="recipe-picker-grid"></div>';
echo '</div></div></div>';

echo '</div>';
echo '</section>';
