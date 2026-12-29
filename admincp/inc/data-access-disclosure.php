<?php
/** Presentation only: no SDK resolution, source scan, SQL or permission grants. */
function admincp_data_access_selection(string $module, array $query, array $files, callable $allowed): array
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/D', $module) || !$allowed($module)) return [];
    $paths = ['admincp/modules/'.$module.'.php'];
    $config = $query['config'] ?? null;
    if (in_array($module, ['modules_manager', 'accountservices'], true) && is_string($config) && preg_match('/^[a-zA-Z0-9_]+$/D', $config)) {
        $aliases = ['newrankings' => 'rankings', 'news' => 'newssettings', 'email' => 'emaildelivery'];
        $target = $aliases[$config] ?? $config;
        if ($allowed($target)) {
            if (in_array($config, ['vipshop', 'news', 'email'], true)) $paths[] = 'admincp/modules/'.$target.'.php';
            else $paths[] = 'admincp/modules/mconfig/'.$target.'.php';
        }
    }
    return array_values(array_filter(array_unique($paths), static function (string $path) use ($files): bool { return isset($files[$path]); }));
}

function admincp_data_access_render(string $module, array $query, array $inventory, callable $allowed): string
{
    $files = $inventory['files'] ?? [];
    if (!$allowed($module)) return '';
    $paths = admincp_data_access_selection($module, $query, $files, $allowed);
    $escape = static function ($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
    $categories = [];
    foreach ($paths as $path) $categories = array_merge($categories, $files[$path]['categories']);
    $categories = array_values(array_unique($categories));
    $known = array_values(array_diff($categories, ['NoSDK detected']));
    $status = count($known) > 1 ? 'Mixed / Review' : ($known[0] ?? 'Review required');
    $definitions = [
        'Omniversal SDK' => 'An explicit typed SDK entry point appears here. This does not prove exclusive SDK persistence or host independence.',
        'LegacySDK' => 'An inherited class API is constructed here. LegacySDK is a display label, not a separate installed product; a legacy API may already delegate to Omniversal.',
        'DirectSQL' => 'A database execution call or SQL-shaped literal appears here. Receiver, database role, transaction ownership and actual execution require review.',
        'Direct' => 'Configuration or filesystem APIs are called outside an explicitly identified SDK gateway. Permission checks also read configuration; this label alone does not imply a persistence bypass.',
        'Direct service' => 'The page calls host backend composition. The downstream service may use SDK, legacy or SQL paths; this lexical inventory cannot certify its implementation.',
        'Hardcoded' => 'Explicit illustrative/static values are used, not live measurements. Ordinary UI labels and defaults alone are not classified as hardcoded data access.',
        'NoSDK detected' => 'No recognized data-access signal was found in this file. This is NOT a claim of no SDK, no SQL, or no downstream dependencies.',
    ];
    $summary = !$paths ? 'Unknown · Review required' : ($known ? implode(' / ', $known) : 'NoSDK detected · Review required');
    $html = '<details class="admin-data-access"><summary><span class="ada-mark" aria-hidden="true">i</span><span class="ada-summary"><strong>This page uses: '.$escape($summary).'</strong><span>Implementation details · '.$escape($module).'</span></span><span class="ada-badge">'.$escape($status).'</span><span class="ada-expand">Details</span></summary><div class="ada-body">';
    $html .= '<p class="ada-intro">'.($status === 'Mixed / Review' ? '<strong>Mixed / Review:</strong> multiple implementation signals coexist. An SDK-backed operation does not migrate the whole page; host configuration, legacy adapters or direct services can remain active. ' : '').'This is a source inventory, not a runtime trace, security verdict or deployment-readiness certificate.</p>';
    if (!$paths) $html .= '<p>No inventory entry exists for this route. Review required; no implementation classification is assumed.</p>';
    foreach ($paths as $path) {
        $record = $files[$path];
        $html .= '<section class="ada-file"><h2>'.$escape(basename($path, '.php')).'</h2><code>'.$escape($path).'</code><div class="ada-tags">';
        foreach ($record['categories'] as $category) $html .= '<span class="ada-badge">'.$escape($category).'</span>';
        $html .= '</div><ul class="ada-explanations">';
        foreach ($record['categories'] as $category) $html .= '<li><strong>'.$escape($category).':</strong> '.$escape($definitions[$category] ?? 'Unrecognized category; review required.').'</li>';
        $html .= '</ul>';
        if ($record['evidence']) {
            $html .= '<details class="ada-evidence"><summary>Source evidence ('.count($record['evidence']).' signals)</summary><ul>';
            foreach ($record['evidence'] as $item) $html .= '<li><span>Line '.$escape($item['line']).'</span> '.$escape($item['reason']).'</li>';
            $html .= '</ul></details>';
        }
        if ($record['related']) {
            $html .= '<p class="ada-related"><strong>Literal include candidates (not execution proof):</strong></p><ul>';
            foreach ($record['related'] as $related) {
                // Do not disclose another route's internals through a wrapper.
                if (strpos($related, 'admincp/modules/') === 0 && !$allowed(basename($related, '.php'))) continue;
                $html .= '<li><code>'.$escape($related).'</code> — '.$escape(implode(' / ', $files[$related]['categories'] ?? ['Review required'])).'</li>';
            }
            $html .= '</ul>';
        }
        $html .= '<p class="ada-hash">Snapshot SHA-256 <code>'.$escape($record['sha256']).'</code></p></section>';
    }
    $html .= '<div class="ada-note"><strong>Scope &amp; freshness</strong><p>Only the inventoried controller/configuration files and literal include candidates are classified. Dynamic includes, selected tabs, plugins, method receivers and transitive service internals require review. Shared authentication, permissions, CSRF, audit and rendering remain OmniDragon responsibilities, not SDK capabilities. Source changes require an offline inventory rebuild; hashes identify the inspected snapshot and are not checked against live source here. No services or databases are contacted by this panel.</p></div></div></details>';
    return $html;
}