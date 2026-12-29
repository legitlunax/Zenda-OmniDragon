<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Synthetic SQLite data only; never connect to the installed game database.
require_once dirname(__DIR__, 2).'/includes/classes/class.database.php';
$mode=$argv[1]??'';
if (!in_array($mode, ['single','all'], true)) {
    fwrite(STDERR, "Usage: php dev/tools/performance.php single|all\nCompares single-row and full-result memory using 25,000 synthetic 1 KiB rows.\n");
    exit(1);
}
$db=dB::fromPdo(new PDO('sqlite::memory:'));
$query="WITH RECURSIVE rows(id) AS (SELECT 1 UNION ALL SELECT id+1 FROM rows WHERE id<25000) SELECT id, printf('%01024d',id) AS body FROM rows";
$started=hrtime(true);
if ($mode==='single') $row=$db->fetchOneOrFail($query);
else { $rows=$db->fetchAllOrFail($query); $row=$rows[0]; }
if ((int)$row['id']!==1 || strlen($row['body'])!==1024) throw new RuntimeException('Unexpected synthetic result.');
echo json_encode([
    'mode'=>$mode,'rows_available'=>25000,'row_bytes'=>1024,
    'elapsed_ms'=>round((hrtime(true)-$started)/1000000,3),
    'peak_php_memory_bytes'=>memory_get_peak_usage(true),
],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
