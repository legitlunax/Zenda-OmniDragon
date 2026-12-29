<?php
/**
 * The BattlePass is an OmniDragon Family member.
 *
 * This entry point only redirects, so existing bookmarks and links that still
 * point at module=battlepass land on the BattlePass family member.
 */
if (!defined('access') || access !== 'admincp') return;
require_once dirname(__DIR__) . '/inc/configuration.php';

$target = admincp_base('backend_commerce&member=battlepass');
foreach ($_GET as $key => $value) {
    if ($key === 'module' || $key === 'config' || $key === 'member' || !is_string($key)) {
        continue;
    }
    $target .= '&' . $key . '=' . rawurlencode((string)$value);
}
header('Location: ' . $target, true, 303);
exit;
