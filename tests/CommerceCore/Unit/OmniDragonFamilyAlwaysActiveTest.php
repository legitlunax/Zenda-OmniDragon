<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Http\Exception as HttpException;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Modules\FamilyChannelGuard;
use WebEngine\Backend\Modules\ModuleInterface;
use WebEngine\Backend\Modules\Registry;
use WebEngine\Backend\Modules\SystemModule;
use WebEngine\Backend\Support\RequestContext;

/**
 * Contract of the OmniDragon Family registry after the module lifecycle was removed:
 * a registered backend module is always active, it cannot be disabled, and the registry
 * stays a read-only projection of what is registered.
 */
return static function(callable $check, callable $throws): void {
    $root = sys_get_temp_dir() . '/omni-family-always-active-' . bin2hex(random_bytes(6));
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
        // A deployment may still carry the retired lifecycle lists. They must stay harmless.
        $repo->save('backend', ['modules' => ['disabled' => ['stale-svc'], 'draining' => ['stale-drain-svc'], 'legacy_disabled' => ['stale-legacy', 'usercp/reset']]]);

        $kernel = new Kernel($root, $repo);
        $kernel->services()->replace('connections', static function() {
            throw new LogicException('Family tests must not resolve database connections.');
        });

        $executed = [];
        $createModule = static function(string $id, bool $required, array $depends = []) use (&$executed): ModuleInterface {
            return new class($id, $required, $depends, $executed) implements ModuleInterface {
                private string $id;
                private bool $required;
                private array $depends;
                private $executed;

                public function __construct(string $id, bool $required, array $depends, array &$executed) {
                    $this->id = $id;
                    $this->required = $required;
                    $this->depends = $depends;
                    $this->executed = &$executed;
                }

                public function manifest(): array {
                    return [
                        'id' => $this->id,
                        'name' => ucfirst(str_replace('-', ' ', $this->id)),
                        'api_version' => 1,
                        'required' => $this->required,
                        'depends' => $this->depends,
                        'secret_key' => 'must-never-project',
                    ];
                }

                public function register(Kernel $kernel): void {
                    $this->executed[] = $this->id;
                }
            };
        };

        $registry = $kernel->modules();
        $registry->add($createModule('core', true, []));
        $registry->add($createModule('parent-svc', false, ['core']));
        $registry->add($createModule('child-svc', false, ['parent-svc']));
        $registry->add($createModule('standalone-svc', false, []));
        $registry->add($createModule('stale-svc', false, []));
        $registry->add($createModule('stale-drain-svc', false, []));

        // ==============================================================
        // 1. The lifecycle operation no longer exists
        // ==============================================================
        $check(!defined(Registry::class . '::STATES'), 'The registry no longer publishes lifecycle states.');
        $check(!method_exists($registry, 'transition'), 'The registry no longer exposes a state transition.');
        $check(!method_exists($registry, 'toggle'), 'The registry no longer exposes an enable/disable toggle.');
        $check(!method_exists($registry, 'lifecycleState'), 'The registry no longer exposes a lifecycle state reader.');
        $check(!method_exists($registry, 'disabled') && !method_exists($registry, 'draining'), 'The registry no longer exposes lifecycle lists.');

        // ==============================================================
        // 2. A registered member is always active
        // ==============================================================
        $members = $registry->familyMembers();
        $check(is_array($members) && count($members) >= 6, 'familyMembers returns registered modules.');
        $check($executed === [], 'Inspection of family members never registers or boots modules.');

        $byKey = array_column($members, null, 'id');
        $check(isset($byKey['core'], $byKey['parent-svc'], $byKey['child-svc'], $byKey['standalone-svc'], $byKey['stale-svc'], $byKey['stale-drain-svc']), 'All module keys are present in projection.');

        foreach ($members as $m) {
            $check(!isset($m['secret_key']), 'Module ' . $m['id'] . ' does not leak secret manifest fields.');
            $check($m['enabled'] === true, 'Module ' . $m['id'] . ' is always active.');
            $check(!isset($m['lifecycle_state']), 'Module ' . $m['id'] . ' does not project a lifecycle state.');
            $check(!isset($m['channels']), 'Module ' . $m['id'] . ' does not project a channel availability matrix.');
            $check(isset($m['id'], $m['name'], $m['role'], $m['required'], $m['enabled'], $m['registered'], $m['depends'], $m['dependencies_ready']), 'Module ' . $m['id'] . ' has all required projection fields.');
        }

        foreach ($registry->all() as $manifest) {
            $check($manifest['enabled'] === true, 'Module ' . $manifest['id'] . ' is reported as active in the inventory.');
            $check(!isset($manifest['lifecycle_state']), 'Module ' . $manifest['id'] . ' does not publish a lifecycle state.');
        }

        $check($registry->enabled('core') === true, 'A registered module is enabled.');
        $check($registry->enabled('absent-svc') === false, 'An unregistered module is not enabled.');

        // ==============================================================
        // 3. Required members and dependency readiness survive
        // ==============================================================
        $check($byKey['core']['required'] === true, 'Required members are reported as required.');
        $check($byKey['standalone-svc']['required'] === false, 'Optional members are reported as optional.');
        $check($byKey['core']['role'] === 'module', 'Members report their family role.');
        $check($byKey['core']['dependencies_ready'] === true, 'A member without dependencies is ready.');
        $check($byKey['parent-svc']['dependencies_ready'] === true, 'A member whose dependency is registered is ready.');
        $check($byKey['child-svc']['depends'] === ['parent-svc'], 'Dependency relationships are preserved.');

        $orphanRegistry = new Registry($kernel);
        $orphanRegistry->add($createModule('missing-dep-svc', false, ['absent-svc']));
        $orphan = array_column($orphanRegistry->familyMembers(), null, 'id')['missing-dep-svc'];
        $check($orphan['dependencies_ready'] === false, 'A member with a missing dependency is not ready.');
        $check($orphan['enabled'] === true, 'A member with a missing dependency is still active.');
        $check($orphan['registered'] === false, 'A member with a missing dependency is not registered.');

        // ==============================================================
        // 4. Stored lifecycle lists are inert
        // ==============================================================
        $settings = $kernel->settings();
        $check(!isset($settings['modules']['legacy_disabled']) && !isset($settings['modules']['disabled']), 'Retired website availability lists are dropped from the settings read.');
        $check(!isset($settings['modules']['draining']) || is_array($settings['modules']['draining']), 'A stored draining list never fails the configuration read.');

        // The website roster is read-only: every feature is active and the essential ones stay required.
        mkdir($root . '/modules/usercp', 0700, true);
        foreach (['news', 'login', 'logout', 'usercp/reset'] as $module) file_put_contents($root . '/modules/' . $module . '.php', '<?php // fixture');
        $websiteRoster = $kernel->legacyModules();
        $check($websiteRoster !== [], 'The website roster lists the installed website modules.');
        $check(count(array_filter($websiteRoster, static function(array $module): bool { return ($module['enabled'] ?? false) !== true; })) === 0, 'Every website module is reported as active.');
        $websiteRequired = array_values(array_map(static function(array $module): string { return (string)$module['id']; }, array_filter($websiteRoster, static function(array $module): bool { return !empty($module['required']); })));
        sort($websiteRequired);
        $check($websiteRequired === ['login', 'logout', 'news'], 'Essential website modules are still reported as required.');
        $check($kernel->legacyEnabled('usercp/reset'), 'A stored website availability list never disables a website module.');
        $check(!method_exists($kernel, 'toggleLegacy'), 'The website registry no longer exposes an enable/disable toggle.');

        $staleKernel = new Kernel($root, $repo);
        $staleRegistry = new Registry($staleKernel);
        $staleRegistry->add($createModule('stale-svc', false, []));
        $staleRegistry->add($createModule('stale-drain-svc', false, []));
        $staleRegistry->boot();
        $staleMembers = array_column($staleRegistry->familyMembers(), null, 'id');
        $check($staleMembers['stale-svc']['enabled'] === true, 'A stale disabled entry leaves its member active.');
        $check($staleMembers['stale-svc']['registered'] === true, 'A stale disabled entry does not stop the member from registering.');
        $check($staleMembers['stale-drain-svc']['enabled'] === true, 'A stale draining entry leaves its member active.');
        $check($staleMembers['stale-drain-svc']['registered'] === true, 'A stale draining entry does not stop the member from registering.');

        $stored = $repo->json('backend');
        $check($stored['modules']['disabled'] === ['stale-svc'], 'Inspection never rewrites the stored module configuration.');
        $check($stored['modules']['draining'] === ['stale-drain-svc'], 'Inspection never rewrites the stored draining configuration.');

        // ==============================================================
        // 5. Every channel of a registered member is allowed
        // ==============================================================
        foreach (FamilyChannelGuard::CHANNELS as $channel) {
            $result = FamilyChannelGuard::evaluate($channel);
            $check($result['allowed'] === true && $result['code'] === 200, 'The ' . $channel . ' channel is always allowed.');
        }
        $throws(static function(): void {
            FamilyChannelGuard::evaluate('invalid_channel');
        }, 'Unknown channel throws InvalidArgumentException.', InvalidArgumentException::class);

        foreach (FamilyChannelGuard::CHANNELS as $channel) {
            FamilyChannelGuard::guard($registry, 'standalone-svc', $channel);
        }
        $check(true, 'A registered member is allowed on every channel.');

        try {
            FamilyChannelGuard::guard($registry, 'absent-svc', 'public_api');
            $check(false, 'An unregistered member is rejected.');
        } catch (HttpException $error) {
            $check($error->status === 404, 'An unregistered member is rejected with 404.');
        }

        // ==============================================================
        // 6. The API exposes the inventory and no availability write
        // ==============================================================
        (new SystemModule())->register($kernel);

        $dispatch = static function(Request $request) use ($kernel): \WebEngine\Backend\Http\Response {
            return $kernel->router()->dispatch($request, static function(Request $r, string $access) use ($kernel): void {
                $kernel->identity()->guard($r, $access);
            });
        };

        $_SESSION = [
            'valid' => true,
            'userid' => 1,
            'username' => 'owner',
            'timeout' => time(),
            'admincp_verified_at' => time(),
            'admincp_verified_user' => 'owner',
            'admincp_bound_ip' => '127.0.0.1',
            'csrf_token' => 'omni_token_abc123',
        ];

        $familyResp = $dispatch(new Request('GET', '/admin/modules/family'));
        $check(isset($familyResp->payload['data']['members']), 'GET /admin/modules/family returns the member inventory.');
        $check(count($familyResp->payload['data']['members']) === count($kernel->modules()->all()), 'Member count matches the registry inventory.');
        $apiMembers = array_column($familyResp->payload['data']['members'], null, 'id');
        $check($apiMembers['stale-svc']['enabled'] === true, 'The API inventory reports every member as active.');
        $check(!isset($apiMembers['stale-svc']['lifecycle_state']), 'The API inventory publishes no lifecycle state.');

        foreach ([['PATCH', '/admin/modules/standalone-svc'], ['PUT', '/admin/modules/standalone-svc/lifecycle'], ['GET', '/admin/modules/standalone-svc/lifecycle']] as $write) {
            try {
                $dispatch(new Request($write[0], $write[1], ['enabled' => false, 'state' => 'disabled', 'csrf_token' => 'omni_token_abc123']));
                $check(false, $write[0] . ' ' . $write[1] . ' is not available.');
            } catch (HttpException $error) {
                $check($error->status === 404, $write[0] . ' ' . $write[1] . ' is not available.');
            }
        }

        $openapi = $dispatch(new Request('GET', '/openapi'));
        $check(!isset($openapi->payload['paths']['/admin/modules/{id}']), 'The API contract no longer publishes a module availability write.');
        $check(!isset($openapi->payload['paths']['/admin/modules/{id}/lifecycle']), 'The API contract no longer publishes lifecycle routes.');
        $check(isset($openapi->payload['paths']['/admin/modules/family']), 'The API contract still publishes the read-only member inventory.');

        $modulesResp = $dispatch(new Request('GET', '/admin/modules'));
        $apiWebsite = $modulesResp->payload['data']['website'] ?? [];
        $check(is_array($apiWebsite) && $apiWebsite !== [], 'GET /admin/modules returns the website roster.');
        $check(count(array_filter($apiWebsite, static function(array $module): bool { return ($module['enabled'] ?? false) !== true; })) === 0, 'The API website roster reports every module as active.');
        $moduleRoutes = array_values(array_filter($kernel->router()->describe(), static function(array $route): bool { return strpos((string)$route['path'], '/admin/modules') === 0; }));
        $check(count($moduleRoutes) === 2, 'The API exposes only the read-only module inventories.');

        // ==============================================================
        // 7. The administration surface offers no availability control
        // ==============================================================
        $admincpSource = (string)file_get_contents(dirname(__DIR__, 3) . '/admincp/modules/backend.php');
        $check(strpos($admincpSource, '->toggle(') === false, 'The administration surface offers no backend module enable/disable control.');
        $check(strpos($admincpSource, 'always active and cannot be disabled') !== false, 'The administration surface rejects backend module availability writes.');
        $check(strpos($admincpSource, 'modules()->all()') !== false, 'The administration surface keeps the read-only member inventory.');
        $check(strpos($admincpSource, 'toggleLegacy') === false, 'The administration surface offers no website module enable/disable control.');

        // ==============================================================
        // 8. No availability change is audited
        // ==============================================================
        $logFile = $root . '/includes/logs/backend.jsonl';
        $rawLogs = file_exists($logFile) ? (string)file_get_contents($logFile) : '';
        $check(strpos($rawLogs, 'modules.transition') === false, 'No lifecycle transition is audited.');
        $check(strpos($rawLogs, 'modules.toggle') === false, 'No module enable/disable is audited.');

    } finally {
        $_SESSION = $session;
        RequestContext::restore($context);
        $remove($root);
    }
};
