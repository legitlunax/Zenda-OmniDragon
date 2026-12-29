<?php
/** CLI-only additive migration using this installation's configured SQL database. */
if(PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2).'/includes/classes/class.database.php';
$cfg = json_decode(file_get_contents(dirname(__DIR__, 2).'/includes/config/webengine.json'), true);
$db = new dB($cfg['SQL_DB_HOST'], $cfg['SQL_DB_PORT'], $cfg['SQL_DB_NAME'], $cfg['SQL_DB_USER'], $cfg['SQL_DB_PASS'], $cfg['SQL_PDO_DRIVER']);
if($db->dead) { fwrite(STDERR, "Could not connect to the configured SQL Server database.\n"); exit(1); }
$db->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
try {
	$db->db->beginTransaction();
	$sql = file_get_contents(__DIR__.'/6 - WEBENGINE VIPSHOP TEBEX.sql');
	foreach(preg_split('/^GO\s*$/mi', $sql) as $batch) if(trim($batch) !== '') $db->db->exec($batch);
	$db->db->commit();
	echo "VIPShop Tebex schema installed (3 nullable columns; existing purchases preserved).\n";
} catch(Throwable $e) {
	if($db->db->inTransaction()) $db->db->rollBack();
	fwrite(STDERR, "VIPShop Tebex migration failed and was rolled back.\n");
	exit(1);
}
