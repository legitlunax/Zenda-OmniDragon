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

				$result = $db->query_fetch("SELECT TOP 100 Name,Class,HuntPointsWek FROM Character where HuntPoints > 0  ORDER BY HuntPoints DESC");
		if($result === false) return false;

		$cache = BuildCacheData((array)$result);
		if(!UpdateCache('HuntPoints_wek.cache',$cache ?? '')) return false;
		
		
		// UPDATE CRON
return updateCronLastRun($file_name) === true;

