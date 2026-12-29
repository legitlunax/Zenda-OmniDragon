<?php
/** Sole guarded OmniDragon Editor entry. No WebEngine player route adapters. */
require_once __DIR__.'/actions.php';
require_once __DIR__.'/omnidragon-editor.php';

function admin_players_entry($common): void
{
    // Historical view names never select a second renderer or mutation handler.
    if (!\WebEngine\Backend\Security\AdminPolicy::isOwner((array)config('admins',true),(string)($_SESSION['username']??''))) {
        http_response_code(403);message('error','Owner access required for the OmniDragon Editor.');return;
    }
    if (!in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true)) {
        http_response_code(405);message('error','Use the guarded OmniDragon Editor API; legacy player form submissions are not accepted.');return;
    }
    $view=$_GET['view']??'accounts';
    if (!is_string($view)) { http_response_code(400);message('error','Invalid OmniDragon Editor view.');return; }
    if (in_array($view,['legacy','ban','ipblocks','balances','services'],true)) {
        http_response_code(410);message('error','The old player tool has been removed. Open the OmniDragon Editor without a legacy view.');return;
    }
    if (!in_array($view, ['account', 'accounts', 'character', 'characters', 'warehouse', 'inventory', 'ip', 'online', 'bans'], true)) {
        http_response_code(400);message('error','Unknown OmniDragon Editor view.');return;
    }
    admin_omnidragon_editor_render($common, 'account', $view);
}
