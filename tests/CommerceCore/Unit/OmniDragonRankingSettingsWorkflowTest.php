<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Http\Exception as HttpException;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Modules\SystemModule;
use WebEngine\Backend\Omniversal\OmniversalSdk;
use WebEngine\Backend\Omniversal\RankingSettings;
use WebEngine\Backend\Support\RequestContext;

return static function(callable $check, callable $throws): void {
    $root = sys_get_temp_dir() . '/omni-ranking-settings-' . bin2hex(random_bytes(6));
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

        // Initial sample newrankings.xml with custom extension tag
        $xmlPath = $root . '/includes/config/modules/newrankings.xml';
        file_put_contents($xmlPath, "<?xml version=\"1.0\" encoding=\"ISO-8859-1\"?>\n<settings>\n\t<active>1</active>\n\t<default_ranking>top-resets</default_ranking>\n\t<extension>keep-custom-node</extension>\n</settings>\n");

        $kernel = new Kernel($root, $repo);
        $kernel->services()->replace('connections', static function() {
            throw new LogicException('Ranking settings workflow must not resolve database connections.');
        });

        (new SystemModule())->register($kernel);
        $sdk = $kernel->omniversalSdk();

        // ==============================================================
        // 1. Lazy SDK Gateway & Architecture
        // ==============================================================
        $check($sdk->rankingSettings() === $sdk->rankingSettings(), 'rankingSettings resolves lazily and is memoized.');
        $arch = $sdk->architecture();
        $check($arch['gateways']['ranking_settings']['configured'], 'Ranking settings gateway is marked configured in architecture.');
        $check($arch['gateways']['ranking_settings']['resolved'], 'Ranking settings gateway is marked resolved after resolution.');

        $unused = static function() { throw new LogicException('Unexpected call.'); };
        $throws(static function() use ($unused) {
            (new OmniversalSdk($unused, $unused))->rankingSettings();
        }, 'Older SDK constructors without rankingSettingsFactory fail closed.', LogicException::class);

        $throws(static function() use ($unused) {
            (new OmniversalSdk($unused, $unused, null, null, null, null, null, null, null, null, null, null, static function() { return new stdClass(); }))->rankingSettings();
        }, 'Invalid rankingSettingsFactory contract fails closed.', LogicException::class);

        // ==============================================================
        // 2. Snapshot Projection & Field Minimization
        // ==============================================================
        $snapshot = $sdk->rankingSettings()->snapshot();
        $check(isset($snapshot['active'], $snapshot['default_ranking'], $snapshot['revision']), 'Snapshot has all allowlisted keys.');
        $check($snapshot['active'] === true, 'Default active is true.');
        $check($snapshot['default_ranking'] === 'top-resets', 'Default default_ranking is top-resets.');
        $check(is_string($snapshot['revision']) && strlen($snapshot['revision']) === 64 && ctype_xdigit($snapshot['revision']), 'Revision is a 64-character sha256 hex string.');
        $check($snapshot['revision'] === hash_file('sha256', $xmlPath), 'Snapshot revision matches file sha256.');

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
            'csrf_token' => 'omni_token_rnk123',
        ];
        $moderator = array_replace($owner, ['username' => 'moderator', 'admincp_verified_user' => 'moderator']);

        // Negative GET authorization
        $_SESSION = [];
        $throws(static function() use ($dispatch): void {
            $dispatch(new Request('GET', '/admin/ranking-settings'));
        }, 'Anonymous GET denied.', HttpException::class);

        $_SESSION = $moderator;
        $throws(static function() use ($dispatch): void {
            $dispatch(new Request('GET', '/admin/ranking-settings'));
        }, 'Moderator GET denied (owner-only).', HttpException::class);

        // Authorized GET
        $_SESSION = $owner;
        $getResp = $dispatch(new Request('GET', '/admin/ranking-settings'));
        $check($getResp->payload['data'] === $snapshot, 'Authorized GET matches snapshot.');

        // Negative PUT authorization & guards
        $body = [
            'active' => true,
            'default_ranking' => 'top-grandresets',
            'revision' => $snapshot['revision'],
            'csrf_token' => 'omni_token_rnk123',
            'allowed_choices' => [
                '' => 'Overview (ranking cards)',
                'top-resets' => 'Top Resets',
                'top-grandresets' => 'Top Grand Resets',
            ],
        ];

        $denied = static function(array $identity, array $data, int $status, string $label) use ($check, $dispatch, $xmlPath): void {
            $_SESSION = $identity;
            $before = file_get_contents($xmlPath);
            try {
                $dispatch(new Request('PUT', '/admin/ranking-settings', $data));
                $check(false, $label);
            } catch(HttpException $e) {
                $check($e->status === $status, $label . ' returned ' . $e->status);
            }
            $check(file_get_contents($xmlPath) === $before, $label . ' leaves XML configuration untouched.');
        };

        $denied([], $body, 401, 'Anonymous PUT denied.');
        $denied($moderator, $body, 403, 'Moderator PUT denied (owner-only).');
        $denied(array_replace($owner, ['admincp_verified_at' => time() - (\WebEngine\Backend\Security\AdminElevation::LIFETIME + 1)]), $body, 403, 'Expired elevation denied.');
        $denied(array_replace($owner, ['admincp_bound_ip' => '10.0.0.88']), $body, 401, 'Bound IP mismatch denied.');
        $denied($owner, array_replace($body, ['csrf_token' => 'invalid_csrf']), 419, 'Invalid CSRF denied.');

        // ==============================================================
        // 4. Domain Validation & Stale Revision Conflict
        // ==============================================================
        $denied($owner, array_replace($body, ['active' => 'not-a-bool']), 422, 'Invalid boolean active rejected.');
        $denied($owner, array_replace($body, ['default_ranking' => 'bad/slug/with/slashes']), 422, 'Malformed slug rejected.');
        $denied($owner, array_replace($body, ['default_ranking' => 'unavailable-choice']), 422, 'Unavailable choice rejected.');

        $staleBody = array_replace($body, ['revision' => str_repeat('d', 64)]);
        $denied($owner, $staleBody, 422, 'Stale revision conflict rejected.');

        // ==============================================================
        // 5. Successful Update, Node Preservation & Atomic Concurrency
        // ==============================================================
        $_SESSION = $owner;
        $response = $dispatch(new Request('PUT', '/admin/ranking-settings', $body));
        $saved = $response->payload['data'];

        $check($saved['active'] === true, 'Updated active is true.');
        $check($saved['default_ranking'] === 'top-grandresets', 'Updated default_ranking is top-grandresets.');
        $check($saved['revision'] !== $snapshot['revision'], 'Update returns fresh revision hash.');

        // Verify raw XML on disk preserves custom extension node
        $rawXml = file_get_contents($xmlPath);
        $check(strpos($rawXml, '<active>1</active>') !== false, 'XML contains active 1.');
        $check(strpos($rawXml, '<default_ranking>top-grandresets</default_ranking>') !== false, 'XML contains default_ranking top-grandresets.');
        $check(strpos($rawXml, '<extension>keep-custom-node</extension>') !== false, 'XML preserves unrelated custom XML node.');

        // Verify fresh GET read matches saved state
        $freshRead = $dispatch(new Request('GET', '/admin/ranking-settings'))->payload['data'];
        $check($freshRead === $saved, 'Fresh GET matches saved state.');

        // ==============================================================
        // 6. Audit Logging Verification
        // ==============================================================
        $logPath = $root . '/includes/logs/backend.jsonl';
        $check(file_exists($logPath), 'Backend log file exists.');
        $logContent = file_get_contents($logPath);
        $check(strpos($logContent, 'rankings.settings') !== false, 'Audit log records rankings.settings.');
        $check(strpos($logContent, 'owner') !== false, 'Audit log records administrator username.');

        // ==============================================================
        // 7. Simulated Concurrent Admin Race Condition
        // ==============================================================
        $initialRevision = $freshRead['revision'];

        // Admin A updates default_ranking to empty (Overview)
        $bodyAdminA = [
            'active' => true,
            'default_ranking' => '',
            'revision' => $initialRevision,
            'csrf_token' => 'omni_token_rnk123',
        ];
        $resA = $dispatch(new Request('PUT', '/admin/ranking-settings', $bodyAdminA));
        $check($resA->payload['data']['default_ranking'] === '', 'Admin A updated default_ranking to Overview.');

        // Admin B submits with now-stale revision
        $bodyAdminB = [
            'active' => false,
            'default_ranking' => 'top-resets',
            'revision' => $initialRevision,
            'csrf_token' => 'omni_token_rnk123',
        ];
        $rejectedB = false;
        try {
            $dispatch(new Request('PUT', '/admin/ranking-settings', $bodyAdminB));
        } catch (HttpException $e) {
            $rejectedB = ($e->status === 422);
        }
        $check($rejectedB, 'Admin B concurrent submission rejected with 422 due to stale revision.');

        // Confirm Admin A settings remain intact
        $currentXml = file_get_contents($xmlPath);
        $check(strpos($currentXml, '<default_ranking></default_ranking>') !== false || strpos($currentXml, '<default_ranking/>') !== false, 'Admin A overview selection preserved.');

        // ==============================================================
        // 8. Legacy Caller Migration Verification
        // ==============================================================
        $mconfigSource = file_get_contents(dirname(__DIR__, 3) . '/admincp/modules/mconfig/newrankings.php');
        $check(strpos($mconfigSource, 'rankingSettings()->snapshot()') !== false, 'mconfig/newrankings.php reads from rankingSettings snapshot.');

        $incSource = file_get_contents(dirname(__DIR__, 3) . '/admincp/inc/ranking-settings.php');
        $check(strpos($incSource, "commands()->dispatch(new \\WebEngine\\Backend\\Http\\Request('PUT','/admin/ranking-settings'") !== false, 'admincp/inc/ranking-settings.php delegates saves to PUT /admin/ranking-settings command.');

        // Test direct execution of delegated command as performed by admincp_save_ranking_settings
        $_SESSION = $owner;
        $delegatedResp = $sdk->commands()->dispatch(new Request('PUT', '/admin/ranking-settings', [
            'active' => true,
            'default_ranking' => 'top-resets',
            'revision' => $resA->payload['data']['revision'],
            'csrf_token' => 'omni_token_rnk123',
            'allowed_choices' => ['' => 'Overview', 'top-resets' => 'Top Resets'],
        ]));
        $check($delegatedResp->payload['data']['default_ranking'] === 'top-resets', 'Delegated save successfully updated default_ranking to top-resets.');

        $afterLegacyXml = file_get_contents($xmlPath);
        $check(strpos($afterLegacyXml, '<default_ranking>top-resets</default_ranking>') !== false, 'Disk XML contains default_ranking top-resets.');
        $check(strpos($afterLegacyXml, '<extension>keep-custom-node</extension>') !== false, 'Disk XML still preserves custom extension node.');

    } finally {
        $_SESSION = $session;
        RequestContext::restore($context);
        $remove($root);
    }
};

