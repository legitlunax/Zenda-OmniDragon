<?php
/**
 * Shared renderer for the Commerce Core feature tabs.
 *
 * The VIP Store, Community Rewards, Lottery and Gift codes differ in content but
 * share one layout, one sub-navigation and one set of table helpers. The payload
 * was already resolved by Admin\Workspace through the matching feature workspace;
 * this file only renders it and never touches the database.
 */
use WebEngine\Backend\Commerce\Admin\Workspace;

if (!defined('access') || access !== 'admincp') return;
if (!isset($featureView) || !is_array($featureView)) return;

$featureTitle = (string)(Workspace::TABS[$commerceTab] ?? ucfirst((string)$commerceTab));
$featureIntro = [
    'store' => 'The store players buy from. Prices, coin wallets and payment methods are read through the Commerce Core gateway, so this tab and the player store can never disagree.',
    'rewards' => 'Community earning: votes, points and redemptions. The points currency is reported with its wallet reference and its Commerce Core code so a binding is easy to find.',
    'lottery' => 'Lotteries, draws and prize claims. Every entry, draw and claim is one audited transaction owned by the lottery service.',
    'gifts' => 'Gift codes and their redemptions. Reward currencies come from the Commerce Core currency registry.',
][$commerceTab] ?? '';

echo '<section class="commerce-feature" data-commerce-feature="' . admincfg_escape((string)$commerceTab) . '">';
echo '<header class="server-mode-heading"><div><span class="server-mode-eyebrow">COMMERCE FEATURE</span><h2>' . admincfg_escape($featureTitle) . '</h2>';
if ($featureIntro !== '') echo '<p>' . admincfg_escape($featureIntro) . '</p>';
echo '</div></header>';

echo '<nav class="commerce-tabs nav nav-pills flex-wrap mb-3" aria-label="' . admincfg_escape($featureTitle) . ' sections">';
foreach ($featureTabs as $key => $label) {
    echo '<a class="nav-link' . ($key === $featureTab ? ' active' : '') . '" href="' . admincfg_escape($featureUrl((string)$key)) . '"'
        . ($key === $featureTab ? ' aria-current="page"' : '') . '>' . admincfg_escape((string)$label) . '</a>';
}
echo '</nav>';

if (isset($featureView['unavailable']) && is_string($featureView['unavailable'])) {
    echo '<div class="server-mode-notice mb-3"><i class="fas fa-circle-info" aria-hidden="true"></i><p>'
        . admincfg_escape($featureView['unavailable']) . '</p></div>';
}
// Render a definition list of label/value pairs.
$featureFacts = static function (array $facts): void {
    if (!$facts) return;
    echo '<div class="commerce-status-card"><dl class="mb-0">';
    foreach ($facts as $label => $value) {
        if ($value === null || $value === '' || $value === []) continue;
        $shown = is_array($value) ? count($value) . ' configured' : (string)$value;
        echo '<div class="commerce-kicker"><dt>' . admincfg_escape((string)$label) . '</dt><dd class="mb-0">'
            . admincfg_escape($shown) . '</dd></div>';
    }
    echo '</dl></div>';
};

// Render one table; $columns maps a column key to its heading.
$featureTable = static function (array $rows, array $columns, string $empty = 'Nothing to show yet.'): void {
    if (!$rows) {
        echo '<p class="text-muted mb-0">' . admincfg_escape($empty) . '</p>';
        return;
    }
    echo '<div class="table-responsive"><table class="table table-dark table-striped align-middle"><thead><tr>';
    foreach ($columns as $heading) echo '<th>' . admincfg_escape((string)$heading) . '</th>';
    echo '</tr></thead><tbody>';
    foreach (array_slice($rows, 0, 250) as $row) {
        echo '<tr>';
        foreach (array_keys($columns) as $key) {
            $value = is_array($row) ? ($row[$key] ?? '') : '';
            if (is_bool($value)) $value = $value ? 'Yes' : 'No';
            elseif (is_array($value)) $value = implode(', ', array_map('strval', array_slice($value, 0, 6)));
            elseif ($value === null) $value = '';
            echo '<td>' . admincfg_escape((string)$value) . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div>';
};

// Open a form that posts back into this Commerce Core request.
$featureForm = static function (string $action, string $label = 'Save', bool $danger = false) use ($featurePost, $featureActionKey): void {
    echo '<form method="post" action="' . admincfg_escape($featurePost($action)) . '" class="mb-3">'
        . csrf_field()
        // The commerce mutation guard asks for this marker: it proves the form
        // was rendered in full before it was submitted.
        . '<input type="hidden" name="commerce_complete" value="1">'
        . '<input type="hidden" name="' . admincfg_escape($featureActionKey) . '" value="' . admincfg_escape($action) . '">';
    if ($danger) echo '<input type="hidden" name="admin_confirm" value="1">';
    echo '<button class="btn ' . ($danger ? 'btn-danger' : 'btn-primary') . '" type="submit">'
        . admincfg_escape($label) . '</button></form>';
};

$featureViewFile = __DIR__ . '/feature/' . preg_replace('/[^a-z_]/', '', (string)$commerceTab) . '.php';
if (!is_file($featureViewFile)) {
    // A section that fronts an existing editor renders the shared launcher.
    $featureViewFile = __DIR__ . '/feature/launcher.php';
}
require $featureViewFile;

echo '</section>';