<?php
/**
 * WebEngine CMS
 * https://webenginecms.org/
 * 
 * @version 1.0.9.9
 * @author Lautaro Angelico <https://lautaroangelico.com/>
 * @copyright (c) 2013-2018 Lautaro Angelico, All Rights Reserved
 * 
 * Licensed under the MIT license
 * https://opensource.org/licenses/MIT
 */

define('access', 'api');
header('Content-Type: application/json; charset=utf-8');

try {
	require_once dirname(__DIR__) . '/includes/webengine.php';
	echo json_encode(
		array(
			'ServerTime' => date("Y/m/d H:i:s")
		)
	);
} catch (\Throwable $e) {
	http_response_code(500);
	echo json_encode(['error' => 'Server time is unavailable.']);
}
