<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Http\Exception as HttpException;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Modules\SystemModule;
use WebEngine\Backend\Omniversal\EmailSettings;
use WebEngine\Backend\Omniversal\OmniversalSdk;
use WebEngine\Backend\Support\RequestContext;

return static function(callable $check, callable $throws): void {
    $root = sys_get_temp_dir() . '/omni-email-settings-' . bin2hex(random_bytes(6));
    mkdir($root);
    mkdir($root . '/includes/logs', 0700, true);
    mkdir($root . '/includes/config', 0700, true);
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

        // Initial sample email.xml with existing password and email templates
        $xmlPath = $root . '/includes/config/email.xml';
        file_put_contents($xmlPath, "<?xml version=\"1.0\" encoding=\"ISO-8859-1\"?>\n<settings>\n\t<active>1</active>\n\t<send_from>noreply@zendamu.invalid</send_from>\n\t<send_name>ZendaMu</send_name>\n\t<smtp_active>1</smtp_active>\n\t<smtp_host>smtp.relay.invalid</smtp_host>\n\t<smtp_port>587</smtp_port>\n\t<smtp_user>mu_user</smtp_user>\n\t<smtp_pass>initial_secret_pass</smtp_pass>\n\t<email_templates>\n\t\t<template>\n\t\t\t<subject>{SERVER_NAME} Welcome!</subject>\n\t\t\t<filename>WELCOME_EMAIL</filename>\n\t\t</template>\n\t</email_templates>\n</settings>\n");

        $kernel = new Kernel($root, $repo);
        $kernel->services()->replace('connections', static function() {
            throw new LogicException('Email settings workflow must not resolve database connections.');
        });

        (new SystemModule())->register($kernel);
        $sdk = $kernel->omniversalSdk();

        // ==============================================================
        // 1. Lazy SDK Gateway & Architecture
        // ==============================================================
        $check($sdk->emailSettings() === $sdk->emailSettings(), 'emailSettings resolves lazily and is memoized.');
        $arch = $sdk->architecture();
        $check($arch['gateways']['email_settings']['configured'], 'Email settings gateway is marked configured in architecture.');
        $check($arch['gateways']['email_settings']['resolved'], 'Email settings gateway is marked resolved after resolution.');

        $unused = static function() { throw new LogicException('Unexpected call.'); };
        $throws(static function() use ($unused) {
            (new OmniversalSdk($unused, $unused))->emailSettings();
        }, 'Older SDK constructors without emailSettingsFactory fail closed.', LogicException::class);

        $throws(static function() use ($unused) {
            (new OmniversalSdk($unused, $unused, null, null, null, null, null, null, null, null, null, null, null, static function() { return new stdClass(); }))->emailSettings();
        }, 'Invalid emailSettingsFactory contract fails closed.', LogicException::class);

        // ==============================================================
        // 2. Snapshot Projection & Credential Protection
        // ==============================================================
        $snapshot = $sdk->emailSettings()->snapshot();
        $check(isset($snapshot['active'], $snapshot['send_from'], $snapshot['send_name'], $snapshot['smtp_active'], $snapshot['smtp_host'], $snapshot['smtp_port'], $snapshot['smtp_user'], $snapshot['smtp_pass_configured'], $snapshot['revision']), 'Snapshot has all allowlisted keys.');
        $check(!isset($snapshot['smtp_pass']), 'Snapshot never leaks raw smtp_pass credential.');
        $check($snapshot['active'] === true, 'Default active is true.');
        $check($snapshot['send_from'] === 'noreply@zendamu.invalid', 'send_from matches XML.');
        $check($snapshot['send_name'] === 'ZendaMu', 'send_name matches XML.');
        $check($snapshot['smtp_active'] === true, 'smtp_active is true.');
        $check($snapshot['smtp_host'] === 'smtp.relay.invalid', 'smtp_host matches XML.');
        $check($snapshot['smtp_port'] === 587, 'smtp_port is 587.');
        $check($snapshot['smtp_user'] === 'mu_user', 'smtp_user matches XML.');
        $check($snapshot['smtp_pass_configured'] === true, 'smtp_pass_configured is true when password exists.');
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
            'csrf_token' => 'omni_token_eml456',
        ];
        $moderator = array_replace($owner, ['username' => 'moderator', 'admincp_verified_user' => 'moderator']);

        // Negative GET authorization
        $_SESSION = [];
        $throws(static function() use ($dispatch): void {
            $dispatch(new Request('GET', '/admin/email-settings'));
        }, 'Anonymous GET denied.', HttpException::class);

        $_SESSION = $moderator;
        $throws(static function() use ($dispatch): void {
            $dispatch(new Request('GET', '/admin/email-settings'));
        }, 'Moderator GET denied (owner-only).', HttpException::class);

        // Authorized GET
        $_SESSION = $owner;
        $getResp = $dispatch(new Request('GET', '/admin/email-settings'));
        $check($getResp->payload['data'] === $snapshot, 'Authorized GET matches snapshot.');

        // Negative PUT authorization & guards
        $body = [
            'active' => true,
            'send_from' => 'admin@zendamu.invalid',
            'send_name' => 'ZendaMu Staff',
            'smtp_active' => true,
            'smtp_host' => 'smtp.updated.invalid',
            'smtp_port' => 465,
            'smtp_user' => 'new_user',
            'smtp_pass' => '', // Empty keeps saved password
            'clear_pass' => false,
            'revision' => $snapshot['revision'],
            'csrf_token' => 'omni_token_eml456',
        ];

        $denied = static function(array $identity, array $data, int $status, string $label) use ($check, $dispatch, $xmlPath): void {
            $_SESSION = $identity;
            $before = file_get_contents($xmlPath);
            try {
                $dispatch(new Request('PUT', '/admin/email-settings', $data));
                $check(false, $label);
            } catch(HttpException $e) {
                $check($e->status === $status, $label . ' returned ' . $e->status);
            }
            $check(file_get_contents($xmlPath) === $before, $label . ' leaves XML configuration untouched.');
        };

        $denied([], $body, 401, 'Anonymous PUT denied.');
        $denied($moderator, $body, 403, 'Moderator PUT denied (owner-only).');
        $denied(array_replace($owner, ['admincp_verified_at' => time() - (\WebEngine\Backend\Security\AdminElevation::LIFETIME + 1)]), $body, 403, 'Expired elevation denied.');
        $denied(array_replace($owner, ['admincp_bound_ip' => '10.0.0.77']), $body, 401, 'Bound IP mismatch denied.');
        $denied($owner, array_replace($body, ['csrf_token' => 'invalid_csrf']), 419, 'Invalid CSRF denied.');

        // ==============================================================
        // 4. Domain Bounds & Input Validation
        // ==============================================================
        $denied($owner, array_replace($body, ['smtp_port' => 0]), 422, 'Port 0 rejected.');
        $denied($owner, array_replace($body, ['smtp_port' => 70000]), 422, 'Port 70000 rejected.');
        $denied($owner, array_replace($body, ['send_from' => 'not-an-email']), 422, 'Invalid sender email rejected.');

        $staleBody = array_replace($body, ['revision' => str_repeat('c', 64)]);
        $denied($owner, $staleBody, 422, 'Stale revision conflict rejected.');

        // ==============================================================
        // 5. Successful Update, Password Preservation & Template Retention
        // ==============================================================
        $_SESSION = $owner;
        // 5a. Update fields while keeping existing password
        $response1 = $dispatch(new Request('PUT', '/admin/email-settings', $body));
        $saved1 = $response1->payload['data'];

        $check($saved1['send_from'] === 'admin@zendamu.invalid', 'Updated send_from.');
        $check($saved1['smtp_host'] === 'smtp.updated.invalid', 'Updated smtp_host.');
        $check($saved1['smtp_port'] === 465, 'Updated smtp_port to 465.');
        $check($saved1['smtp_pass_configured'] === true, 'smtp_pass_configured remains true.');
        $check($saved1['revision'] !== $snapshot['revision'], 'Revision updated.');

        // Verify raw XML on disk preserves initial password and email templates
        $rawXml1 = file_get_contents($xmlPath);
        $check(strpos($rawXml1, '<smtp_pass>initial_secret_pass</smtp_pass>') !== false, 'Initial secret password preserved when empty pass submitted.');
        $check(strpos($rawXml1, '<email_templates>') !== false && strpos($rawXml1, '<filename>WELCOME_EMAIL</filename>') !== false, 'Custom email_templates XML elements preserved.');

        // 5b. Update password explicitly
        $bodyWithNewPass = array_replace($body, [
            'revision' => $saved1['revision'],
            'smtp_pass' => 'super_new_secret_123',
        ]);
        $response2 = $dispatch(new Request('PUT', '/admin/email-settings', $bodyWithNewPass));
        $saved2 = $response2->payload['data'];
        $check($saved2['smtp_pass_configured'] === true, 'smtp_pass_configured is true after new pass.');

        $rawXml2 = file_get_contents($xmlPath);
        $check(strpos($rawXml2, '<smtp_pass>super_new_secret_123</smtp_pass>') !== false, 'New password written to disk.');

        // 5c. Clear password explicitly
        $bodyClearPass = array_replace($body, [
            'revision' => $saved2['revision'],
            'smtp_pass' => '',
            'clear_pass' => true,
        ]);
        $response3 = $dispatch(new Request('PUT', '/admin/email-settings', $bodyClearPass));
        $saved3 = $response3->payload['data'];
        $check($saved3['smtp_pass_configured'] === false, 'smtp_pass_configured is false after clearing.');

        $rawXml3 = file_get_contents($xmlPath);
        $check(strpos($rawXml3, '<smtp_pass></smtp_pass>') !== false || strpos($rawXml3, '<smtp_pass/>') !== false, 'Password cleared on disk.');

        // ==============================================================
        // 6. Audit Logging Verification & Password Minimization
        // ==============================================================
        $logPath = $root . '/includes/logs/backend.jsonl';
        $check(file_exists($logPath), 'Backend log file exists.');
        $logContent = file_get_contents($logPath);
        $check(strpos($logContent, 'email.settings') !== false, 'Audit log records email.settings.');
        $check(strpos($logContent, 'owner') !== false, 'Audit log records administrator username.');
        // OWASP Minimization invariant: Password must NEVER appear in logs
        $check(strpos($logContent, 'super_new_secret_123') === false, 'Sensitive password is NEVER recorded in audit log.');
        $check(strpos($logContent, 'initial_secret_pass') === false, 'Initial password is NEVER recorded in audit log.');

        // ==============================================================
        // 7. Simulated Concurrent Admin Race Condition
        // ==============================================================
        $initialRevision = $saved3['revision'];

        // Admin A updates send_name
        $bodyAdminA = array_replace($body, [
            'send_name' => 'Admin A Name',
            'revision' => $initialRevision,
        ]);
        $resA = $dispatch(new Request('PUT', '/admin/email-settings', $bodyAdminA));
        $check($resA->payload['data']['send_name'] === 'Admin A Name', 'Admin A update succeeded.');

        // Admin B submits with now-stale revision
        $bodyAdminB = array_replace($body, [
            'send_name' => 'Admin B Conflict',
            'revision' => $initialRevision,
        ]);
        $rejectedB = false;
        try {
            $dispatch(new Request('PUT', '/admin/email-settings', $bodyAdminB));
        } catch (HttpException $e) {
            $rejectedB = ($e->status === 422);
        }
        $check($rejectedB, 'Admin B concurrent submission rejected with 422 due to stale revision.');

        // ==============================================================
        // 8. Legacy Caller Migration Verification (mconfig/email.php)
        // ==============================================================
        $legacyModuleSource = file_get_contents(dirname(__DIR__, 3) . '/admincp/modules/mconfig/email.php');
        $check(strpos($legacyModuleSource, 'emailSettings()->snapshot()') !== false, 'mconfig/email.php reads from emailSettings snapshot.');
        $check(strpos($legacyModuleSource, 'email_settings_revision') !== false, 'mconfig/email.php includes email_settings_revision hidden field.');
        $check(strpos($legacyModuleSource, "commands()->dispatch(new \\WebEngine\\Backend\\Http\\Request('PUT', '/admin/email-settings'") !== false, 'mconfig/email.php delegates saves to PUT /admin/email-settings command.');

        // Test direct execution of delegated command as performed by saveChanges()
        $_SESSION = $owner;
        $delegatedResp = $sdk->commands()->dispatch(new Request('PUT', '/admin/email-settings', [
            'active' => true,
            'send_from' => 'delegated@zendamu.invalid',
            'send_name' => 'Delegated Sender',
            'smtp_active' => true,
            'smtp_host' => 'smtp.delegated.invalid',
            'smtp_port' => 2525,
            'smtp_user' => 'delegated_user',
            'smtp_pass' => '',
            'clear_pass' => false,
            'revision' => $resA->payload['data']['revision'],
            'csrf_token' => 'omni_token_eml456',
        ]));
        $check($delegatedResp->payload['data']['send_from'] === 'delegated@zendamu.invalid', 'Delegated save successfully updated send_from.');
        $check($delegatedResp->payload['data']['smtp_port'] === 2525, 'Delegated save successfully updated smtp_port.');

        $afterLegacyXml = file_get_contents($xmlPath);
        $check(strpos($afterLegacyXml, '<send_from>delegated@zendamu.invalid</send_from>') !== false, 'Disk XML contains delegated send_from.');
        $check(strpos($afterLegacyXml, '<smtp_port>2525</smtp_port>') !== false, 'Disk XML contains delegated smtp_port 2525.');

    } finally {
        $_SESSION = $session;
        RequestContext::restore($context);
        $remove($root);
    }
};

