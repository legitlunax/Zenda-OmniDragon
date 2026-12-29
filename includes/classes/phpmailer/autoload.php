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

static $registered = false;
if (!$registered) {
	$registered = true;
	$map = array(
		'PHPMailer\\PHPMailer\\PHPMailer' => __DIR__ . '/PHPMailer.php',
		'PHPMailer\\PHPMailer\\SMTP' => __DIR__ . '/SMTP.php',
		'PHPMailer\\PHPMailer\\Exception' => __DIR__ . '/Exception.php',
		'PHPMailer\\PHPMailer\\POP3' => __DIR__ . '/POP3.php',
		'PHPMailer\\PHPMailer\\OAuth' => __DIR__ . '/OAuth.php',
	);
	spl_autoload_register(static function ($class) use ($map) {
		if (isset($map[$class]) && is_file($map[$class])) {
			require_once $map[$class];
		}
	});
}
