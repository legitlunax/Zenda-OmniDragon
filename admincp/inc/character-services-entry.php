<?php
/** Character-service configuration only. Never loads or renders a player editor. */
if (!defined('access') || access !== 'admincp') exit;
require_once __DIR__.'/actions.php';

function admin_character_services_entry(): void
{
    global $custom;
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!\WebEngine\Backend\Security\AdminPolicy::allows((array)config('admins', true), (string)($_SESSION['username'] ?? ''), 'character', $method)) {
        http_response_code(403); message('error', 'Your role cannot access character settings.'); return;
    }
    require __DIR__.'/player-services.php';
}