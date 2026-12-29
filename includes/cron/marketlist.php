<?php
/**
 * WebEngine CMS
 * https://webenginecms.org/
 * 
 * @version 1.2.0
 * @author Lautaro Angelico <http://lautaroangelico.com/>
 * @copyright (c) 2013-2019 Lautaro Angelico, All Rights Reserved
 * 
 * Licensed under the MIT license
 * http://opensource.org/licenses/MIT
 */

// File Name
$file_name = basename(__FILE__);

$db = Connection::Database('MuOnline');

if(!defined('_CLMN_CHR_DEVID_') || !defined('_CLMN_CHR_PRICE_') || !defined('_CLMN_CHR_ONSELL_') || !defined('_CLMN_CHR_MLEVEL_') || !defined('_TBL_CHR_') || !defined('_CLMN_CHR_NAME_') || !defined('_CLMN_CHR_CLASS_') || !defined('_CLMN_CHR_RSTS_') || !defined('_CLMN_CHR_LVL_')) return false;

$result = $db->query_fetch("SELECT TOP 200 "._CLMN_CHR_DEVID_.","._CLMN_CHR_NAME_.","._CLMN_CHR_CLASS_.","._CLMN_CHR_RSTS_.","._CLMN_CHR_LVL_.","._CLMN_CHR_PRICE_.","._CLMN_CHR_MLEVEL_." FROM "._TBL_CHR_." WHERE "._CLMN_CHR_ONSELL_." = 1 ORDER BY "._CLMN_CHR_PRICE_." DESC,"._CLMN_CHR_RSTS_." DESC,"._CLMN_CHR_MLEVEL_." DESC,"._CLMN_CHR_LVL_." DESC");
if($result === false) return false;

$cache = BuildCacheData((array)$result);
if(!UpdateCache('marketlist.cache',$cache ?? '')) return false;

// UPDATE CRON
return updateCronLastRun($file_name) === true;
