<?php
/** Isolated CLI checks for private Xsolla configuration and administrator changes. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2).'/includes/backend/autoload.php';

use WebEngine\Backend\Payments\Xsolla\AdminSettings;
use WebEngine\Backend\Payments\Xsolla\Settings;

$checks = 0;
function xsSettingsCheck(bool $ok, string $label): void
{
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
}
function xsSettingsReject(callable $operation, string $label): void
{
    try { $operation(); } catch (Throwable $error) {
        if ($error instanceof Error) throw $error;
        xsSettingsCheck(true, $label);
        return;
    }
    throw new RuntimeException('Expected rejection: '.$label);
}
function xsSettingsDecode(string $path): array
{
    $data = json_decode((string)file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($data)) throw new RuntimeException('Invalid fixture configuration.');
    return $data;
}
function xsSettingsPost(string $root, array $replace = []): array
{
    return array_replace([
        'setting_xsolla_enabled'=>'1', 'setting_xsolla_sandbox'=>'1',
        'setting_xsolla_project_id'=>'12345', 'setting_xsolla_merchant_id'=>'67',
        'setting_xsolla_webhook_model'=>'combined', 'setting_xsolla_country'=>'AR',
        'setting_xsolla_return_url'=>'https://fixture.invalid/payment-complete',
        'setting_xsolla_api_key'=>'', 'setting_xsolla_webhook_secret'=>'',
        'xsolla_revision'=>AdminSettings::view($root)['revision'],
        'xsolla_rows'=>[
            ['mapping'=>'coins:100', 'sku'=>'mu.coins.100', 'amount'=>'1.25', 'currency'=>'USD'],
            ['mapping'=>'vip:1', 'sku'=>'mu.vip.30', 'amount'=>'10', 'currency'=>'USD'],
            ['mapping'=>'', 'sku'=>'', 'amount'=>'', 'currency'=>''],
        ],
    ], $replace);
}
/** Deletes only the known random fixture tree; links are unlinked without traversal. */
function xsSettingsCleanup(string $path, string $boundary): void
{
    $normalized = str_replace('\\', '/', $path);
    $boundary = rtrim(str_replace('\\', '/', $boundary), '/');
    if ($normalized !== $boundary && strpos($normalized, $boundary.'/') !== 0) {
        throw new RuntimeException('Fixture cleanup escaped its temporary boundary.');
    }
    if (is_link($path) || is_file($path)) { if (!unlink($path)) throw new RuntimeException('Fixture cleanup failed.'); return; }
    if (!is_dir($path)) return;
    foreach (scandir($path) as $name) {
        if ($name === '.' || $name === '..') continue;
        xsSettingsCleanup($path.DIRECTORY_SEPARATOR.$name, $boundary);
    }
    if (!rmdir($path)) throw new RuntimeException('Fixture directory cleanup failed.');
}

$previousEnvironment = getenv('XSOLLA_CONFIG_FILE');
$hadDocumentRoot = array_key_exists('DOCUMENT_ROOT', $_SERVER);
$previousDocumentRoot = $_SERVER['DOCUMENT_ROOT'] ?? null;
$fixture = dirname(__DIR__,2).DIRECTORY_SEPARATOR.'dev'.DIRECTORY_SEPARATOR.'private'.DIRECTORY_SEPARATOR.'webengine-xsolla-settings-'.bin2hex(random_bytes(8));
$project = $fixture.DIRECTORY_SEPARATOR.'project';
$root = $project.DIRECTORY_SEPARATOR.'public';
$path = $root.DIRECTORY_SEPARATOR.'includes'.DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'private'.DIRECTORY_SEPARATOR.'webengine-xsolla.json';
if (!mkdir($root, 0700, true)) throw new RuntimeException('Could not create isolated fixture.');
$_SERVER['DOCUMENT_ROOT'] = $root;
putenv('XSOLLA_CONFIG_FILE');

