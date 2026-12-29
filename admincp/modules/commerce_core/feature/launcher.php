<?php
/**
 * Launcher for a feature whose editor lives in its own AdminCP module.
 *
 * Commerce Core is the front door; the editor stays the single implementation.
 */
if (!defined('access') || access !== 'admincp') return;

$module = (string)($featureView['module'] ?? '');
$label = (string)($featureView['label'] ?? 'feature editor');
$blurb = (string)($featureView['blurb'] ?? '');
$status = (array)($featureView['status'] ?? []);

if ($module === '') {
    echo '<div class="server-mode-notice mb-0"><i class="fas fa-circle-info" aria-hidden="true"></i>'
        . '<p>This section has no editor attached.</p></div>';
    return;
}

$editorUrl = admincp_base('modules_manager&config=' . $module);
echo '<div class="commerce-status-card mb-3">';
echo '<span class="commerce-kicker">Editor</span>';
echo '<strong>' . admincfg_escape($label) . '</strong>';
if ($blurb !== '') echo '<p class="mb-0">' . admincfg_escape($blurb) . '</p>';

$state = [];
if (array_key_exists('active', $status)) {
    $state[] = $status['active'] === null ? 'Status unknown' : ($status['active'] ? 'Active' : 'Disabled');
}
if (array_key_exists('installed', $status) && $status['installed'] === false) $state[] = 'Not installed on this database';
if (array_key_exists('enabled', $status) && $status['enabled'] === false) $state[] = 'Currently disabled';
if (empty($status['available']) && isset($status['detail'])) $state[] = (string)$status['detail'];
echo '<p class="mb-0"><small>' . admincfg_escape(implode(' &middot; ', $state)) . '</small></p>';
echo '</div>';

echo '<p><a class="btn btn-primary" href="' . admincfg_escape($editorUrl) . '">'
    . '<i class="fas fa-arrow-right" aria-hidden="true"></i> Open ' . admincfg_escape($label) . '</a></p>';
echo '<p class="text-muted">The editor keeps its own validation, assets and history. Commerce Core links to it rather than keeping a second copy.</p>';