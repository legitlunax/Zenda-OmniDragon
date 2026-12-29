<?php
/** Offline clean deployment, credential precedence and destructive schema contracts. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2).'/includes/backend/autoload.php';
require_once dirname(__DIR__, 2).'/install/lib/SetupConfig.php';
require_once dirname(__DIR__, 2).'/install/lib/SetupRuntime.php';
require_once dirname(__DIR__, 2).'/install/lib/SetupSanitizer.php';
require_once __DIR__.'/reusable-setup-schema.php';

function cleanCheck($value, $message) { if (!$value) throw new RuntimeException($message); }
function cleanReject(callable $operation) {
    try { $operation(); } catch (Throwable $error) { return; }
    throw new RuntimeException('Expected guarded operation to fail.');
}
function cleanRemove($path) {
    if (is_dir($path)) { foreach (new DirectoryIterator($path) as $file) if (!$file->isDot()) cleanRemove($file->getPathname()); rmdir($path); }
    elseif (is_file($path)) unlink($path);
}
$fixture = sys_get_temp_dir().'/setup-clean-'.bin2hex(random_bytes(8));
mkdir($fixture.'/includes/config/private', 0700, true);
mkdir($fixture.'/includes/config/setup-backups/old', 0700, true);
mkdir($fixture.'/includes/cache/setup-sessions', 0700, true);
try {
    $config = new SetupConfig($fixture);
    $base = $config->baseline();
    cleanCheck($base['SQL_DB_NAME'] === '' && $base['SQL_DB_USER'] === '' && $base['SQL_DB_PORT'] === '1433', 'Missing configuration and template have independent safe defaults.');
    file_put_contents($fixture.'/includes/config/webengine.json', json_encode(['SQL_DB_NAME'=>'','SQL_DB_PORT'=>'','SQL_PDO_DRIVER'=>'']));
    cleanCheck($config->baseline()['SQL_DB_PORT'] === '1433', 'Blank operational values recover defaults.');
    file_put_contents($fixture.'/includes/config/webengine.json.default', json_encode(['password_min_len'=>'','password_max_len'=>'']));
    cleanCheck($config->baseline()['password_min_len'] === 4 && $config->baseline()['password_max_len'] === 10, 'Previously scrubbed template limits recover independent defaults.');
    file_put_contents($fixture.'/includes/config/private/environment.json', '{"SQL_DB_PASS":"old-secret"}');
    $revision = $config->revisions();
    file_put_contents($fixture.'/includes/config/private/environment.json', '{"SQL_DB_PASS":"other-secret"}');
    cleanReject(function () use ($config, $revision) { $config->assertRevisions($revision); });
    file_put_contents($fixture.'/includes/config/webengine.json', json_encode(['SQL_DB_HOST'=>'private-host','SQL_DB_NAME'=>'private-db','SQL_DB_USER'=>'private-user','admins'=>['owner'=>100],'smtp_password'=>'secret','server_name'=>'Retained title','password_min_len'=>6,'password_max_len'=>20]));
    file_put_contents($fixture.'/includes/config/vipshop.json', '{"products":[{"secret":"payment"}]}');
    file_put_contents($fixture.'/includes/config/voteshop.json', '{broken');
    file_put_contents($fixture.'/includes/config/commerce-core.json', '{"password":"secret"}');
    file_put_contents($fixture.'/includes/config/setup-access.json', '{"fixture":"authorization"}');
    file_put_contents($fixture.'/includes/config/setup-backups/old/environment.json', 'old secret');
    file_put_contents($fixture.'/includes/cache/setup-sessions/sess_fixture', 'password');
    $sanitizer = new SetupSanitizer($fixture);
    cleanReject(function () use ($sanitizer) { $sanitizer->clear('yes'); });
    cleanCheck(is_file($fixture.'/includes/config/private/environment.json'), 'Bad confirmation changes nothing.');
    $sanitizer->clear('CLEAR SENSITIVE DATA');
    $base = $config->baseline();
    cleanCheck($base['SQL_DB_NAME'] === '' && $base['SQL_DB_USER'] === '' && !$base['system_active'] && !$base['webengine_cms_installed'] && !$base['admins'], 'Sanitized configuration can restart setup without credentials or administrators.');
    cleanCheck($base['server_name'] === 'Retained title' && $config->read('vipshop') === [] && $config->read('voteshop') === [], 'Store settings cleared and ordinary branding retained.');
    cleanCheck($base['password_min_len'] === 6 && $base['password_max_len'] === 20, 'Sensitive cleanup preserves non-secret password length policy.');
    cleanCheck(!file_exists($fixture.'/includes/config/private/environment.json') && !file_exists($fixture.'/includes/config/setup-backups') && !file_exists($fixture.'/includes/cache/setup-sessions'), 'Secrets and recovery copies removed.');
    cleanCheck(is_file($fixture.'/includes/config/setup-access.json'), 'Authorization state retained for the caller to revoke under its operation lock.');
    cleanCheck(is_file(SetupMaintenance::path($fixture)), 'Cleanup creates an independent maintenance lock.');
    $bootstrapFixture = $fixture.'/gate.php';
    file_put_contents($bootstrapFixture, '<?php require '.var_export(dirname(__DIR__, 2).'/includes/setup-maintenance.php', true).'; SetupMaintenance::enforce('.var_export($fixture, true).'); throw new RuntimeException("Must never reach SQL startup");');
    $process = proc_open([PHP_BINARY, $bootstrapFixture], [['pipe','r'],['pipe','w'],['pipe','w']], $pipes);
    fclose($pipes[0]); $maintenanceHtml = stream_get_contents($pipes[1]); fclose($pipes[1]); $maintenanceError = stream_get_contents($pipes[2]); fclose($pipes[2]);
    cleanCheck(proc_close($process) === 0 && $maintenanceError === '' && strpos($maintenanceHtml, 'Website under maintenance') !== false, 'Maintenance response terminates before application/database startup.');
    SetupMaintenance::disable($fixture);
    cleanCheck(!is_file(SetupMaintenance::path($fixture)), 'Successful setup can remove the filesystem lock.');
    $config->save(['webengine'=>['SQL_DB_HOST'=>'new-host','SQL_DB_NAME'=>'new-db','SQL_DB_USER'=>'new-user','SQL_DB_PASS'=>'new-secret']], $config->revisions());
    cleanCheck($config->readSecrets()['SQL_DB_PASS'] === 'new-secret' && $config->read('webengine')['SQL_DB_PASS'] === '', 'Installation saves new private credentials after cleanup.');

    // Controlled autoload substitute: no installed secrets are read.
    $repository = new ReflectionClass('WebEngine\\Backend\\Config\\Repository');
    $cache = $repository->getProperty('secretCache'); $cache->setAccessible(true);
    $before = $cache->getValue();
    $installedDirectory = dirname(__DIR__, 2).'/includes/config';
    try {
        $cache->setValue(null, [$installedDirectory=>['SQL_DB_PASS'=>'stale-private','SQL_DB_USER'=>'stored-user']]);
        cleanCheck(SetupRuntime::effective(['SQL_DB_PASS'=>'new-entered'])['SQL_DB_PASS'] === 'new-entered', 'New staged password overrides stale private secret.');
        cleanCheck(SetupRuntime::effective(['SQL_DB_PASS'=>''])['SQL_DB_PASS'] === 'stale-private', 'Blank retains saved password.');
        $old = getenv('WEBENGINE_SQL_DB_PASS');
        try { putenv('WEBENGINE_SQL_DB_PASS=environment-secret'); cleanCheck(SetupRuntime::effective(['SQL_DB_PASS'=>'new-entered'])['SQL_DB_PASS'] === 'environment-secret', 'Environment overrides staged credentials.'); }
        finally { putenv($old === false ? 'WEBENGINE_SQL_DB_PASS' : 'WEBENGINE_SQL_DB_PASS='.$old); }
    } finally { $cache->setValue(null, $before); }

    $schema = new SetupSchema(dirname(__DIR__, 2));
    $db = new class extends SetupSchemaMemoryDB {
        public function executeOrFail($sql, $params = array()) {
            if (preg_match('/DROP TABLE \[dbo\]\.\[([^\]]+)\]/', $sql, $match)) unset($this->tables[$match[1]]);
            return parent::executeOrFail($sql, $params);
        }
    };
    $db->tables = ['Guild'=>['G_Name'], 'GuildMember'=>['Name'], 'MEMB_INFO'=>['memb___id'], 'ZendaWeb_NEWS'=>['incompatible']];
    $connections = ['ZendaWeb'=>$db, 'MuOnline'=>$db, 'Me_MuOnline'=>$db];
    cleanReject(function () use ($schema, $connections) { $schema->recreate($connections, 'yes'); });
    cleanCheck(!$db->writes, 'Recreation requires exact confirmation before writes.');
    $results = $schema->recreate($connections, 'RECREATE WEBSITE TABLES');
    cleanCheck(count($results) === count($schema->manifest()) && isset($db->tables['MEMB_INFO']) && !in_array('incompatible', $db->tables['ZendaWeb_NEWS'], true), 'Recreation replaces incompatible website tables but preserves native accounts.');
    $beforeTables = $db->tables; $db->failOn = 'CREATE TABLE';
    cleanReject(function () use ($schema, $connections) { $schema->recreate($connections, 'RECREATE WEBSITE TABLES'); });
    cleanCheck($db->tables === $beforeTables && $db->rollbacks === 1, 'DDL failure restores pre-recreation table state.');
    $unsafe = new SetupSchema(dirname(__DIR__, 2), ['ZendaWeb_NEWS'=>'MEMB_INFO']);
    cleanReject(function () use ($unsafe, $connections) { $unsafe->recreate($connections, 'RECREATE WEBSITE TABLES'); });
    echo "PASS: clean installer defaults, sanitization, staged secrets, guarded recreation and rollback. Temporary files and synthetic SQL only.\n";
} finally { cleanRemove($fixture); }