try {
    $defaults = Settings::load($root);
    xsSettingsCheck(!$defaults->ready() && $defaults->sandbox(), 'Missing private file defaults to disabled sandbox checkout.');
    xsSettingsCheck(!is_file($path), 'Reading defaults does not write a configuration file.');
    $view = AdminSettings::view($root);
    xsSettingsCheck(($view['enabled'] ?? null) === false && ($view['sandbox'] ?? null) === true, 'Admin defaults are disabled with sandbox selected.');
    xsSettingsCheck(($view['api_key_saved'] ?? null) === false && ($view['webhook_secret_saved'] ?? null) === false, 'Admin defaults report no stored credentials.');
    xsSettingsCheck(($view['production_allowed'] ?? null) === false, 'Production is gated by default.');
    xsSettingsCheck(is_string($view['revision'] ?? null) && preg_match('/\A[a-f0-9]{64}\z/D', $view['revision']) === 1, 'A bounded revision token accompanies administrator settings.');
    $nestedRoot = $root.DIRECTORY_SEPARATOR.'97d';
    mkdir($nestedRoot, 0700);
    $nestedPath=$nestedRoot.DIRECTORY_SEPARATOR.'includes'.DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'private'.DIRECTORY_SEPARATOR.'webengine-xsolla.json';
    xsSettingsCheck(str_replace('\\', '/', Settings::filePath($nestedRoot)) === str_replace('\\', '/', $nestedPath), 'A nested installation has its own internal private configuration path.');
    xsSettingsCheck(!Settings::load($nestedRoot)->ready() && AdminSettings::view($nestedRoot)['sandbox'], 'A nested installation can inspect disabled defaults before its private file exists.');
    xsSettingsCheck(!is_dir(dirname($path)) && !is_dir(dirname($nestedPath)), 'Inspecting defaults does not create storage or write configuration.');

    $initial = xsSettingsPost($root, [
        'setting_xsolla_api_key'=>'fixture-api-key-never-real',
        'setting_xsolla_webhook_secret'=>'fixture-webhook-secret-never-real',
        'XSOLLA_CONFIG_FILE'=>$root.'/injected.json',
        'xsolla_config_file'=>$root.'/injected.json',
    ]);
    AdminSettings::save($root, $initial);
    xsSettingsCheck(is_file($path) && !is_file($root.'/injected.json'), 'First administrator save creates only the server-selected private file.');
    $stored = xsSettingsDecode($path);
    xsSettingsCheck($stored['enabled'] === true && $stored['sandbox'] === true, 'Administrator toggles persist as JSON booleans.');
    xsSettingsCheck($stored['project_id'] === 12345 && $stored['merchant_id'] === 67, 'Project identifiers persist as bounded integers.');
    xsSettingsCheck($stored['country'] === 'AR' && $stored['return_url'] === 'https://fixture.invalid/payment-complete', 'Billing country and fixed HTTPS return URL persist.');
    xsSettingsCheck(count($stored['packages']) === 2 && $stored['packages']['coins:100']['sku'] === 'mu.coins.100', 'Package rows save their server-managed SKU mappings and ignore a completely blank row.');
    xsSettingsCheck($stored['packages']['vip:1']['amount'] === '10.00', 'Prices persist as canonical decimal strings.');
    $loaded = Settings::load($root);
    xsSettingsCheck($loaded->ready() && $loaded->sandbox() && $loaded->projectId() === 12345 && $loaded->merchantId() === 67, 'Checkout reloads saved sandbox settings through the production loader.');
    $view = AdminSettings::view($root);
    xsSettingsCheck(str_replace('\\','/',Settings::filePath($nestedRoot)) === str_replace('\\','/',$nestedPath), 'A nested application never inherits another installation private file.');
    xsSettingsCheck(!Settings::load($nestedRoot)->ready() && AdminSettings::view($nestedRoot)['revision'] !== $view['revision'], 'The nested AdminCP retains independent disabled settings.');
    xsSettingsCheck($view['api_key_saved'] === true && $view['webhook_secret_saved'] === true, 'Admin view indicates credential presence.');
    xsSettingsCheck(!array_key_exists('api_key', $view) && !array_key_exists('webhook_secret', $view), 'Admin view excludes credential fields.');
    $serializedView = json_encode($view, JSON_THROW_ON_ERROR);
    xsSettingsCheck(strpos($serializedView, $stored['api_key']) === false && strpos($serializedView, $stored['webhook_secret']) === false, 'Serialized administrator settings contain no saved credentials.');
    xsSettingsCheck($view['revision'] !== $initial['xsolla_revision'], 'Successful persistence changes the revision token.');
    $selectionRows=[
        ['code'=>'coins','variant'=>'100','sku'=>'mu.coins.100','amount'=>'1.25','currency'=>'USD'],
        ['code'=>'vip','variant'=>'1','sku'=>'mu.vip.30','amount'=>'10.00','currency'=>'USD'],
        ['code'=>'','variant'=>'','sku'=>'','amount'=>'','currency'=>''],
    ];
    AdminSettings::save($root,xsSettingsPost($root,['xsolla_rows'=>$selectionRows,'xsolla_selection_rows'=>'1','xsolla_rows_complete'=>'1']));
    xsSettingsCheck(xsSettingsDecode($path)['packages']===$stored['packages'],'Product/variant selections preserve the existing mapping format.');
    AdminSettings::save($root,xsSettingsPost($root,['xsolla_mapping_json'=>json_encode($selectionRows,JSON_THROW_ON_ERROR)]));
    xsSettingsCheck(xsSettingsDecode($path)['packages']===$stored['packages'],'Serialized selections preserve SKU, price and currency.');
    foreach([
        ['xsolla_mapping_json'=>'{broken'],['xsolla_mapping_json'=>'{}'],['xsolla_mapping_json'=>[]],['xsolla_mapping_json'=>str_repeat(' ',65537)],
        ['xsolla_mapping_json'=>'null'],['xsolla_mapping_json'=>'[null]'],
        ['xsolla_mapping_json'=>json_encode(array_fill(0,201,$selectionRows[2]))],
        ['xsolla_selection_rows'=>'1','xsolla_rows'=>$selectionRows],
        ['xsolla_rows'=>[['code'=>'coins','variant'=>'','sku'=>'mu.coins.100','amount'=>'1.25','currency'=>'USD']]],
        ['xsolla_rows'=>[['code'=>[],'variant'=>'1','sku'=>'mu.coins.100','amount'=>'1.25','currency'=>'USD']]],
    ] as $selectionPost) {
        $before=file_get_contents($path);
        xsSettingsReject(static function()use($root,$selectionPost):void{AdminSettings::save($root,xsSettingsPost($root,$selectionPost));},'Incomplete or malformed selected rows are rejected.');
        xsSettingsCheck(file_get_contents($path)===$before,'Rejected selected rows preserve saved settings.');
    }

    $secrets = [$stored['api_key'], $stored['webhook_secret']];
    AdminSettings::save($root, xsSettingsPost($root, ['setting_xsolla_webhook_model'=>'separate', 'setting_xsolla_merchant_id'=>'']));
    $stored = xsSettingsDecode($path);
    xsSettingsCheck([$stored['api_key'], $stored['webhook_secret']] === $secrets, 'Blank credential inputs preserve both saved secrets.');
    xsSettingsCheck($stored['merchant_id'] === 0 && Settings::load($root)->model() === 'separate', 'Optional merchant ID and the separate webhook model can be saved.');
    foreach (['setting_xsolla_api_key_clear', 'setting_xsolla_webhook_secret_clear'] as $clearField) {
        $before = file_get_contents($path);
        xsSettingsReject(static function () use ($root, $clearField): void { AdminSettings::save($root, xsSettingsPost($root, [$clearField=>'1'])); }, 'Clearing a secret requires disabled checkout.');
        xsSettingsCheck(file_get_contents($path) === $before, 'Rejected credential removal leaves existing settings intact.');
    }
    AdminSettings::save($root, xsSettingsPost($root, ['setting_xsolla_enabled'=>'0', 'setting_xsolla_api_key_clear'=>'1', 'setting_xsolla_webhook_secret_clear'=>'1']));
    xsSettingsCheck(!Settings::load($root)->ready() && Settings::load($root)->apiKey() === '' && Settings::load($root)->secret() === '', 'Disabled checkout permits explicit credential removal.');
    xsSettingsCheck(!AdminSettings::view($root)['api_key_saved'] && !AdminSettings::view($root)['webhook_secret_saved'], 'Admin credential indicators update after removal.');
    AdminSettings::save($root, xsSettingsPost($root, ['setting_xsolla_api_key'=>$secrets[0], 'setting_xsolla_webhook_secret'=>$secrets[1]]));

    $invalidChanges = [
        ['setting_xsolla_enabled'=>'2'], ['setting_xsolla_sandbox'=>'yes'],
        ['setting_xsolla_enabled'=>[]], ['setting_xsolla_enabled'=>true], ['setting_xsolla_sandbox'=>1.0], ['setting_xsolla_project_id'=>[]],
        ['setting_xsolla_project_id'=>'-1'], ['setting_xsolla_project_id'=>'2147483648'],
        ['setting_xsolla_project_id'=>'1.5'], ['setting_xsolla_project_id'=>'0'],
        ['setting_xsolla_merchant_id'=>'-1'], ['setting_xsolla_merchant_id'=>'2147483648'],
        ['setting_xsolla_webhook_model'=>'legacy'], ['setting_xsolla_webhook_model'=>[]],
        ['setting_xsolla_country'=>'A1'], ['setting_xsolla_country'=>'USA'],
        ['setting_xsolla_return_url'=>'http://fixture.invalid/'],
        ['setting_xsolla_return_url'=>'https://user:pass@fixture.invalid/'],
        ['setting_xsolla_return_url'=>'https://fixture.invalid/#fragment'],
        ['setting_xsolla_return_url'=>[]],
        ['setting_xsolla_api_key'=>[]], ['setting_xsolla_api_key'=>"bad\nvalue"],
        ['setting_xsolla_webhook_secret'=>str_repeat('x', 4097)],
        ['setting_xsolla_api_key_clear'=>'2'], ['setting_xsolla_webhook_secret_clear'=>[]],
        ['setting_xsolla_enabled'=>'0', 'setting_xsolla_api_key'=>'replacement', 'setting_xsolla_api_key_clear'=>'1'],
        ['xsolla_revision'=>[]], ['xsolla_revision'=>'invalid'],
        ['xsolla_rows'=>'invalid'], ['xsolla_rows'=>[]], ['xsolla_rows'=>['invalid']],
        ['xsolla_rows'=>array_fill(0, 201, ['mapping'=>'', 'sku'=>'', 'amount'=>'', 'currency'=>''])],
        ['xsolla_rows'=>[['mapping'=>'coins:100','sku'=>'','amount'=>'1.25','currency'=>'USD']]],
        ['xsolla_rows'=>[['mapping'=>'coins:bad','sku'=>'coins','amount'=>'1.25','currency'=>'USD']]],
        ['xsolla_rows'=>[['mapping'=>'coins:100','sku'=>'<script>','amount'=>'1.25','currency'=>'USD']]],
        ['xsolla_rows'=>[['mapping'=>'coins:100','sku'=>[],'amount'=>'1.25','currency'=>'USD']]],
        ['xsolla_rows'=>[['mapping'=>'coins:100','sku'=>'coins','amount'=>'0','currency'=>'USD']]],
        ['xsolla_rows'=>[['mapping'=>'coins:100','sku'=>'coins','amount'=>'-1','currency'=>'USD']]],
        ['xsolla_rows'=>[['mapping'=>'coins:100','sku'=>'coins','amount'=>'1.001','currency'=>'USD']]],
        ['xsolla_rows'=>[['mapping'=>'coins:100','sku'=>'coins','amount'=>'1e2','currency'=>'USD']]],
        ['xsolla_rows'=>[['mapping'=>'coins:100','sku'=>'coins','amount'=>[],'currency'=>'USD']]],
        ['xsolla_rows'=>[['mapping'=>'coins:100','sku'=>'coins','amount'=>'1.25','currency'=>'US']]],
        ['xsolla_rows'=>[['mapping'=>'coins:100','sku'=>'coins','amount'=>'1.25','currency'=>[]]]],
        ['xsolla_rows'=>[
            ['mapping'=>'coins:100','sku'=>'first','amount'=>'1.25','currency'=>'USD'],
            ['mapping'=>'coins:100','sku'=>'second','amount'=>'1.25','currency'=>'USD'],
        ]],
        ['xsolla_rows'=>[
            ['mapping'=>'coins:100','sku'=>'duplicate','amount'=>'1.25','currency'=>'USD'],
            ['mapping'=>'vip:1','sku'=>'duplicate','amount'=>'10','currency'=>'USD'],
        ]],
    ];
    foreach ($invalidChanges as $index=>$changes) {
        $before = file_get_contents($path);
        xsSettingsReject(static function () use ($root, $changes): void { AdminSettings::save($root, xsSettingsPost($root, $changes)); }, 'Invalid administrator input case '.($index+1).' is rejected.');
        xsSettingsCheck(file_get_contents($path) === $before, 'Invalid input case '.($index+1).' cannot change persisted settings.');
    }

    foreach (['production_enabled', 'sandbox_verified', 'security_review_passed', 'production_owner_approved', 'setting_xsolla_production_enabled', 'setting_xsolla_sandbox_verified', 'setting_xsolla_security_review_passed', 'setting_xsolla_production_owner_approved'] as $protected) {
        $before = file_get_contents($path);
        xsSettingsReject(static function () use ($root, $protected): void { AdminSettings::save($root, xsSettingsPost($root, [$protected=>'1'])); }, 'The form cannot mutate the host-controlled '.$protected.' approval.');
        xsSettingsCheck(file_get_contents($path) === $before, 'A protected approval mutation cannot change the saved configuration.');
    }
    $stored = xsSettingsDecode($path);
    xsSettingsCheck(($stored['production_enabled'] ?? false) === false && ($stored['sandbox_verified'] ?? false) === false && ($stored['security_review_passed'] ?? false) === false, 'Client submissions cannot grant host-controlled production approvals.');
    xsSettingsCheck(!AdminSettings::view($root)['production_allowed'], 'Injected approval fields cannot unlock the administrator production gate.');
    foreach (['0', '1'] as $enabled) {
        AdminSettings::save($root, xsSettingsPost($root, ['setting_xsolla_sandbox'=>'0', 'setting_xsolla_enabled'=>$enabled]));
        $production = xsSettingsDecode($path);
        xsSettingsCheck(!$production['sandbox'] && $production['production_owner_approved'] && Settings::load($root)->ready() === ($enabled === '1'), 'Explicit Production selection persists with checkout availability '.$enabled.'.');
        xsSettingsCheck(!$production['sandbox_verified'] && !$production['security_review_passed'], 'Production selection does not fabricate test or security attestations.');
    }
    AdminSettings::save($root, xsSettingsPost($root));
    xsSettingsCheck(!xsSettingsDecode($path)['production_owner_approved'], 'Selecting Sandbox clears the explicit production authorization.');
    $before = file_get_contents($path);
    xsSettingsReject(static function () use ($root): void { AdminSettings::save($root, xsSettingsPost($root, ['setting_xsolla_sandbox'=>'0', 'production_enabled'=>'1', 'sandbox_verified'=>'1', 'security_review_passed'=>'1'])); }, 'Live checkout cannot be enabled before host approvals.');
    xsSettingsCheck(file_get_contents($path) === $before && Settings::load($root)->sandbox(), 'Rejected production enablement preserves sandbox checkout.');

    // Simulate trusted host approvals without exposing approval mutation through the form.
    $stored = xsSettingsDecode($path);
    $stored['production_enabled'] = $stored['sandbox_verified'] = $stored['security_review_passed'] = true;
    file_put_contents($path, json_encode($stored, JSON_THROW_ON_ERROR));
    xsSettingsCheck(AdminSettings::view($root)['production_allowed'], 'Host-provided production approvals are reported accurately.');
    AdminSettings::save($root, xsSettingsPost($root));
    $stored = xsSettingsDecode($path);
    xsSettingsCheck($stored['production_enabled'] && $stored['sandbox_verified'] && $stored['security_review_passed'], 'Ordinary form saves preserve trusted host approvals.');
    AdminSettings::save($root, xsSettingsPost($root, ['setting_xsolla_sandbox'=>'0']));
    xsSettingsCheck(!Settings::load($root)->sandbox() && Settings::load($root)->ready(), 'A configuration with trusted host approvals can select production mode.');
    $before = file_get_contents($path);
    AdminSettings::save($root, xsSettingsPost($root, ['setting_xsolla_sandbox'=>'0', 'setting_xsolla_return_url'=>'https://fixture.invalid/changed-return']));
    xsSettingsCheck(Settings::load($root)->ready() && !Settings::load($root)->sandbox(), 'An explicit Production save can include a changed return URL.');
    xsSettingsCheck(!xsSettingsDecode($path)['sandbox_verified'] && !xsSettingsDecode($path)['security_review_passed'], 'Changed production settings invalidate historical test attestations.');
    $before = file_get_contents($path);
    AdminSettings::save($root, xsSettingsPost($root, ['setting_xsolla_sandbox'=>'0', 'setting_xsolla_project_id'=>'54321']));
    xsSettingsCheck(Settings::load($root)->projectId() === 54321 && Settings::load($root)->ready(), 'A project change can be explicitly saved in Production.');
    xsSettingsCheck(!xsSettingsDecode($path)['production_enabled'] && xsSettingsDecode($path)['production_owner_approved'], 'A new project retains only the explicit owner approval.');
    AdminSettings::save($root, xsSettingsPost($root));
    AdminSettings::save($root, xsSettingsPost($root, ['setting_xsolla_return_url'=>'https://fixture.invalid/changed-return']));
    $approvalReset = xsSettingsDecode($path);
    xsSettingsCheck(!$approvalReset['production_enabled'] && !$approvalReset['sandbox_verified'] && !$approvalReset['security_review_passed'], 'A return-URL change in sandbox clears previous production approvals.');
    $approvalReset['production_enabled'] = $approvalReset['sandbox_verified'] = $approvalReset['security_review_passed'] = true;
    file_put_contents($path, json_encode($approvalReset, JSON_THROW_ON_ERROR));

    $stale = xsSettingsPost($root, ['setting_xsolla_return_url'=>'https://fixture.invalid/changed-return']);
    AdminSettings::save($root, xsSettingsPost($root, ['setting_xsolla_project_id'=>'12346', 'setting_xsolla_return_url'=>'https://fixture.invalid/changed-return']));
    $approvalReset = xsSettingsDecode($path);
    xsSettingsCheck(!$approvalReset['production_enabled'] && !$approvalReset['sandbox_verified'] && !$approvalReset['security_review_passed'], 'Changing a material setting in sandbox invalidates previous production approvals.');
    $before = file_get_contents($path);
    xsSettingsReject(static function () use ($root, $stale): void { AdminSettings::save($root, $stale); }, 'A stale admin form cannot overwrite a newer settings revision.');
    xsSettingsCheck(file_get_contents($path) === $before && Settings::load($root)->projectId() === 12346, 'Lost-update protection preserves the latest valid configuration.');

    putenv('XSOLLA_CONFIG_FILE='.$fixture.DIRECTORY_SEPARATOR.'outside-root.json');
    xsSettingsReject(static function()use($root):void{Settings::load($root);},'External configuration paths are rejected.');
    xsSettingsReject(static function()use($root,$initial):void{AdminSettings::save($root,$initial);},'Admin writes cannot create configuration outside the application.');
    $externalPath = dirname($path).DIRECTORY_SEPARATOR.'host-selected.json';
    putenv('XSOLLA_CONFIG_FILE='.$externalPath);
    xsSettingsCheck(!Settings::load($root)->ready() && Settings::load($root)->sandbox(), 'A missing internal override defaults to disabled sandbox settings.');
    AdminSettings::save($root, xsSettingsPost($root, ['setting_xsolla_enabled'=>'0']));
    xsSettingsCheck(is_file($externalPath) && file_get_contents($path) === $before, 'An internal private override is honored without modifying the default file.');
    xsSettingsCheck(!Settings::load($root)->ready() && AdminSettings::view($root)['project_id'] === 12345, 'The loader and admin view share the selected internal private file.');
    xsSettingsReject(static function()use($nestedRoot):void{Settings::load($nestedRoot);},'Nested applications reject an override belonging to another installation.');

    $publicPath = $root.DIRECTORY_SEPARATOR.'public-config.json';
    file_put_contents($publicPath, $before);
    putenv('XSOLLA_CONFIG_FILE='.$publicPath);
    xsSettingsReject(static function () use ($root): void { Settings::load($root); }, 'The checkout loader rejects credentials inside the website root.');
    xsSettingsReject(static function () use ($root, $initial): void { AdminSettings::save($root, $initial); }, 'Admin saves reject a public configuration target.');
    xsSettingsCheck(file_get_contents($publicPath) === $before, 'Rejected public-target save cannot overwrite its file.');
    putenv('XSOLLA_CONFIG_FILE=relative-private-config.json');
    xsSettingsReject(static function () use ($root): void { Settings::load($root); }, 'Relative environment configuration paths are rejected.');
    xsSettingsReject(static function () use ($root, $initial): void { AdminSettings::save($root, $initial); }, 'Admin saves cannot select relative configuration paths.');

    $otherPublic = $fixture.DIRECTORY_SEPARATOR.'other-public';
    mkdir($otherPublic, 0700);
    $_SERVER['DOCUMENT_ROOT'] = $otherPublic;
    $otherPublicPath = $otherPublic.DIRECTORY_SEPARATOR.'configuration.json';
    file_put_contents($otherPublicPath, $before);
    putenv('XSOLLA_CONFIG_FILE='.$otherPublicPath);
    xsSettingsReject(static function () use ($root): void { Settings::load($root); }, 'The separate server document root is protected by the loader.');
    xsSettingsReject(static function () use ($root, $initial): void { AdminSettings::save($root, $initial); }, 'The separate document root is protected by administrator persistence.');
    $_SERVER['DOCUMENT_ROOT'] = $root;

    $publicLink = $fixture.DIRECTORY_SEPARATOR.'public-link';
    if (@symlink($root, $publicLink)) {
        putenv('XSOLLA_CONFIG_FILE='.$publicLink.DIRECTORY_SEPARATOR.'public-config.json');
        xsSettingsReject(static function () use ($root): void { Settings::load($root); }, 'Resolving a symlink cannot escape public-path restrictions.');
        xsSettingsReject(static function () use ($root, $initial): void { AdminSettings::save($root, $initial); }, 'Administrator persistence rejects symlink paths resolving inside public storage.');
        xsSettingsCheck(file_get_contents($publicPath) === $before, 'Symlink-target rejection leaves the public file unchanged.');
    }

    putenv('XSOLLA_CONFIG_FILE='.$externalPath);
    $goodExternal = file_get_contents($externalPath);
    $lockPath = $externalPath.'.lock';
    if (is_file($lockPath)) unlink($lockPath);
    mkdir($lockPath, 0700);
    xsSettingsReject(static function () use ($root): void { AdminSettings::save($root, xsSettingsPost($root, ['setting_xsolla_enabled'=>'0'])); }, 'Failure to acquire the private settings lock rejects persistence.');
    xsSettingsCheck(file_get_contents($externalPath) === $goodExternal, 'A locking failure preserves the old settings byte for byte.');
    rmdir($lockPath);
    $invalidDocuments = ['{broken', 'null', '"configuration"', '[]', '{"enabled":"1"}', '{"sandbox":"1"}', '{"production_enabled":"1"}', '{"project_id":{}}', '{"merchant_id":1.5}', '{"webhook_model":[]}', '{"api_key":[]}', '{"api_key":null}', '{"webhook_secret":false}', '{"country":[]}', '{"return_url":[]}', '{"packages":true}', '{"packages":{"coins:100":{"sku":[],"amount":"1","currency":"USD"}}}'];
    foreach ($invalidDocuments as $index=>$document) {
        file_put_contents($externalPath, $document);
        xsSettingsReject(static function () use ($root): void { Settings::load($root); }, 'Malformed or wrongly typed private JSON case '.($index+1).' fails closed.');
        xsSettingsReject(static function () use ($root): void { AdminSettings::view($root); }, 'The administrator cannot edit malformed private JSON case '.($index+1).' as valid settings.');
        $invalidPost = $initial;
        $invalidPost['xsolla_revision'] = hash('sha256', $document);
        xsSettingsReject(static function () use ($root, $invalidPost): void { AdminSettings::save($root, $invalidPost); }, 'Saving cannot silently replace malformed private JSON case '.($index+1).'.');
        xsSettingsCheck(file_get_contents($externalPath) === $document, 'Malformed private JSON case '.($index+1).' remains available for host repair.');
    }
    file_put_contents($externalPath, $goodExternal);

    // A regular file in the selected parent's position deterministically makes writes fail on Windows and Unix.
    $blockedParent = dirname($path).DIRECTORY_SEPARATOR.'not-a-directory';
    file_put_contents($blockedParent, 'fixture write barrier');
    putenv('XSOLLA_CONFIG_FILE='.$blockedParent.DIRECTORY_SEPARATOR.'configuration.json');
    xsSettingsReject(static function () use ($root, $initial): void { AdminSettings::save($root, $initial); }, 'An unavailable private directory rejects writes.');
    xsSettingsCheck(file_get_contents($externalPath) === $goodExternal && file_get_contents($path) === $before, 'Private storage failure cannot damage either existing configuration.');
    xsSettingsCheck(file_get_contents($blockedParent) === 'fixture write barrier', 'Private storage failure leaves the unrelated filesystem barrier unchanged.');

    echo 'PASS: '.$checks.' isolated Xsolla administrator settings checks. No live configuration, SQL, or network writes.'.PHP_EOL;
} finally {
    putenv($previousEnvironment === false ? 'XSOLLA_CONFIG_FILE' : 'XSOLLA_CONFIG_FILE='.$previousEnvironment);
    if ($hadDocumentRoot) $_SERVER['DOCUMENT_ROOT'] = $previousDocumentRoot;
    else unset($_SERVER['DOCUMENT_ROOT']);
    xsSettingsCleanup($fixture, $fixture);
}
