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

// load databases
$accountsDb = Connection::Database('Me_MuOnline');
try {
	$webDb = Connection::Database('ZendaWeb') ?? Connection::Database('Me_MuOnline');
} catch (Throwable $e) {
	$webDb = Connection::Database('Me_MuOnline');
}

// Fetch accounts already recorded in ZendaWeb_ACCOUNT_COUNTRY (streamed when supported)
$existingAccounts = array();
if(method_exists($webDb, 'query_each')) {
	$webDb->query_each("SELECT account FROM ".ZendaWeb_ACCOUNT_COUNTRY, array(), static function(array $r) use (&$existingAccounts): void {
		$acc = trim((string)($r['account'] ?? ''));
		if($acc !== '') $existingAccounts[$acc] = true;
	});
} else {
	$existing = $webDb->query_fetch("SELECT account FROM ".ZendaWeb_ACCOUNT_COUNTRY);
	if(is_array($existing)) {
		foreach($existing as $r) {
			$acc = trim((string)($r['account'] ?? ''));
			if($acc !== '') $existingAccounts[$acc] = true;
		}
	}
	unset($existing);
}

// Enrich a small batch per visit instead of materializing all MEMB_STAT rows in memory.
$accountList = array();
if(method_exists($accountsDb, 'query_each')) {
	$ok = $accountsDb->query_each(
		"SELECT "._CLMN_MS_MEMBID_.", "._CLMN_MS_IP_." FROM "._TBL_MS_." WHERE "._CLMN_MS_IP_." IS NOT NULL",
		array(),
		static function(array $row) use (&$existingAccounts, &$accountList): bool {
			$account = trim((string)($row[_CLMN_MS_MEMBID_] ?? ''));
			if($account !== '' && !isset($existingAccounts[$account])) {
				$accountList[] = $row;
				if(count($accountList) >= 50) return false;
			}
			return true;
		}
	);
	if($ok === false) return false;
} else {
	$candidates = $accountsDb->query_fetch("SELECT "._CLMN_MS_MEMBID_.", "._CLMN_MS_IP_." FROM "._TBL_MS_." WHERE "._CLMN_MS_IP_." IS NOT NULL");
	if($candidates === false) return false;
	foreach((array)$candidates as $row) {
		$account = trim((string)($row[_CLMN_MS_MEMBID_] ?? ''));
		if($account !== '' && !isset($existingAccounts[$account])) {
			$accountList[] = $row;
			if(count($accountList) >= 50) break;
		}
	}
	unset($candidates);
}
unset($existingAccounts);

$deadline = microtime(true) + 2.5;
$lookups = 0;
$failed = false;
$resolved = array();
foreach((array)$accountList as $row) {
	if($lookups >= 2 || microtime(true) >= $deadline) break;
	$account = trim((string)($row[_CLMN_MS_MEMBID_] ?? ''));
	$ip = trim((string)($row[_CLMN_MS_IP_] ?? ''));
	if($account === '' || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) continue;
	if(!array_key_exists($ip, $resolved)) {
		++$lookups;
		$resolved[$ip] = getCountryCodeFromIp($ip);
	}
	$country = strtoupper((string)$resolved[$ip]);
	if(!preg_match('/^[A-Z]{2}$/D', $country)) { $failed = true; continue; }
	// PDO_ODBC may bind strings as SQL Server text. Cast parameters before
	// comparing them to varchar columns; the old driver rejects text equality.
	$insert = $webDb->query("INSERT INTO ".ZendaWeb_ACCOUNT_COUNTRY." (account, country) SELECT CAST(? AS varchar(10)), CAST(? AS char(2)) WHERE NOT EXISTS (SELECT 1 FROM ".ZendaWeb_ACCOUNT_COUNTRY." WHERE account = CAST(? AS varchar(10)))", array($account, $country, $account));
	if(!$insert) return false;
}

if($failed) return false;
return updateCronLastRun($file_name) === true;
