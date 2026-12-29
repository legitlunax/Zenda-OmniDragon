<?php
/** Query-free Control Center navigation. Stable legacy tab IDs remain supported. */
if(!defined('access') || access !== 'admincp') { http_response_code(404); exit; }

function admin_backend_api_navigation(): array
{
    return [
        'omniversal'=>['Omniversal SDK','Data & mappings','sitemap'],
        'server-mode'=>['Omniversal SDK','Compatibility mappings','server'],
        'compatibility'=>['Omniversal SDK','Database diagnostics','shield-alt'],
        'database'=>['Omniversal SDK','Connections','database'],
        'overview'=>['OmniDragon Control Center','Architecture & status','dragon'],
        'api'=>['OmniDragon API','API policy','network-wired'],
        'modules'=>['OmniDragon Family','Member availability','cubes'],
    ];
}

function admin_backend_api_omniversal(string $base): void
{
    $e='admincfg_escape';
    echo '<section class="admin-backend-card omni-mission"><span class="admin-backend-kicker">OmniDragon Control Center / Omniversal SDK</span><h2>Four responsibilities. One architecture.</h2><p>The Omniversal SDK understands data, databases, schemas, mappings and capabilities. OmniDragon Control Center replaces AdminCP; OmniDragon API is the target boundary for all APIs; OmniDragon Family is the target model for all modules as family members. These replacements are incremental and not yet complete.</p></section><div class="omni-columns">';
    foreach([
        ['Compatibility mappings','server-mode','Review universal drafts, server profiles, table and column mappings before activation.'],
        ['OmniDragon Control Center','overview','Administration, SDK composition and current migration evidence. Replaces the AdminCP interface while legacy routes remain compatible.'],
        ['Database diagnostics','compatibility','Explicit owner-authorized inspection. Merely opening this workspace does not run diagnostics.'],
        ['OmniDragon API','api','The unified API boundary replacing separate APIs incrementally. Existing policies and channel-specific authorization remain mandatory.'],
        ['OmniDragon Family','modules','All modules become family members as they migrate. Current registry evidence covers backend members only, not every legacy website feature.'],
    ] as [$title,$tab,$description]) {
        echo '<section class="admin-backend-card"><h3>'.$e($title).'</h3><p>'.$e($description).'</p><a class="btn btn-sm btn-outline-info" href="'.$e($base.'&tab='.$tab).'">Open '.$e($title).'</a></section>';
    }
    $commerceActive = true;
    try {
        if (function_exists('backend') && method_exists(backend(), 'omniversalSdk')) {
            $commerceSettings = backend()->omniversalSdk()->itemCommerce()->settings();
            $commerceActive = !empty($commerceSettings['enabled']);
        }
    } catch (\Throwable $ignored) {
        $commerceActive = false;
    }
    $commerceBadge = $commerceActive
        ? '<span class="admin-backend-badge is-ok">Active</span>'
        : '<span class="admin-backend-badge is-warn">Disabled draft</span>';
    echo '</div><section class="admin-backend-card"><div class="admin-backend-card-header"><h3>Commerce family migration '.$commerceBadge.'</h3><p>The administration workspace is integrated; domain-service and persistence migration is incremental, not complete. Commerce is a domain, not the name of the central architecture.</p></div><p>Catalogs, currencies, recipes, transactions, delivery recovery and feature editors retain the existing owner, CSRF, offline-account and transaction checks.</p>';
    if(function_exists('admincp_base')&&(!function_exists('admincp_allowed')||admincp_allowed('backend_commerce'))) {
        echo '<div class="btn-group flex-wrap mb-3" role="group" aria-label="Commerce family operations">';
        echo '<a class="btn btn-primary" href="'.$e(admincp_base('backend_commerce')).'"><i class="fas fa-sliders-h mr-1" aria-hidden="true"></i> Open Commerce operations</a>';
        echo '<a class="btn btn-outline-info" href="'.$e(admincp_base('backend_commerce&member=webshop')).'"><i class="fas fa-store mr-1" aria-hidden="true"></i> Webshop</a>';
        echo '<a class="btn btn-outline-info" href="'.$e(admincp_base('backend_commerce&member=playermarket')).'"><i class="fas fa-exchange-alt mr-1" aria-hidden="true"></i> Player Market</a>';
        echo '<a class="btn btn-outline-info" href="'.$e(admincp_base('backend_commerce&member=workshop')).'"><i class="fas fa-hammer mr-1" aria-hidden="true"></i> Workshop</a>';
        echo '</div>';
    }
    echo '<ol class="omni-boundaries"><li><strong>Control Center:</strong> replace the administration interface while preserving legacy routes and elevation.</li><li><strong>Omniversal SDK:</strong> migrate data and mapping ownership with typed operations and isolated tests.</li><li><strong>OmniDragon API:</strong> unify commands and API entry points without dropping channel-specific guards.</li><li><strong>OmniDragon Family:</strong> migrate module contracts while retaining dependencies and required members. Registered backend members are always active.</li><li><strong>Persistence closure:</strong> migrate remaining SQL, task bodies and callbacks before claiming exclusive control.</li></ol></section>';
}
