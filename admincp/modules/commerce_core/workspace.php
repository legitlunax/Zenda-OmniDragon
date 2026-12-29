<?php
if (!defined('access') || access !== 'admincp' || !isset($commerceActor)) return;
use WebEngine\Backend\Commerce\Admin\Workspace;
use WebEngine\Backend\Database\Universal\Commerce\Presets;
use WebEngine\Backend\Commerce\Config\Settings;

$commerceValues = $commerceData['settings'] ?? Settings::defaults();
$commerceImages = \WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver::deploymentDefault();
echo \WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver::scriptTag();
$commercePreset = Presets::defaults($commerceValues['profile'] ?? 'kayito97k');
$commerceMappings = is_array($commerceValues['mappings'] ?? null) && $commerceValues['mappings']
    ? array_replace_recursive($commercePreset['mappings'], $commerceValues['mappings'])
    : $commercePreset['mappings'];
$commerceSerial = is_array($commerceValues['serial'] ?? null) && $commerceValues['serial']
    ? array_replace($commercePreset['serial'], $commerceValues['serial'])
    : $commercePreset['serial'];

$commerceMigrations = $commerceData['migrations'] ?? [];
$commerceMigrated = !empty($commerceMigrations);
foreach ($commerceMigrations as $mRow) {
    if (($mRow['status'] ?? '') !== 'APPLIED') {
        $commerceMigrated = false;
        break;
    }
}

