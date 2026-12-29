<?php
if (!defined('access') || access !== 'install') { http_response_code(404); exit; }
if (PHP_VERSION_ID < 70400) { http_response_code(503); exit('This custom WebEngine setup requires PHP 7.4 or newer.'); }
ini_set('display_errors', '0');
ini_set('default_charset', 'UTF-8');
header('Cache-Control: no-store, private, max-age=0');
header('Pragma: no-cache');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
$setupRoot = dirname(__DIR__);
$setupUrl = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/install/install.php')), '/').'/install.php';
if (substr($setupUrl, 0, 1) !== '/' || substr($setupUrl, 0, 2) === '//' || preg_match('/[\x00-\x1f\x7f]/', $setupUrl)) $setupUrl = '/install/install.php';
$websiteUrl = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/install/install.php'))), '/').'/';
if (substr($websiteUrl, 0, 1) !== '/' || substr($websiteUrl, 0, 2) === '//') $websiteUrl = '/';
$sessionDirectory = $setupRoot.'/includes/cache/setup-sessions';
if (!is_dir($sessionDirectory)) @mkdir($sessionDirectory, 0700, true);
if (!is_dir($sessionDirectory) || !is_writable($sessionDirectory)) { http_response_code(503); exit('The private setup session directory must be writable: includes/cache/setup-sessions.'); }
session_save_path($sessionDirectory);
session_name('WebEngineReusableSetup');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_set_cookie_params(array('lifetime'=>0, 'path'=>rtrim(dirname($setupUrl), '/').'/', 'secure'=>!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off', 'httponly'=>true, 'samesite'=>'Strict'));
session_start();
require_once __DIR__.'/lib/SetupAccess.php';
require_once __DIR__.'/lib/SetupReadiness.php';
$setupAccess = new SetupAccess($setupRoot, defined('ZENDAMU_LICENSE_DOCUMENT_SHA256') ? ZENDAMU_LICENSE_DOCUMENT_SHA256 : null, true);
if (!$setupAccess->authorized($_SESSION['grant'] ?? null)) unset($_SESSION['grant'], $_SESSION['wizard']);
else $_SESSION['grant']['last_seen'] = time();
if (!isset($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
if (!$setupAccess->authorized($_SESSION['grant'] ?? null)
    && (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' || !$setupAccess->validOwnershipChallenge($_SESSION['ownership_challenge'] ?? null))) {
    $_SESSION['ownership_challenge'] = $setupAccess->ownershipChallenge();
}
function setupEscape($value) { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function setupScalar($source, $key, $default = '')
{
    $value = $source[$key] ?? $default;
    if (!is_scalar($value)) throw new InvalidArgumentException('Invalid form value.');
    return (string)$value;
}
function setupCsrf()
{
    $token = $_POST['csrf'] ?? null;
    if (!is_string($token) || !hash_equals($_SESSION['csrf'], $token)) throw new RuntimeException('This form expired. Reload setup and try again.');
    if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') throw new RuntimeException('Cross-site setup requests are not accepted.');
}
function setupRedirect($url) { header('Location: '.$url, true, 303); exit; }
function setupForm($action, $upload = false)
{
    echo '<form method="post" action=""'.($upload ? ' enctype="multipart/form-data"' : '').'><input type="hidden" name="csrf" value="'.setupEscape($_SESSION['csrf']).'"><input type="hidden" name="action" value="'.setupEscape($action).'">';
}
function setupInput($label, $name, $value = '', $type = 'text', $help = '', $required = false)
{
    echo '<label class="field">'.setupEscape($label).'<input type="'.setupEscape($type).'" name="'.setupEscape($name).'" value="'.setupEscape($value).'"'.($required ? ' required' : '').($type === 'password' ? ' autocomplete="new-password"' : '').'>';
    if ($help !== '') echo '<small>'.setupEscape($help).'</small>';
    echo '</label>';
}
function setupSelect($label, $name, array $options, $selected)
{
    echo '<label class="field">'.setupEscape($label).'<select name="'.setupEscape($name).'">';
    foreach ($options as $value=>$text) echo '<option value="'.setupEscape($value).'"'.((string)$selected === (string)$value ? ' selected' : '').'>'.setupEscape($text).'</option>';
    echo '</select></label>';
}
function setupCheck($label, $name, $checked = false, $value = '1')
{
    echo '<label class="check"><input type="checkbox" name="'.setupEscape($name).'" value="'.setupEscape($value).'"'.($checked ? ' checked' : '').'> '.setupEscape($label).'</label>';
}
function setupRequirements($root)
{
    $checks = array('PHP 7.4 or newer'=>PHP_VERSION_ID >= 70400);
    foreach (array('pdo','json','openssl','curl','SimpleXML','mbstring') as $extension) $checks[$extension.' extension'] = extension_loaded($extension);
    $checks['SHA-256 algorithm support'] = in_array('sha256', hash_algos(), true);
    $checks['Microsoft SQL PDO driver'] = extension_loaded('pdo') && count(array_intersect(PDO::getAvailableDrivers(), array('sqlsrv','odbc','dblib'))) > 0;
    foreach (array('includes/cache','includes/logs') as $path) {
        if (!is_dir($root.'/'.$path)) @mkdir($root.'/'.$path, 0755, true);
    }
    foreach (array('includes/config','includes/cache','includes/logs') as $path) $checks[$path.' is writable'] = is_dir($root.'/'.$path) && is_writable($root.'/'.$path);
    $checks['Private setup session directory is writable'] = is_dir($root.'/includes/cache/setup-sessions') && is_writable($root.'/includes/cache/setup-sessions');
    $checks['Private includes directory has an access-denial rule'] = is_file($root.'/includes/.htaccess') && (bool)preg_match('/deny\s+from\s+all|Require\s+all\s+denied/i', file_get_contents($root.'/includes/.htaccess'));
    return $checks;
}
