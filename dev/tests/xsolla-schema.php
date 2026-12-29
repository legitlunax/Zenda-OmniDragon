<?php
declare(strict_types=1);
/** Source and copied CLI fixtures only. Never opens SQL or loads installed settings. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
require_once $root.'/install/lib/SetupSchema.php';
$checks = 0;
function xsSchemaCheck(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
}
function xsSchemaRun(string $entry, array $arguments): array {
    $pipes = [];
    $process = proc_open(array_merge([PHP_BINARY, $entry], $arguments), [1=>['pipe','w'],2=>['pipe','w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Could not start copied schema CLI.');
    $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    return [proc_close($process), $out, $err];
}
function xsSchemaCleanup(string $path, string $boundary): void {
    $normalized = str_replace('\\','/', $path);
    $boundary = rtrim(str_replace('\\','/', $boundary), '/');
    if ($normalized !== $boundary && strpos($normalized, $boundary.'/') !== 0) throw new RuntimeException('Cleanup escaped its owned fixture.');
    if (is_file($path) || is_link($path)) { unlink($path); return; }
    if (!is_dir($path)) return;
    foreach (scandir($path) as $name) if ($name !== '.' && $name !== '..') xsSchemaCleanup($path.DIRECTORY_SEPARATOR.$name, $boundary);
    rmdir($path);
}

$source = (string)file_get_contents($root.'/dev/sql/12 - WEBENGINE XSOLLA.sql');
$bundle = (string)file_get_contents($root.'/install/sql/12 - WEBENGINE XSOLLA.sql');
xsSchemaCheck($source === $bundle, 'Reviewed and bundled Xsolla schemas remain identical.');
xsSchemaCheck(preg_match('/CONSTRAINT CK_XSOLLA_FULFILLMENT CHECK\s*\(\s*fulfilled = 0 OR \(payment_seen = 1 AND items_seen = 1\)\s*\)/', $source) === 1, 'Fresh schema permits either environment with both payment and item evidence.');
xsSchemaCheck(preg_match('~/\* BEGIN SANDBOX FULFILLMENT UPGRADE \*/(.*?)/\* END SANDBOX FULFILLMENT UPGRADE \*/~s', $source, $match) === 1, 'Minimal upgrade has one reviewable source block.');
$upgrade = $match[1];
xsSchemaCheck(!preg_match('/\b(?:UPDATE|INSERT|DELETE|CREATE\s+TABLE|DROP\s+TABLE|TRUNCATE|ALTER\s+COLUMN)\b/i', $upgrade), 'Upgrade has no row, table or column mutations.');
foreach (['parent_object_id = OBJECT_ID', 'is_disabled', 'is_not_trusted', 'is_not_for_replication', 'parent_column_id', 'QUOTENAME(@xsollaCheckName)', 'WITH CHECK ADD CONSTRAINT'] as $guard) {
    xsSchemaCheck(strpos($upgrade, $guard) !== false, 'Upgrade retains metadata/safe-DDL guard '.$guard.'.');
}
xsSchemaCheck(strpos($upgrade, "N'(', N''") === false && strpos($upgrade, "N')', N''") === false, 'Normalization preserves Boolean grouping in custom checks.');
xsSchemaCheck(strpos($upgrade, 'ELSE IF @xsollaCheckDefinition NOT IN') !== false && substr_count($upgrade, 'EXEC sys.sp_executesql') === 2, 'Known new checks are no-ops; only known legacy checks drop and recreate once.');
for ($sandbox = 0; $sandbox < 2; ++$sandbox) for ($fulfilled = 0; $fulfilled < 2; ++$fulfilled) {
    for ($payment = 0; $payment < 2; ++$payment) for ($items = 0; $items < 2; ++$items) {
        $old = !$fulfilled || ($payment && $items && !$sandbox);
        $new = !$fulfilled || ($payment && $items);
        xsSchemaCheck(($new && !$old) === (bool)($sandbox && $fulfilled && $payment && $items), 'Only fully evidenced sandbox fulfillment gains permission.');
    }
}
foreach (['', 'WE_'] as $prefix) {
    $mapping = ['ZendaWeb_XSOLLA_ORDERS'=>$prefix.'ZendaWeb_XSOLLA_ORDERS','ZendaWeb_XSOLLA_EVENTS'=>$prefix.'ZendaWeb_XSOLLA_EVENTS'];
    $batches = (new SetupSchema($root, $mapping))->batches('xsolla');
    $sql = implode("\n", $batches);
    xsSchemaCheck(strpos($sql, 'dbo.'.$prefix.'ZendaWeb_XSOLLA_ORDERS') !== false, 'Bundled setup maps the owning Xsolla table for '.$prefix.'.');
    xsSchemaCheck(strpos($sql, "N'".$prefix."CK_XSOLLA_FULFILLMENT'") !== false, 'Bundled setup maps metadata constraint names for '.$prefix.'.');
    xsSchemaCheck(strpos($sql, 'BEGIN TRANSACTION;') === false && strpos($sql, 'COMMIT TRANSACTION;') === false, 'Bundled setup keeps transaction ownership in its existing caller.');
}