$commerceValidation = $commerceNotice['validation'] ?? ($commerceData['validation'] ?? null);
$commerceSerialReview = $commerceNotice['serial_review'] ?? ($commerceData['serial_review'] ?? null);
$commerceSavedValues = $commerceData['persisted_settings'] ?? $commerceValues;
if (!empty($commerceSavedValues['allow_unreviewed_serial_allocator'])) {
    echo '<div class="alert alert-danger" role="alert"><strong>Unsafe serial concurrency override enabled.</strong> This permits unreviewed item serial allocation only for a readable procedure with an unknown fingerprint; this does not verify concurrency safety or guarantee uniqueness. Missing procedures, known contract mismatches, and other write checks still block allocation. A changed procedure with an unknown fingerprint remains covered by this override. Disable the checkbox in Format verification &amp; subsystem switches and save to restore the reviewed-contract requirement for subsequent allocations.</div>';
}
$commerceSettingsSource = ($commerceData['settings_source'] ?? 'saved') === 'preview' ? 'preview' : 'saved';
$commerceIsPreview = $commerceSettingsSource === 'preview';
$commerceDiagnostics = $commerceNotice['diagnostics'] ?? ($commerceValidation['diagnostics'] ?? null);
$commerceBase = admincp_base('backend_commerce');
$commerceUrl = static function (string $tab) use ($commerceBase, $commerceMember): string {
    return $commerceBase . '&member=' . rawurlencode($commerceMember) . '&tab=' . rawurlencode($tab);
};
$commerceJson = static function ($value): string {
    return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
};
$commerceStart = static function (string $action, string $tab, bool $upload = false, string $formId = '') use ($commerceUrl): void {
    echo '<form method="post" action="' . admincfg_escape($commerceUrl($tab)) . '"' . ($upload ? ' enctype="multipart/form-data"' : '') . ($formId !== '' ? ' id="' . admincfg_escape($formId) . '"' : '') . '>'
        . csrf_field()
        . '<input type="hidden" name="commerce_action" value="' . admincfg_escape($action) . '">'
        . '<input type="hidden" name="commerce_complete" value="1">';
};
$commerceTextarea = static function (string $name, string $label, $value, string $description = '', int $rows = 8) use ($commerceJson): void {
    echo admincfg_field(
        $name,
        $label,
        $description,
        '<textarea class="form-control" name="' . admincfg_escape($name) . '" id="' . admincfg_escape($name) . '" rows="' . $rows . '" spellcheck="false" maxlength="524288">'
        . admincfg_escape(is_string($value) ? $value : $commerceJson($value))
        . '</textarea>'
    );
};
$commerceTable = static function (array $rows, array $columns, string $emptyText = 'No records are available.', ?int $limit = 100): void {
    if (!$rows) {
        echo '<p class="text-muted mb-0">' . admincfg_escape($emptyText) . '</p>';
        return;
    }
    $displayRows = ($limit !== null && $limit > 0) ? array_slice($rows, 0, $limit) : $rows;
    echo '<div class="table-responsive commerce-table-scroll"><table class="table table-hover mb-0"><thead><tr>';
    foreach ($columns as $label) {
        echo '<th>' . admincfg_escape($label) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ($displayRows as $row) {
        echo '<tr>';
        foreach ($columns as $key => $label) {
            $cell = $row[$key] ?? '';
            if (is_bool($cell)) {
                $cell = $cell ? 'Yes' : 'No';
            }
            echo '<td>' . admincfg_escape((string)$cell) . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div>';
};

foreach (['admin-server-mode.css', 'admin-commerce-core.css'] as $commerceStylesheet) {
    $cssPath = dirname(__DIR__, 2) . '/css/components/' . $commerceStylesheet;
    if (defined('__BASE_URL__') && is_file($cssPath)) {
        echo '<link rel="stylesheet" href="' . admincfg_escape(__BASE_URL__ . 'admincp/css/components/' . $commerceStylesheet . '?v=' . filemtime($cssPath)) . '">';
    }
}

$profileLabels = Presets::profiles();
$activeProfileLabel = $profileLabels[$commerceSavedValues['profile']] ?? $commerceSavedValues['profile'];
$coreModeLabel = !empty($commerceSavedValues['enabled']) ? 'Mutation switch enabled' : 'Disabled draft';

$commerceAvailableDatabases = [];
if (!empty($commerceData['databases']) && is_array($commerceData['databases'])) {
    $commerceAvailableDatabases = array_values(array_filter($commerceData['databases'], static function ($db): bool {
        return is_string($db) && trim($db) !== '' && !in_array($db, ['MuOnline(MuDevsS21)', 'SPK'], true);
    }));
}
if (empty($commerceAvailableDatabases)) {
    $configuredDb = (string)($commerceValues['game_database'] ?? 'MuOnline');
    $commerceAvailableDatabases = [$configuredDb];
}
$currentDb = (string)($commerceValues['game_database'] ?? 'MuOnline');

echo '<section class="commerce-core-admin server-mode-workspace">';
echo '<header class="server-mode-heading">';
echo '<div><span class="server-mode-eyebrow">OMNIDRAGON CONTROL CENTER / COMMERCE</span><h2>'.admincfg_escape(Workspace::FAMILY[$commerceMember]['title']).'</h2>';
echo '<p><a href="'.admincfg_escape(admincp_base('backend&tab=omniversal')).'">Omniversal SDK &amp; compatibility</a> &middot; <a href="'.admincfg_escape(admincp_base('backend&tab=overview')).'">OmniDragon control center</a></p>';
echo '<p>'.admincfg_escape(Workspace::FAMILY[$commerceMember]['description']).' Configuration readiness and live operational verification remain separate.</p></div>';
echo '<div class="server-mode-active"><span>Saved adapter / mode</span><strong>' . admincfg_escape($activeProfileLabel) . '</strong>';
echo '<small>' . admincfg_escape($commerceMigrated ? 'Core schema applied' : 'Core schema needs review') . ' &middot; ' . admincfg_escape($coreModeLabel) . '</small></div>';
echo '</header>';

echo '<nav class="commerce-tabs nav nav-pills flex-wrap mb-3" aria-label="'.admincfg_escape(Workspace::FAMILY[$commerceMember]['title']).' sections">';
foreach (Workspace::memberTabs($commerceMember) as $tab) {
    echo '<a class="nav-link' . ($tab === $commerceTab ? ' active' : '') . '" href="' . admincfg_escape($commerceUrl($tab)) . '"' . ($tab === $commerceTab ? ' aria-current="page"' : '') . '>' . admincfg_escape(Workspace::TABS[$tab]) . '</a>';
}
echo '</nav>';

if ($commerceError !== null) {
    message('error', admincfg_escape($commerceError));
}
if (isset($commerceNotice['message'])) {
    $commerceNoticeType = $commerceIsPreview || isset($commerceNotice['diagnostics']) ? 'info' : 'success';
    if (isset($commerceNotice['validation']) && empty($commerceNotice['validation']['compatible'])) $commerceNoticeType = 'warning';
    if (!empty($commerceNotice['easy_setup']['preview'])) $commerceNoticeType = 'info';
    if (!empty($commerceNotice['easy_setup']['remaining'])) $commerceNoticeType = 'warning';
    message($commerceNoticeType, admincfg_escape($commerceNotice['message']));
}

if (!$commerceMigrated) {
    echo '<div class="server-mode-notice mb-3"><i class="fas fa-database" aria-hidden="true"></i><p><strong>Commerce Core schema is not verified.</strong> Review the isolated Core migrations in <a href="' . admincfg_escape(admincp_base('backend&tab=server-mode')) . '">Omniversal SDK &rarr; Compatibility mappings</a> before importing catalogs, saving recipes, or running transactions.</p></div>';
}


require __DIR__.'/bulk.php';

if ($commerceTab === 'profiles') {
    require __DIR__.'/profiles.php';
}

elseif ($commerceTab === 'recipes') {
    // The Workshop member owns the recipes section: the builder, the list of
    // definitions and the JSON the server stores.
    require __DIR__ . '/recipes.php';
}

elseif ($commerceTab === 'currencies') {
    // The currency mappings are a Commerce Core section: the balances the
    // Webshop, the Workshop and the Player Market all read.
    require __DIR__ . '/currencies.php';
}

elseif ($commerceTab === 'catalog') {
    // The global item catalog: the imported versions and the media budget.
    // The products and packages that sell those items live in the products
    // section.
    require __DIR__ . '/catalog.php';
}

elseif ($commerceTab === 'transactions') {
    // The transaction ledger and the compensation an operator may order.
    require __DIR__ . '/transactions.php';
}

elseif ($commerceTab === 'queue') {
    // The transactional outbox: the deliveries that are still owed.
    require __DIR__ . '/queue.php';
}

elseif ($commerceTab === 'market') {
    // The player item marketplace and the escrowed listings it holds.
    require __DIR__ . '/market.php';
}

elseif ($commerceTab === 'webshop') {
    // The Webshop store is a Commerce Core section; this view renders what the
    // workspace already resolved.
    require __DIR__ . '/webshop.php';
} elseif ($commerceTab === 'battlepass') {
    require __DIR__ . '/battlepass.php';
} elseif (isset(\WebEngine\Backend\Commerce\Admin\Workspace::FEATURES[$commerceTab])) {
    // The VIP Store, Community Rewards, Lottery and Gift codes are Commerce Core
    // sections too. Each renders the payload its own workspace resolved, so the
    // sub-tab stays a plain link and every form posts back into this request.
    $featureView = (array)($commerceData['feature'] ?? []);
    $featureTab = (string)($commerceData['feature_tab'] ?? '');
    $featureTabs = (array)($commerceData['feature_tabs'] ?? []);
    $featureTabKey = (string)($commerceData['feature_tab_key'] ?? ($commerceTab . '_tab'));
    $featureActionKey = (string)($commerceData['feature_action_key'] ?? '');
    $featureUrl = static function (string $subTab) use ($commerceUrl, $commerceTab, $featureTabKey): string {
        return $commerceUrl($commerceTab) . '&' . $featureTabKey . '=' . rawurlencode($subTab);
    };
    $featurePost = static function (string $action) use ($commerceUrl, $commerceTab, $featureActionKey, $featureTabKey, $featureTab): string {
        return $commerceUrl($commerceTab) . '&' . $featureTabKey . '=' . rawurlencode($featureTab);
    };
    require __DIR__ . '/feature.php';
}

echo '</section>';
