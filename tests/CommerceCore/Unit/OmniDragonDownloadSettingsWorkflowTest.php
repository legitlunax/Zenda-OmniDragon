<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Http\Exception as HttpException;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Modules\SystemModule;
use WebEngine\Backend\Omniversal\DownloadSettings;
use WebEngine\Backend\Omniversal\OmniversalSdk;
use WebEngine\Backend\Support\RequestContext;

return static function(callable $check, callable $throws): void {
    $root = sys_get_temp_dir() . '/omni-download-settings-' . bin2hex(random_bytes(6));
    mkdir($root);
    mkdir($root . '/includes/logs', 0700, true);
    mkdir($root . '/includes/config/modules', 0700, true);
    $session = $_SESSION ?? [];
    $context = RequestContext::current();

    $remove = static function(string $path) use (&$remove): void {
        foreach (new DirectoryIterator($path) as $file) {
            if ($file->isDot()) continue;
            if ($file->isDir()) $remove($file->getPathname()); else unlink($file->getPathname());
        }
        rmdir($path);
    };

    try {
        $repo = new Repository($root . '/includes/config');
        $repo->save('webengine', ['admins' => ['owner' => 100, 'moderator' => 10]]);
        $repo->save('backend', ['modules' => ['disabled' => []]]);

        // Initial sample downloads.xml
        $xmlPath = $root . '/includes/config/modules/downloads.xml';
        file_put_contents($xmlPath, "<?xml version=\"1.0\" encoding=\"ISO-8859-1\"?>\n<settings>\n\t<active>1</active>\n\t<show_client_downloads>1</show_client_downloads>\n\t<show_patch_downloads>0</show_patch_downloads>\n\t<show_tool_downloads>1</show_tool_downloads>\n\t<show_apk_downloads>0</show_apk_downloads>\n</settings>\n");

        $kernel = new Kernel($root, $repo);
        $kernel->services()->replace('connections', static function() {
            throw new LogicException('Download settings workflow must not resolve database connections.');
        });

        (new SystemModule())->register($kernel);
        $sdk = $kernel->omniversalSdk();

        // ==============================================================
        // 1. Lazy SDK Gateway & Architecture
        // ==============================================================
        $check($sdk->downloadSettings() === $sdk->downloadSettings(), 'downloadSettings resolves lazily and is memoized.');
        $arch = $sdk->architecture();
        $check($arch['gateways']['download_settings']['configured'], 'Download settings gateway is marked configured in architecture.');
        $check($arch['gateways']['download_settings']['resolved'], 'Download settings gateway is marked resolved after resolution.');

        $unused = static function() { throw new LogicException('Unexpected call.'); };
        $throws(static function() use ($unused) {
            (new OmniversalSdk($unused, $unused))->downloadSettings();
        }, 'Older SDK constructors without downloadSettingsFactory fail closed.', LogicException::class);

        $throws(static function() use ($unused) {
            (new OmniversalSdk($unused, $unused, null, null, null, null, null, null, null, null, null, static function() { return new stdClass(); }))->downloadSettings();
        }, 'Invalid downloadSettingsFactory contract fails closed.', LogicException::class);

        // ==============================================================
        // 2. Snapshot Projection & Field Minimization
        // ==============================================================
        $snapshot = $sdk->downloadSettings()->snapshot();
        $check(isset($snapshot['active'], $snapshot['show_client_downloads'], $snapshot['show_patch_downloads'], $snapshot['show_tool_downloads'], $snapshot['show_apk_downloads'], $snapshot['revision']), 'Snapshot has all allowlisted keys.');
        $check($snapshot['active'] === true, 'Default active is true.');
        $check($snapshot['show_client_downloads'] === true, 'Default show_client_downloads is true.');
        $check($snapshot['show_patch_downloads'] === false, 'Default show_patch_downloads is false.');
        $check($snapshot['show_tool_downloads'] === true, 'Default show_tool_downloads is true.');
        $check($snapshot['show_apk_downloads'] === false, 'Default show_apk_downloads is false.');
        $check(is_string($snapshot['revision']) && strlen($snapshot['revision']) === 64 && ctype_xdigit($snapshot['revision']), 'Revision is a 64-character sha256 hex string.');

        // ==============================================================
        // 3. API Commands & Authorization Guards
        // ==============================================================
        $dispatch = static function(Request $request) use ($kernel): \WebEngine\Backend\Http\Response {
            return $kernel->router()->dispatch($request, static function(Request $r, string $access) use ($kernel): void {
                $kernel->identity()->guard($r, $access);
            });
        };

        $owner = [
            'valid' => true,
            'userid' => 1,
            'username' => 'owner',
            'timeout' => time(),
            'admincp_verified_at' => time(),
            'admincp_verified_user' => 'owner',
            'admincp_bound_ip' => '127.0.0.1',
            'csrf_token' => 'omni_token_xyz987',
        ];
        $moderator = array_replace($owner, ['username' => 'moderator', 'admincp_verified_user' => 'moderator']);

        // Negative GET authorization
        $_SESSION = [];
        $throws(static function() use ($dispatch): void {
            $dispatch(new Request('GET', '/admin/download-settings'));
        }, 'Anonymous GET denied.', HttpException::class);

        $_SESSION = $moderator;
        $throws(static function() use ($dispatch): void {
            $dispatch(new Request('GET', '/admin/download-settings'));
        }, 'Moderator GET denied (owner-only).', HttpException::class);

        // Authorized GET
        $_SESSION = $owner;
        $getResp = $dispatch(new Request('GET', '/admin/download-settings'));
        $check($getResp->payload['data'] === $snapshot, 'Authorized GET matches snapshot.');

        // Negative PUT authorization & guards
        $body = [
            'active' => true,
            'show_client_downloads' => true,
            'show_patch_downloads' => true,
            'show_tool_downloads' => false,
            'show_apk_downloads' => true,
            'revision' => $snapshot['revision'],
            'csrf_token' => 'omni_token_xyz987',
        ];

        $denied = static function(array $identity, array $data, int $status, string $label) use ($check, $dispatch, $xmlPath): void {
            $_SESSION = $identity;
            $before = file_get_contents($xmlPath);
            try {
                $dispatch(new Request('PUT', '/admin/download-settings', $data));
                $check(false, $label);
            } catch(HttpException $e) {
                $check($e->status === $status, $label . ' returned ' . $e->status);
            }
            $check(file_get_contents($xmlPath) === $before, $label . ' leaves XML configuration untouched.');
        };

        $denied([], $body, 401, 'Anonymous PUT denied.');
        $denied($moderator, $body, 403, 'Moderator PUT denied (owner-only).');
        $denied(array_replace($owner, ['admincp_verified_at' => time() - (\WebEngine\Backend\Security\AdminElevation::LIFETIME + 1)]), $body, 403, 'Expired elevation denied.');
        $denied(array_replace($owner, ['admincp_bound_ip' => '10.0.0.99']), $body, 401, 'Bound IP mismatch denied.');
        $denied($owner, array_replace($body, ['csrf_token' => 'invalid_csrf']), 419, 'Invalid CSRF denied.');

        // ==============================================================
        // 4. Domain Validation & Stale Revision Conflict
        // ==============================================================
        $denied($owner, array_replace($body, ['active' => 'not-a-bool']), 422, 'Invalid boolean active rejected.');
        $denied($owner, array_replace($body, ['show_apk_downloads' => 'invalid']), 422, 'Invalid boolean show_apk_downloads rejected.');

        $staleBody = array_replace($body, ['revision' => str_repeat('e', 64)]);
        $denied($owner, $staleBody, 422, 'Stale revision conflict rejected.');

        // ==============================================================
        // 5. Successful Update & Atomic Concurrency
        // ==============================================================
        $_SESSION = $owner;
        $response = $dispatch(new Request('PUT', '/admin/download-settings', $body));
        $saved = $response->payload['data'];

        $check($saved['active'] === true, 'Updated active is true.');
        $check($saved['show_client_downloads'] === true, 'Updated show_client_downloads is true.');
        $check($saved['show_patch_downloads'] === true, 'Updated show_patch_downloads is true.');
        $check($saved['show_tool_downloads'] === false, 'Updated show_tool_downloads is false.');
        $check($saved['show_apk_downloads'] === true, 'Updated show_apk_downloads is true.');
        $check($saved['revision'] !== $snapshot['revision'], 'Update returns fresh revision hash.');

        // Verify raw XML on disk
        $rawXml = file_get_contents($xmlPath);
        $check(strpos($rawXml, '<active>1</active>') !== false, 'XML contains active 1.');
        $check(strpos($rawXml, '<show_client_downloads>1</show_client_downloads>') !== false, 'XML contains show_client_downloads 1.');
        $check(strpos($rawXml, '<show_patch_downloads>1</show_patch_downloads>') !== false, 'XML contains show_patch_downloads 1.');
        $check(strpos($rawXml, '<show_tool_downloads>0</show_tool_downloads>') !== false, 'XML contains show_tool_downloads 0.');
        $check(strpos($rawXml, '<show_apk_downloads>1</show_apk_downloads>') !== false, 'XML contains show_apk_downloads 1.');

        // Verify fresh GET read matches saved state
        $freshRead = $dispatch(new Request('GET', '/admin/download-settings'))->payload['data'];
        $check($freshRead === $saved, 'Fresh GET matches saved state.');

        // ==============================================================
        // 6. Audit Logging Verification
        // ==============================================================
        $logPath = $root . '/includes/logs/backend.jsonl';
        $check(file_exists($logPath), 'Backend log file exists.');
        $logContent = file_get_contents($logPath);
        $check(strpos($logContent, 'downloads.settings') !== false, 'Audit log records downloads.settings.');
        $check(strpos($logContent, 'owner') !== false, 'Audit log records administrator username.');

        // ==============================================================
        // 7. Simulated Concurrent Admin Race Condition
        // ==============================================================
        // Admin A and Admin B read same initial revision
        $initialRevision = $freshRead['revision'];

        // Admin A updates settings
        $bodyAdminA = [
            'active' => true,
            'show_client_downloads' => false,
            'show_patch_downloads' => false,
            'show_tool_downloads' => false,
            'show_apk_downloads' => false,
            'revision' => $initialRevision,
            'csrf_token' => 'omni_token_xyz987',
        ];
        $resA = $dispatch(new Request('PUT', '/admin/download-settings', $bodyAdminA));
        $check($resA->payload['data']['show_client_downloads'] === false, 'Admin A update succeeded.');

        // Admin B submits with now-stale revision
        $bodyAdminB = [
            'active' => true,
            'show_client_downloads' => true,
            'show_patch_downloads' => true,
            'show_tool_downloads' => true,
            'show_apk_downloads' => true,
            'revision' => $initialRevision,
            'csrf_token' => 'omni_token_xyz987',
        ];
        $rejectedB = false;
        try {
            $dispatch(new Request('PUT', '/admin/download-settings', $bodyAdminB));
        } catch (HttpException $e) {
            $rejectedB = ($e->status === 422);
        }
        $check($rejectedB, 'Admin B concurrent submission rejected with 422 due to stale revision.');

        // Confirm Admin A settings remain intact
        $currentXml = file_get_contents($xmlPath);
        $check(strpos($currentXml, '<show_client_downloads>0</show_client_downloads>') !== false, 'Admin A settings preserved against race condition.');

        // ==============================================================
        // 8. Legacy Caller Migration (admincp/modules/mconfig/downloads.php)
        // ==============================================================
        $legacyModuleSource = file_get_contents(dirname(__DIR__, 3) . '/admincp/modules/mconfig/downloads.php');
        $check(strpos($legacyModuleSource, 'downloadSettings()->snapshot()') !== false, 'mconfig/downloads.php reads from downloadSettings snapshot.');
        $check(strpos($legacyModuleSource, 'download_settings_revision') !== false, 'mconfig/downloads.php includes download_settings_revision hidden field.');
        $check(strpos($legacyModuleSource, "commands()->dispatch(new \\WebEngine\\Backend\\Http\\Request('PUT','/admin/download-settings'") !== false, 'mconfig/downloads.php delegates saves to PUT /admin/download-settings command.');

        // Test direct execution of delegated command as performed by saveChanges()
        $_SESSION = $owner;
        $delegatedResp = $sdk->commands()->dispatch(new Request('PUT', '/admin/download-settings', [
            'active' => true,
            'show_client_downloads' => true,
            'show_patch_downloads' => false,
            'show_tool_downloads' => true,
            'show_apk_downloads' => true,
            'revision' => $resA->payload['data']['revision'],
            'csrf_token' => 'omni_token_xyz987',
        ]));
        $check($delegatedResp->payload['data']['show_client_downloads'] === true, 'Delegated save successfully updated show_client_downloads to true.');
        $check($delegatedResp->payload['data']['show_apk_downloads'] === true, 'Delegated save successfully updated show_apk_downloads to true.');
        $check($delegatedResp->payload['data']['show_tool_downloads'] === true, 'Delegated save successfully updated show_tool_downloads to true.');

        $afterLegacyXml = file_get_contents($xmlPath);
        $check(strpos($afterLegacyXml, '<show_client_downloads>1</show_client_downloads>') !== false, 'Disk XML contains show_client_downloads 1.');
        $check(strpos($afterLegacyXml, '<show_apk_downloads>1</show_apk_downloads>') !== false, 'Disk XML contains show_apk_downloads 1.');

    } finally {
        $_SESSION = $session;
        RequestContext::restore($context);
        $remove($root);
    }
};
