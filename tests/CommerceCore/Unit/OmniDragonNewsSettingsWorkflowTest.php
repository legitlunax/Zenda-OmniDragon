<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Http\Exception as HttpException;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Modules\SystemModule;
use WebEngine\Backend\Omniversal\NewsSettings;
use WebEngine\Backend\Omniversal\OmniversalSdk;
use WebEngine\Backend\Support\RequestContext;

return static function(callable $check, callable $throws): void {
    $root = sys_get_temp_dir().'/omni-news-settings-'.bin2hex(random_bytes(6));
    mkdir($root);
    mkdir($root.'/includes/logs', 0700, true);
    mkdir($root.'/includes/config/modules', 0700, true);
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
        $repo = new Repository($root.'/includes/config');
        $repo->save('webengine', ['admins'=>['owner'=>100, 'moderator'=>10]]);
        $repo->save('backend', ['modules'=>['disabled'=>[]]]);

        // Initial sample news.xml
        $xmlPath = $root.'/includes/config/modules/news.xml';
        file_put_contents($xmlPath, "<?xml version=\"1.0\" encoding=\"ISO-8859-1\"?>\n<settings>\n\t<active>1</active>\n\t<news_expanded>5</news_expanded>\n\t<news_list_limit>20</news_list_limit>\n\t<news_short>0</news_short>\n\t<news_short_char_limit>100</news_short_char_limit>\n</settings>\n");

        $kernel = new Kernel($root, $repo);
        $kernel->services()->replace('connections', static function() {
            throw new LogicException('News settings workflow must not resolve database connections.');
        });

        (new SystemModule())->register($kernel);
        $sdk = $kernel->omniversalSdk();

        // 1. Lazy SDK Gateway & Architecture
        $check($sdk->newsSettings() === $sdk->newsSettings(), 'newsSettings resolves lazily and is memoized.');
        $arch = $sdk->architecture();
        $check($arch['gateways']['news_settings']['configured'], 'News settings gateway is marked configured in architecture.');
        $check($arch['gateways']['news_settings']['resolved'], 'News settings gateway is marked resolved after resolution.');

        $unused = static function() { throw new LogicException('Unexpected call.'); };
        $throws(static function() use ($unused) {
            (new OmniversalSdk($unused, $unused))->newsSettings();
        }, 'Older SDK constructors without newsSettingsFactory fail closed.', LogicException::class);

        $throws(static function() use ($unused) {
            (new OmniversalSdk($unused, $unused, null, null, null, null, null, null, null, null, static function() { return new stdClass(); }))->newsSettings();
        }, 'Invalid newsSettingsFactory contract fails closed.', LogicException::class);

        // 2. Allowlisted Snapshot Projection
        $snapshot = $sdk->newsSettings()->snapshot();
        $check($snapshot['active'] === true, 'Snapshot projects active boolean true.');
        $check($snapshot['news_expanded'] === 5, 'Snapshot projects news_expanded integer.');
        $check($snapshot['news_list_limit'] === 20, 'Snapshot projects news_list_limit integer.');
        $check($snapshot['news_short'] === false, 'Snapshot projects news_short boolean false.');
        $check($snapshot['news_short_char_limit'] === 100, 'Snapshot projects news_short_char_limit integer.');
        $check(is_string($snapshot['revision']) && strlen($snapshot['revision']) === 64, 'Snapshot provides 64-character sha256 revision token.');

        // Test missing file fallback
        $missingSettings = new NewsSettings($repo, $kernel->logger(), $root.'/nonexistent.xml');
        $missingSnap = $missingSettings->snapshot();
        $check($missingSnap['active'] === true && $missingSnap['news_list_limit'] === 20, 'Missing file falls back cleanly to defaults.');

        // 3. Command Gateway & API Authorization
        $token = str_repeat('c', 64);
        $owner = [
            'valid'=>true, 'userid'=>1, 'username'=>'owner', 'timeout'=>time(),
            'admincp_rotated'=>true, 'admincp_verified_at'=>time(), 'admincp_verified_user'=>'owner',
            'csrf_token'=>$token, 'admincp_bound_ip'=>'127.0.0.1'
        ];
        $moderator = array_replace($owner, ['username'=>'moderator', 'admincp_verified_user'=>'moderator']);

        $body = [
            'active' => false,
            'news_expanded' => 3,
            'news_list_limit' => 15,
            'news_short' => true,
            'news_short_char_limit' => 150,
            'revision' => $snapshot['revision'],
            'csrf_token' => $token,
        ];

        $dispatch = static function(Request $request) use ($sdk) {
            return $sdk->commands()->dispatch($request);
        };

        // Negative GET authorization
        $_SESSION = [];
        try {
            $dispatch(new Request('GET', '/admin/news-settings'));
            $check(false, 'Anonymous GET /admin/news-settings must be rejected.');
        } catch(HttpException $e) { $check($e->status === 401, 'Anonymous GET rejected with 401.'); }

        $_SESSION = $moderator;
        try {
            $dispatch(new Request('GET', '/admin/news-settings'));
            $check(false, 'Moderator GET /admin/news-settings must be rejected.');
        } catch(HttpException $e) { $check($e->status === 403, 'Moderator GET rejected with 403 (owner-only).'); }

        // Negative PUT authorization & guards
        $denied = static function(array $identity, array $data, int $status, string $label) use ($check, $dispatch, $xmlPath): void {
            $_SESSION = $identity;
            $before = file_get_contents($xmlPath);
            try {
                $dispatch(new Request('PUT', '/admin/news-settings', $data));
                $check(false, $label);
            } catch(HttpException $e) {
                $check($e->status === $status, $label.' returned '.$e->status);
            }
            $check(file_get_contents($xmlPath) === $before, $label.' leaves XML configuration untouched.');
        };

        $denied([], $body, 401, 'Anonymous PUT denied.');
        $denied($moderator, $body, 403, 'Moderator PUT denied (owner-only).');
        $denied(array_replace($owner, ['admincp_verified_at' => time() - (\WebEngine\Backend\Security\AdminElevation::LIFETIME + 1)]), $body, 403, 'Expired elevation denied.');
        $denied(array_replace($owner, ['admincp_bound_ip'=>'10.0.0.50']), $body, 401, 'Bound IP mismatch denied.');
        $denied($owner, array_replace($body, ['csrf_token'=>'invalid_token']), 419, 'Invalid CSRF denied.');

        // 4. Domain Validation
        foreach([
            ['news_expanded' => -1],
            ['news_expanded' => 101],
            ['news_list_limit' => 0],
            ['news_list_limit' => 101],
            ['news_short_char_limit' => 9],
            ['news_short_char_limit' => 2001],
            ['active' => 'not-a-bool'],
            ['revision' => 'not-a-hex-sha256'],
        ] as $invalidField) {
            $denied($owner, array_replace($body, $invalidField), 422, 'Invalid input rejected: '.key($invalidField));
        }

        // 5. Stale Revision Conflict Protection
        $staleBody = array_replace($body, ['revision' => str_repeat('f', 64)]);
        $denied($owner, $staleBody, 422, 'Stale revision conflict rejected.');

        // 6. Successful Update & Atomic Concurrency
        $_SESSION = $owner;
        $response = $dispatch(new Request('PUT', '/admin/news-settings', $body));
        $saved = $response->payload['data'];

        $check($saved['active'] === false, 'Updated active is false.');
        $check($saved['news_expanded'] === 3, 'Updated news_expanded is 3.');
        $check($saved['news_list_limit'] === 15, 'Updated news_list_limit is 15.');
        $check($saved['news_short'] === true, 'Updated news_short is true.');
        $check($saved['news_short_char_limit'] === 150, 'Updated news_short_char_limit is 150.');
        $check($saved['revision'] !== $snapshot['revision'], 'Update returns new revision hash.');

        // Check raw XML file content
        $rawXml = file_get_contents($xmlPath);
        $check(strpos($rawXml, '<active>0</active>') !== false, 'XML contains active 0.');
        $check(strpos($rawXml, '<news_expanded>3</news_expanded>') !== false, 'XML contains news_expanded 3.');
        $check(strpos($rawXml, '<news_list_limit>15</news_list_limit>') !== false, 'XML contains news_list_limit 15.');
        $check(strpos($rawXml, '<news_short>1</news_short>') !== false, 'XML contains news_short 1.');
        $check(strpos($rawXml, '<news_short_char_limit>150</news_short_char_limit>') !== false, 'XML contains news_short_char_limit 150.');

        // Check GET read matches saved state
        $freshRead = $dispatch(new Request('GET', '/admin/news-settings'))->payload['data'];
        $check($freshRead === $saved, 'Fresh GET matches saved state.');

        // Check audit logging
        $auditLog = file_get_contents($root.'/includes/logs/backend.jsonl');
        $check(strpos($auditLog, 'news.settings') !== false, 'Audit log records news.settings event.');
        $check(strpos($auditLog, '"actor":"owner"') !== false, 'Audit log records actor owner.');

        // 7. Concurrent Race Condition Simulation
        // Admin A and Admin B both start from $saved['revision'].
        // Admin A updates news_list_limit to 25.
        $adminABody = array_replace($body, ['revision'=>$saved['revision'], 'news_list_limit'=>25]);
        $savedA = $dispatch(new Request('PUT', '/admin/news-settings', $adminABody))->payload['data'];
        $check($savedA['news_list_limit'] === 25, 'Admin A update succeeds.');

        // Admin B attempts to submit with the now-stale revision from $saved.
        $adminBBody = array_replace($body, ['revision'=>$saved['revision'], 'news_list_limit'=>30]);
        $denied($owner, $adminBBody, 422, 'Admin B stale submission is rejected, preventing lost updates.');

        // Verify Admin A changes are intact
        $verified = $sdk->newsSettings()->snapshot();
        $check($verified['news_list_limit'] === 25, 'Admin A changes remain preserved.');

        // 8. Legacy Caller Verification
        $legacyModuleSource = file_get_contents(dirname(__DIR__, 3).'/admincp/modules/mconfig/news.php');
        $check(strpos($legacyModuleSource, 'newsSettings()->snapshot()') !== false, 'mconfig/news.php reads from newsSettings snapshot.');
        $check(strpos($legacyModuleSource, 'news_settings_revision') !== false, 'mconfig/news.php includes news_settings_revision hidden field.');
        $check(strpos($legacyModuleSource, "commands()->dispatch(new \\WebEngine\\Backend\\Http\\Request('PUT', '/admin/news-settings'") !== false, 'mconfig/news.php delegates saves to PUT /admin/news-settings command.');

    } finally {
        $_SESSION = $session;
        RequestContext::restore($context);
        $remove($root);
    }
};

