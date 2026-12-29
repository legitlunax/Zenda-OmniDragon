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

// load database
try {
	$webDb = Connection::Database('ZendaWeb') ?? Connection::Database('Me_MuOnline');
} catch (Throwable $e) {
	$webDb = Connection::Database('Me_MuOnline');
}
$accountDb = Connection::Database('Me_MuOnline');

$temporalBans = $webDb->query_fetch("SELECT account_id, ban_date, ban_days FROM ".ZendaWeb_BANS."");
if($temporalBans === false) return false;

$invalidEntries = false;
$hasErrors = false;
foreach((array)$temporalBans as $tempBan) {
	$days = filter_var($tempBan['ban_days'] ?? null, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1, 'max_range' => 36500)));
	$date = filter_var($tempBan['ban_date'] ?? null, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
	$account = $tempBan['account_id'] ?? null;
	// A malformed or permanent entry must never be interpreted as an expired ban.
	if($days === false || $date === false || !is_string($account) || trim($account) === '') {
		$invalidEntries = true;
		continue;
	}
	if(time() <= $days * 86400 + $date) continue;

	try {
		$accountDb->transaction(function() use ($accountDb, $webDb, $account) {
			$accountState = $accountDb->query_fetch_single("SELECT "._CLMN_BLOCCODE_." FROM "._TBL_MI_." WITH (UPDLOCK,HOLDLOCK) WHERE "._CLMN_USERNM_." = ?", array($account));
			if(!$accountState) throw new RuntimeException('The expired ban account no longer exists.');
			$currentBans = $webDb->query_fetch("SELECT account_id, ban_date, ban_days FROM ".ZendaWeb_BANS." WITH (UPDLOCK,HOLDLOCK) WHERE account_id = ?", array($account));
			if($currentBans === false) throw new RuntimeException('Could not read current bans.');
			if(!$currentBans) return;
			$stillBanned = false;
			foreach($currentBans as $currentBan) {
				$currentDays = filter_var($currentBan['ban_days'] ?? null, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1, 'max_range' => 36500)));
				$currentDate = filter_var($currentBan['ban_date'] ?? null, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
				if($currentDays === false || $currentDate === false) throw new RuntimeException('The current ban expiry is invalid.');
				if(time() <= $currentDays * 86400 + $currentDate) {
					$stillBanned = true;
					break;
				}
			}
			if($stillBanned) return;
			if(!$accountDb->query("UPDATE "._TBL_MI_." SET "._CLMN_BLOCCODE_." = 0 WHERE "._CLMN_USERNM_." = ?", array($account))) throw new RuntimeException('Could not lift the expired ban.');
			if(!$webDb->query("DELETE FROM ".ZendaWeb_BANS." WHERE account_id = ?", array($account))) throw new RuntimeException('Could not clear the expired ban.');
		});
	} catch(Throwable $error) { $hasErrors = true; }
}

if($invalidEntries || $hasErrors) return false;
return updateCronLastRun($file_name) === true;