$fixture = sys_get_temp_dir().DIRECTORY_SEPARATOR.'webengine-xsolla-schema-'.bin2hex(random_bytes(8));
mkdir($fixture.'/dev/sql', 0700, true); mkdir($fixture.'/includes/config', 0700, true); mkdir($fixture.'/includes/backend', 0700, true);
$entry = $fixture.'/dev/sql/upgrade-xsolla-sandbox.php';
copy($root.'/dev/sql/upgrade-xsolla-sandbox.php', $entry);
file_put_contents($fixture.'/dev/sql/12 - WEBENGINE XSOLLA.sql', $source);
$bootstrap = <<<'PHP'
<?php
file_put_contents(__DIR__.'/booted', 'fixture');
class XsollaUpgradeFakePDO {
    public function inTransaction() { return is_file(__DIR__.'/ambient'); }
    public function setAttribute($key, $value) { if ($key !== PDO::ATTR_ERRMODE || $value !== PDO::ERRMODE_EXCEPTION) throw new RuntimeException('Unexpected PDO option.'); }
    public function exec($sql) { file_put_contents(__DIR__.'/executed.sql', $sql); if (is_file(__DIR__.'/failure')) throw new RuntimeException('Secret fake driver detail.'); return 0; }
}
function backend() { return new class { public function connections() { return new class { public function get($owner) { if ($owner !== 'MuOnline') throw new RuntimeException('Wrong owner.'); file_put_contents(__DIR__.'/owner', $owner); return (object)['db'=>new XsollaUpgradeFakePDO()]; } }; } }; }
PHP;
file_put_contents($fixture.'/includes/backend/bootstrap.php', $bootstrap);
try {
    foreach (['', 'WE_', str_repeat('P', 80)] as $prefix) {
        file_put_contents($fixture.'/includes/config/webengine.tables.php', '<?php define("WE_PREFIX", '.var_export($prefix, true).');');
        foreach ([[], ['--dry-run']] as $arguments) {
            [$exit, $out, $err] = xsSchemaRun($entry, $arguments);
            xsSchemaCheck($exit === 0 && $err === '' && strpos($out, '-- Dry run: no database connection') === 0, 'Default/explicit dry-run succeeds for a valid prefix.');
            xsSchemaCheck(!is_file($fixture.'/includes/backend/booted'), 'Dry-run never bootstraps or resolves a connection.');
            xsSchemaCheck(strpos($out, 'dbo.'.$prefix.'ZendaWeb_XSOLLA_ORDERS') !== false && strpos($out, 'CREATE TABLE') === false, 'Dry-run prints only the mapped constraint upgrade.');
            xsSchemaCheck(strpos($out, 'SET XACT_ABORT ON;') !== false && strpos($out, 'ROLLBACK TRANSACTION;') !== false, 'Standalone upgrade retains atomic rollback.');
        }
    }
    foreach ([['--unknown'], ['--apply','--dry-run']] as $arguments) {
        [$exit, $out, $err] = xsSchemaRun($entry, $arguments);
        xsSchemaCheck($exit === 2 && $out === '' && strpos($err, 'Usage:') === 0 && !is_file($fixture.'/includes/backend/booted'), 'Invalid options reject before bootstrap.');
    }
    file_put_contents($fixture.'/includes/config/webengine.tables.php', '<?php define("WE_PREFIX", "bad;prefix");');
    [$exit, $out, $err] = xsSchemaRun($entry, []);
    xsSchemaCheck($exit === 1 && $out === '' && !is_file($fixture.'/includes/backend/booted'), 'Unsafe prefix fails before connection.');
    file_put_contents($fixture.'/includes/config/webengine.tables.php', '<?php define("WE_PREFIX", "WE_");');
    [$exit, $out, $err] = xsSchemaRun($entry, ['--apply']);
    xsSchemaCheck($exit === 0 && $err === '' && file_get_contents($fixture.'/includes/backend/owner') === 'MuOnline', 'Explicit apply resolves only the owning MuOnline fake handle.');
    $executed = (string)file_get_contents($fixture.'/includes/backend/executed.sql');
    xsSchemaCheck((strpos($executed, 'dbo.WE_ZendaWeb_XSOLLA_ORDERS') !== false || strpos($executed, 'dbo.WE_WEBENGINE_XSOLLA_ORDERS') !== false) && strpos($executed, 'CREATE TABLE') === false && substr_count($executed, 'BEGIN TRANSACTION;') === 1, 'Fake apply receives one transaction containing only the minimal mapped upgrade.');
    unlink($fixture.'/includes/backend/executed.sql'); file_put_contents($fixture.'/includes/backend/ambient', 'fixture');
    [$exit, $out, $err] = xsSchemaRun($entry, ['--apply']);
    xsSchemaCheck($exit === 1 && !is_file($fixture.'/includes/backend/executed.sql'), 'An ambient transaction blocks fake apply before execution.');
    unlink($fixture.'/includes/backend/ambient'); file_put_contents($fixture.'/includes/backend/failure', 'fixture');
    [$exit, $out, $err] = xsSchemaRun($entry, ['--apply']);
    xsSchemaCheck($exit === 1 && $out === '' && strpos($err, 'Secret fake driver') === false, 'Execution failure stays generic without fake driver disclosure.');
} finally { xsSchemaCleanup($fixture, $fixture); }
echo 'PASS: '.$checks.' Xsolla schema source and isolated CLI checks. No installed configuration, SQL connection or schema mutation.'.PHP_EOL;
