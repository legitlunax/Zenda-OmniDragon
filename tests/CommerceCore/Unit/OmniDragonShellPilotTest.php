<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\ControlCenter\ControlCenter;
use WebEngine\Backend\ControlCenter\ShellPilot;
use WebEngine\Backend\ControlCenter\WorkspaceCatalog;
use WebEngine\Backend\Http\Exception as HttpException;
use WebEngine\Backend\Security\SessionIdentity;
use WebEngine\Backend\Support\RequestContext;

return static function(callable $check, callable $throws): void {
    if(!defined('access')) define('access', 'admincp');
    if(!defined('__BASE_URL__')) define('__BASE_URL__', 'https://fixture.invalid/');
    if(!defined('__PATH_ADMINCP_HOME__')) define('__PATH_ADMINCP_HOME__', __BASE_URL__.'admincp/');

    // 1. ShellPilot unit contract
    $check(ShellPilot::isPilotRoute('managenews'), 'managenews is registered as an audited pilot route.');
    foreach(['control_center', 'home', 'players', 'backend', 'modules_manager', 'website_settings', 'supporttickets', 'unknown', '../traversal', ''] as $nonPilot) {
        $check(!ShellPilot::isPilotRoute($nonPilot), 'Unaudited or malformed route is not a pilot candidate: '.$nonPilot);
    }

    // 2. Active selector opt-in invariants
    // Native control_center always uses native shell
    $check(ShellPilot::active('control_center'), 'control_center always uses native shell by default.');
    $check(ShellPilot::active('control_center', ['shell'=>'legacy']), 'control_center cannot be degraded via query.');
    $check(ShellPilot::active('control_center', ['shell'=>'unknown']), 'control_center ignores invalid shell query.');

    // Candidate route: managenews
    $check(!ShellPilot::active('managenews'), 'managenews defaults to legacy shell when no opt-in is provided.');
    $check(!ShellPilot::active('managenews', []), 'managenews defaults to legacy shell with empty query.');
    foreach(['control_center', 'od', 'pilot'] as $validOptIn) {
        $check(ShellPilot::active('managenews', ['shell'=>$validOptIn]), 'managenews activates pilot shell with valid selector: '.$validOptIn);
    }
    $check(!ShellPilot::active('managenews', ['shell'=>'legacy']), 'managenews falls back to legacy shell with explicit shell=legacy.');
    $check(!ShellPilot::active('managenews', ['shell'=>'unknown']), 'managenews fails closed to legacy shell with unknown selector.');
    $check(!ShellPilot::active('managenews', ['shell'=>['nested']]), 'managenews fails closed with array shell parameter.');
    $check(!ShellPilot::active('managenews', ['shell'=>str_repeat('a', 200)]), 'managenews fails closed with oversized shell parameter.');

    // Candidate route: session opt-in
    $check(ShellPilot::active('managenews', [], ['od_shell_pilot'=>true]), 'managenews activates pilot shell when session opt-in is set.');
    $check(!ShellPilot::active('managenews', ['shell'=>'legacy'], ['od_shell_pilot'=>true]), 'Query shell=legacy overrides session opt-in (escape hatch).');
    $check(!ShellPilot::active('managenews', ['shell'=>'bad'], ['od_shell_pilot'=>true]), 'Malformed query fails closed even with session opt-in.');

    // Unaudited routes: NO GLOBAL SWITCH
    foreach(['players', 'backend', 'home', 'website_settings', 'cronmanager', 'emaildelivery', 'admincp_access'] as $route) {
        $check(!ShellPilot::active($route, ['shell'=>'control_center']), 'Unaudited route never activates pilot shell via query: '.$route);
        $check(!ShellPilot::active($route, [], ['od_shell_pilot'=>true]), 'Unaudited route never activates pilot shell via session: '.$route);
        $check(!ShellPilot::active($route, ['shell'=>'legacy']), 'Unaudited route remains legacy on explicit fallback: '.$route);
    }

    // 3. Body class generation
    $check(ShellPilot::bodyClass('control_center') === 'admincp-compact od-control-center', 'control_center produces od-control-center body class.');
    $check(ShellPilot::bodyClass('managenews', ['shell'=>'control_center']) === 'admincp-compact od-control-center', 'Piloted news produces od-control-center body class.');
    $check(ShellPilot::bodyClass('managenews') === 'admincp-compact', 'Default news produces clean admincp-compact body class.');
    $check(ShellPilot::bodyClass('players', ['shell'=>'control_center']) === 'admincp-compact', 'Unaudited route produces clean admincp-compact body class.');

    // 4. Action forms and POST destinations
    if (!function_exists('admincp_base')) {
        function admincp_base(string $module = ''): string {
            return __PATH_ADMINCP_HOME__ . ($module !== '' ? '?module=' . $module : '');
        }
    }
    if (!function_exists('csrf_field')) {
        function csrf_field(): string {
            return '<input type="hidden" name="csrf_token" value="fixture-token">';
        }
    }
    require_once dirname(__DIR__, 3).'/admincp/inc/actions.php';

    $actionForm = admincp_action_form('managenews', ['delete'=>10], 'Delete article', 'btn btn-danger', 'Confirm deletion');
    $check(strpos($actionForm, 'action="https://fixture.invalid/admincp/?module=managenews"') !== false, 'Action form targets standard managenews destination.');
    $check(strpos($actionForm, 'shell=control_center') === false, 'Action form never rewrites POST target to pilot selector.');
    $check(strpos($actionForm, 'name="csrf_token"') !== false, 'Action form retains CSRF token.');
    $check(strpos($actionForm, 'name="delete" value="10"') !== false, 'Action form retains item payload.');
    $check(strpos($actionForm, 'name="admin_confirm"') !== false, 'Action form retains explicit confirmation checkbox.');

    // 5. Dispatch boundary and security invariants
    $root = sys_get_temp_dir().'/od-shell-pilot-'.bin2hex(random_bytes(6));
    mkdir($root.'/modules', 0700, true);
    $previousSession = $_SESSION ?? [];
    $previousContext = RequestContext::current();
    $admins = ['owner'=>100, 'admin'=>50, 'moderator'=>1];
    $repo = new Repository($root);
    $repo->save('webengine', ['admins'=>$admins]);
    $template = dirname(__DIR__, 3).'/admincp/views/control-center.php';

    file_put_contents($root.'/modules/managenews.php', '<?php $GLOBALS["pilot_module_loaded"] = true;');
    file_put_contents($root.'/modules/players.php', '<?php $GLOBALS["pilot_module_loaded"] = true;');

    $catalog = new WorkspaceCatalog($root.'/modules');
    $center = new ControlCenter($repo, new SessionIdentity($repo), $catalog, $template);
    $server = ['REQUEST_METHOD'=>'GET', 'REMOTE_ADDR'=>'127.0.0.1'];
    $token = str_repeat('b', 64);
    $session = static function(string $username) use ($token): array {
        return [
            'valid'=>true, 'userid'=>1, 'username'=>$username, 'timeout'=>time(),
            'csrf_token'=>$token, 'admincp_bound_ip'=>'127.0.0.1',
            'admincp_verified_at'=>time(), 'admincp_verified_user'=>$username
        ];
    };

    $dispatchedLegacy = [];
    $legacyHandler = static function(string $module) use (&$dispatchedLegacy): void {
        $dispatchedLegacy[] = $module;
    };

    try {
        // Successful GET dispatch for owner, admin, and moderator on candidate route
        foreach(['owner', 'admin', 'moderator'] as $role) {
            $_SESSION = $session($role);
            $dispatchedLegacy = [];
            $center->dispatch('managenews', $server, [], __BASE_URL__, __PATH_ADMINCP_HOME__, $legacyHandler, ['shell'=>'control_center']);
            $check($dispatchedLegacy === ['managenews'], 'ControlCenter dispatches managenews to legacy loader for role: '.$role);
        }

        // POST dispatch on candidate route
        $_SESSION = $session('admin');
        $dispatchedLegacy = [];
        $postServer = array_replace($server, ['REQUEST_METHOD'=>'POST']);
        $center->dispatch('managenews', $postServer, ['csrf_token'=>$token, 'delete'=>'5'], __BASE_URL__, __PATH_ADMINCP_HOME__, $legacyHandler, ['shell'=>'control_center']);
        $check($dispatchedLegacy === ['managenews'], 'ControlCenter dispatches POST managenews with intact payload.');

        // Security guards must fire before any shell or handler execution
        // Denied: expired elevation
        $_SESSION = array_replace($session('admin'), ['admincp_verified_at' => time() - (\WebEngine\Backend\Security\AdminElevation::LIFETIME + 1)]);
        $dispatchedLegacy = [];
        try {
            $center->dispatch('managenews', $server, [], __BASE_URL__, __PATH_ADMINCP_HOME__, $legacyHandler, ['shell'=>'control_center']);
            $check(false, 'Expired elevation must be rejected.');
        } catch(HttpException $e) {
            $check($e->status === 403, 'Expired elevation rejected with 403.');
        }
        $check($dispatchedLegacy === [], 'Handler never invoked on expired elevation.');

        // Denied: changed IP
        $_SESSION = array_replace($session('admin'), ['admincp_bound_ip'=>'10.0.0.99']);
        $dispatchedLegacy = [];
        try {
            $center->dispatch('managenews', $server, [], __BASE_URL__, __PATH_ADMINCP_HOME__, $legacyHandler, ['shell'=>'control_center']);
            $check(false, 'IP hijack attempt must be rejected.');
        } catch(HttpException $e) {
            $check($e->status === 401, 'IP hijack rejected with 401.');
        }
        $check($dispatchedLegacy === [], 'Handler never invoked on IP mismatch.');

        // Denied: CSRF failure on POST
        $_SESSION = $session('admin');
        $dispatchedLegacy = [];
        try {
            $center->dispatch('managenews', $postServer, ['csrf_token'=>'corrupted_token'], __BASE_URL__, __PATH_ADMINCP_HOME__, $legacyHandler, ['shell'=>'control_center']);
            $check(false, 'Bad CSRF token must be rejected.');
        } catch(HttpException $e) {
            $check($e->status === 419, 'Bad CSRF token rejected with 419.');
        }
        $check($dispatchedLegacy === [], 'Handler never invoked on CSRF failure.');

        // Retained selector compatibility no longer selects installed presentation.
        $indexSrc = file_get_contents(dirname(__DIR__, 3).'/admincp/index.php');
        $check(strpos($indexSrc, 'admincp-compact od-admin') !== false, 'One integrated AdminCP body class.');
        $check(strpos($indexSrc, 'id="main-content" tabindex="-1"') !== false, 'Main-content skip target retained.');
        $navSrc = file_get_contents(dirname(__DIR__, 3).'/admincp/inc/navigation.php');
        $check(strpos($navSrc, 'ShellPilot::active') === false, 'Navigation no longer branches into pilot presentation.');
        $check(strpos($navSrc, 'workspace-directory.php') !== false, 'Workspace directory integrated into existing header.');
        $cssSrc = file_get_contents(dirname(__DIR__, 3).'/admincp/inc/stylesheets.php');
        $check(strpos($cssSrc, 'admin-omnidragon.css') !== false && strpos($cssSrc, 'ShellPilot::active') === false, 'Single host skin replaces pilot asset branch.');

    } finally {
        $_SESSION = $previousSession;
        RequestContext::restore($previousContext);
        foreach(glob($root.'/modules/*') as $f) unlink($f);
        rmdir($root.'/modules');
        foreach(glob($root.'/*') as $f) unlink($f);
        rmdir($root);
    }
};
