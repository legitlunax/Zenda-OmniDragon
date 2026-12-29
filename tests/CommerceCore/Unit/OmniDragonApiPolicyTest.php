<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Http\Exception as HttpException;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Modules\SystemModule;
use WebEngine\Backend\Omniversal\OmniversalSdk;

return static function(callable $check, callable $throws): void {
    $root = sys_get_temp_dir().'/omni-policy-'.bin2hex(random_bytes(6));
    mkdir($root);
    mkdir($root.'/includes/logs', 0700, true);
    $session = $_SESSION ?? [];
    $context = \WebEngine\Backend\Support\RequestContext::current();
    $remove = static function(string $path) use (&$remove): void {
        foreach (new DirectoryIterator($path) as $file) {
            if ($file->isDot()) continue;
            if ($file->isDir()) $remove($file->getPathname()); else unlink($file->getPathname());
        }
        rmdir($path);
    };
    try {
        $repo = new Repository($root);
        $repo->save('webengine', ['admins'=>['owner'=>100, 'moderator'=>10]]);
        $repo->save('backend', ['modules'=>['disabled'=>['fixture']], 'api'=>['future'=>'kept'], 'unrelated_secret'=>'not-for-api']);
        $kernel = new Kernel($root, $repo);
        $kernel->services()->replace('connections', static function() { throw new LogicException('Policy must not resolve persistence.'); });
        (new SystemModule())->register($kernel);
        $sdk = $kernel->omniversalSdk();
        $check($sdk === $kernel->universalSdk(), 'Canonical and legacy SDK share the policy service.');
        $check($sdk->apiPolicy() === $sdk->apiPolicy(), 'Policy resolves lazily once per SDK.');
        $policy = $sdk->apiPolicy();
        $snapshot = $policy->snapshot();
        $check($snapshot['api']['enabled'] && $snapshot['api']['max_body_bytes'] === 1048576, 'Snapshot supplies default limits.');
        $check(!isset($snapshot['unrelated_secret'], $snapshot['modules'], $snapshot['api']['future']), 'Snapshot only exposes policy allowlist.');
        $unused = static function() { throw new LogicException('Unexpected data resolution.'); };
        $throws(static function() use ($unused) { (new OmniversalSdk($unused, $unused))->apiPolicy(); }, 'Older constructors remain valid but unconfigured policy fails closed.', LogicException::class);
        $throws(static function() use ($unused) { (new OmniversalSdk($unused, $unused, null, null, null, null, null, static function() { return new stdClass(); }))->apiPolicy(); }, 'Invalid policy factory fails closed.', LogicException::class);
        $body = ['enabled'=>false, 'max_body_bytes'=>2048, 'requests_per_minute'=>30, 'shared_connections'=>true,
            'trusted_proxies'=>['127.0.0.1', '::1', '127.0.0.1'], 'revision'=>$snapshot['revision'], 'csrf_token'=>'fixture-token'];
        $owner = ['valid'=>true, 'userid'=>1, 'username'=>'owner', 'timeout'=>time(), 'admincp_rotated'=>true,
            'admincp_verified_at'=>time(), 'admincp_verified_user'=>'owner', 'csrf_token'=>'fixture-token', 'admincp_bound_ip'=>'127.0.0.1'];
        $dispatch = static function(array $data) use ($sdk) { return $sdk->commands()->dispatch(new Request('PUT', '/admin/api-policy', $data)); };
        $denied = static function(array $identity, array $data, int $status, string $label) use ($check, $dispatch, $root): void {
            $_SESSION = $identity;
            $before = file_get_contents($root.'/backend.json');
            try { $dispatch($data); $check(false, $label); }
            catch (HttpException $error) { $check($error->status === $status, $label); }
            $check(file_get_contents($root.'/backend.json') === $before, $label.' leaves configuration unchanged.');
        };
        $denied([], $body, 401, 'Anonymous API policy writes are denied.');
        $moderator = array_replace($owner, ['username'=>'moderator', 'admincp_verified_user'=>'moderator']);
        $denied($moderator, $body, 403, 'Non-owner administrator writes are denied.');
        $denied(array_replace($owner, ['admincp_verified_at' => time() - (\WebEngine\Backend\Security\AdminElevation::LIFETIME + 1)]), $body, 403, 'Expired elevation is denied.');
        $denied(array_replace($owner, ['admincp_bound_ip'=>'192.0.2.1']), $body, 401, 'Bound IP changes are denied.');
        $denied($owner, array_replace($body, ['csrf_token'=>'wrong']), 419, 'Invalid CSRF is denied.');
        foreach ([['max_body_bytes'=>1023], ['requests_per_minute'=>100001], ['trusted_proxies'=>['bad']], ['trusted_proxies'=>array_fill(0,101,'::1')], ['trusted_proxies'=>['key'=>'::1']], ['enabled'=>'yes'], ['revision'=>'invalid']] as $invalid) {
            $denied($owner, array_replace($body, $invalid), 422, 'Invalid policy input is rejected.');
        }
        $_SESSION = $owner;
        $saved = $dispatch($body)->payload['data'];
        $check(!$saved['api']['enabled'] && $saved['database']['shared_connections'], 'Guarded API writes use typed SDK policy.');
        $check($saved['security']['trusted_proxies'] === ['127.0.0.1', '::1'], 'Valid IPv4/IPv6 proxies are deduplicated.');
        $check($saved['revision'] !== $snapshot['revision'] && $saved['applies'] === 'next request', 'Successful save returns new revision and activation timing.');
        $stored = $repo->json('backend');
        $check($stored['modules']['disabled'] === ['fixture'] && $stored['api']['future'] === 'kept' && $stored['unrelated_secret'] === 'not-for-api', 'Writes preserve unrelated module settings and unknown keys.');
        $denied($owner, $body, 422, 'Stale updates fail without overwriting newer policy.');
        $_SESSION = $owner;
        $read = $sdk->commands()->dispatch(new Request('GET', '/admin/api-policy'))->payload['data'];
        $check($read === $saved, 'Guarded read matches saved policy without checking databases.');
        $body['revision'] = $saved['revision']; $body['trusted_proxies'] = []; $body['enabled'] = true;
        $saved = $dispatch($body)->payload['data'];
        $check($saved['security']['trusted_proxies'] === [] && $saved['api']['enabled'], 'Native command boundary can re-enable disabled API and clear proxy list.');
        $audit = file_get_contents($root.'/includes/logs/backend.jsonl');
        $check(substr_count($audit, 'backend.settings') === 2 && strpos($audit, 'not-for-api') === false, 'Only successful saves are audited without unrelated secrets.');
        $source = file_get_contents(dirname(__DIR__,3).'/admincp/modules/backend.php');
        $check(strpos($source, "commands()->dispatch(new \\WebEngine\\Backend\\Http\\Request('PUT', '/admin/api-policy'") !== false && strpos($source, 'name="api_policy_revision"') !== false, 'Native Control Center submits through guarded policy command with revision.');
    } finally {
        $_SESSION = $session;
        \WebEngine\Backend\Support\RequestContext::restore($context);
        $remove($root);
    }
};