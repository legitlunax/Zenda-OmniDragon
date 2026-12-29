<?php
declare(strict_types=1);
if(PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Only schedule metadata is read. Task files are never included or executed.
require_once dirname(__DIR__, 2).'/includes/backend/bootstrap.php';
$database = backend()->connections()->get('Me_MuOnline');
$rows = $database->fetchAllOrFail('SELECT cron_id, cron_name, cron_file_run, cron_run_time, cron_status, cron_last_run FROM ZendaWeb_CRON ORDER BY cron_id ASC');
echo json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
