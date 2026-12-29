<?php
/**
 * WebEngine CMS
 * https://webenginecms.org/
 * 
 * @version 1.2.1
 * @author Lautaro Angelico <http://lautaroangelico.com/>
 * @copyright (c) 2013-2020 Lautaro Angelico, All Rights Reserved
 * 
 * Licensed under the MIT license
 * http://opensource.org/licenses/MIT
 */

// File Name
$file_name = basename(__FILE__);

// load database
$me = Connection::Database('Me_MuOnline');
$mu = Connection::Database('MuOnline');

$result = array();
$onlineAccounts = $me->query_fetch("SELECT "._CLMN_MS_MEMBID_." FROM "._TBL_MS_." WHERE "._CLMN_CONNSTAT_." = ?", array(1));
if($onlineAccounts === false) return false;

$accountIds = array();
foreach((array)$onlineAccounts as $row) {
	$account = trim((string)($row[_CLMN_MS_MEMBID_] ?? ''));
	if($account !== '') $accountIds[$account] = $account;
}

// SQL Server supports at most 2,100 parameters; keep every lookup bounded.
foreach(array_chunk(array_values($accountIds), 500) as $accounts) {
	$placeholders = implode(',', array_fill(0, count($accounts), '?'));
	$characters = $mu->query_fetch("SELECT "._CLMN_GAMEIDC_." FROM "._TBL_AC_." WHERE "._CLMN_AC_ID_." IN(".$placeholders.")", $accounts);
	if($characters === false) return false;
	foreach((array)$characters as $row) {
		$name = trim((string)($row[_CLMN_GAMEIDC_] ?? ''));
		if($name !== '') $result[$name] = $name;
	}
}

// An empty successful read must clear the old online list; failed reads keep it.
$cacheData = encodeCache(array_values($result));
if(!is_string($cacheData) || !updateCacheFile('online_characters.cache', $cacheData)) return false;

return updateCronLastRun($file_name) === true;
