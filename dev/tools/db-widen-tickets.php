<?php
// CLI maintenance only. Uses configured credentials, never an embedded password.
if(PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/bootstrap.php';
error_reporting(E_ALL);
try {
	$p = backend()->connections()->get('Me_MuOnline')->db;
	$p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$p->exec("ALTER TABLE ZendaWeb_SUPPORT_TICKETS ALTER COLUMN username nvarchar(20) NULL");
	echo "TICKETS.username -> nvarchar(20)\n";
	$p->exec("ALTER TABLE ZendaWeb_SUPPORT_TICKET_REPLIES ALTER COLUMN username nvarchar(20) NULL");
	echo "REPLIES.username -> nvarchar(20)\n";
	foreach(array('ZendaWeb_SUPPORT_TICKETS','ZendaWeb_SUPPORT_TICKET_REPLIES') as $t) {
		$l = $p->query("SELECT CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME='".$t."' AND COLUMN_NAME='username'")->fetchColumn();
		echo "FINAL ".$t." username len: ".$l."\n";
	}
	echo "DONE\n";
} catch(Throwable $ex) {
	$reference = bin2hex(random_bytes(8));
	backend()->logger()->error($reference, $ex);
	echo "ERROR: Maintenance failed. Reference: ".$reference."\n";
	exit(1);
}
