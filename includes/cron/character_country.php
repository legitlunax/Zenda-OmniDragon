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

// load databases
$mu = Connection::Database('MuOnline');
try {
	$web = Connection::Database('ZendaWeb') ?? Connection::Database('Me_MuOnline');
} catch (Throwable $e) {
	$web = Connection::Database('Me_MuOnline');
}

// Stream characters into a compact account => [names] map to avoid holding duplicate full-table arrays.
$byAccount = array();
if(method_exists($mu, 'query_each')) {
	$ok = $mu->query_each(
		"SELECT "._CLMN_CHR_NAME_.", "._CLMN_CHR_ACCID_." FROM "._TBL_CHR_."",
		array(),
		static function(array $row) use (&$byAccount): void {
			$account = trim((string)($row[_CLMN_CHR_ACCID_] ?? ''));
			$name = trim((string)($row[_CLMN_CHR_NAME_] ?? ''));
			if($account !== '' && $name !== '') $byAccount[$account][] = $name;
		}
	);
	if($ok === false) return false;
} else {
	$characters = $mu->query_fetch("SELECT "._CLMN_CHR_NAME_.", "._CLMN_CHR_ACCID_." FROM "._TBL_CHR_."");
	if($characters === false) return false;
	foreach((array)$characters as $row) {
		$account = trim((string)($row[_CLMN_CHR_ACCID_] ?? ''));
		$name = trim((string)($row[_CLMN_CHR_NAME_] ?? ''));
		if($account !== '' && $name !== '') $byAccount[$account][] = $name;
	}
	unset($characters);
}

// Rebuild the snapshot chunk-by-chunk and release processed accounts immediately.
$result = array();
$accountIds = array_keys($byAccount);
foreach(array_chunk($accountIds, 500) as $accounts) {
	$placeholders = implode(',', array_fill(0, count($accounts), '?'));
	$rows = $web->query_fetch("SELECT account, country FROM ".ZendaWeb_ACCOUNT_COUNTRY." WHERE account IN(".$placeholders.")", $accounts);
	if($rows === false) return false;
	foreach((array)$rows as $row) {
		$country = strtoupper(trim((string)($row['country'] ?? '')));
		if(!preg_match('/^[A-Z]{2}$/D', $country)) continue;
		$account = trim((string)($row['account'] ?? ''));
		if(!isset($byAccount[$account])) continue;
		foreach($byAccount[$account] as $name) {
			$safeName = function_exists('mb_convert_encoding') ? mb_convert_encoding($name, 'UTF-8', 'ISO-8859-1') : (function_exists('utf8_encode') ? @utf8_encode($name) : $name);
			$result[$safeName] = $country;
		}
	}
	foreach($accounts as $account) unset($byAccount[$account]);
}
unset($byAccount, $accountIds);

$cacheData = encodeCache($result);
unset($result);
if(!is_string($cacheData) || !updateCacheFile('character_country.cache', $cacheData)) return false;

return updateCronLastRun($file_name) === true;
