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

if(!defined('_CLMN_CHR_GOLDSCORE_') || !defined('_CLMN_CHR_NAME_') || !defined('_CLMN_CHR_CLASS_') || !defined('_TBL_CHR_')) return false;

$result = $db->query_fetch("SELECT TOP 100 "._CLMN_CHR_NAME_.","._CLMN_CHR_CLASS_.","._CLMN_CHR_GOLDSCORE_." FROM "._TBL_CHR_." WHERE "._CLMN_CHR_GOLDSCORE_." > 0 ORDER BY "._CLMN_CHR_GOLDSCORE_." DESC");
if($result === false) return false;

$cache = BuildCacheData((array)$result);
if(!UpdateCache('goldenscore.cache',$cache ?? '')) return false;

// UPDATE CRON
return updateCronLastRun($file_name) === true;
