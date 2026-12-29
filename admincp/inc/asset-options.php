<?php
/** Shared route requirements for optional AdminCP assets. No configuration reads. */
$adminAssetModule = $admincpModule ?? '';
$adminAssetConfig = $_GET['config'] ?? null;
$adminNeedsDataTables = in_array($adminAssetModule, ['home', 'voteshop', 'vipshop'], true)
    || ($adminAssetModule === 'modules_manager' && in_array($adminAssetConfig, ['voteshop', 'vipshop'], true));
// Keep custom/plugin modules compatible with the former global table library.
if (!is_file(__DIR__.'/../modules/'.$adminAssetModule.'.php')) $adminNeedsDataTables = true;