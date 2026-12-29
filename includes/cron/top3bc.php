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

// Fetch names and classes together so a failed character query cannot publish a partial snapshot.
$result = $db->query_fetch("SELECT TOP 3 ranking.Name AS name, character."._CLMN_CHR_CLASS_." AS class FROM Top_3_BC AS ranking INNER JOIN "._TBL_CHR_." AS character ON character."._CLMN_CHR_NAME_." = ranking.Name ORDER BY ranking.Place ASC");
if($result === false) return false;

$cache = BuildCacheData((array)$result);
if(!UpdateCache('rankings_top3bc.cache', $cache ?? '')) return false;

return updateCronLastRun($file_name) === true;
