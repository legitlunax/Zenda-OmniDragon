<?php
declare(strict_types=1);
namespace WebEngine\Backend\ControlCenter;

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Http\Exception;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Security\AdminElevation;
use WebEngine\Backend\Security\AdminPolicy;
use WebEngine\Backend\Security\AdminRequest;
use WebEngine\Backend\Security\SessionIdentity;
use WebEngine\Backend\Support\RequestContext;

/** Administration page boundary. Legacy handlers retain their own controller checks. */
final class ControlCenter
{
    private Repository $config;
    private SessionIdentity $identity;
    private WorkspaceCatalog $workspaces;
    private string $template;
    private OverviewSummary $overviewSummary;
    private $sdkFactory;
    public function __construct(Repository $config, SessionIdentity $identity, WorkspaceCatalog $workspaces, string $template, ?OverviewSummary $overviewSummary = null, ?callable $sdkFactory = null)
    {
        $this->config = $config; $this->identity = $identity; $this->workspaces = $workspaces; $this->template = $template; $this->overviewSummary = $overviewSummary ?? new OverviewSummary(); $this->sdkFactory = $sdkFactory;
    }
    public function dispatch(string $module, array $server, array $post, string $baseUrl, string $adminUrl, callable $legacy, array $query = []): void
    {
        if (!defined('access') || access !== 'admincp') throw new Exception(403, 'Administration access required.');
        // Validate the explicit route, not a second read of mutable query globals.
        $module = AdminRequest::module(['module'=>$module]);
        AdminRequest::guard($server, $post, $_SESSION ?? [], $baseUrl);
        $method = strtoupper((string)($server['REQUEST_METHOD'] ?? 'GET'));
        $ip = (string)($server['REMOTE_ADDR'] ?? 'unknown');
        $this->identity->guard(new Request($method, '/control-center/'.$module, $post, [], [], $ip), 'session');
        $admins = (array)($this->config->legacy()['admins'] ?? []);
        $username = (string)$_SESSION['username'];
        if (!AdminPolicy::allows($admins, $username, $module, $method)) throw new Exception(403, 'Your administrator role cannot access this page.');
        if (isset($_SESSION['admincp_bound_ip']) && !AdminRequest::ipMatches($_SESSION['admincp_bound_ip'], $ip, $server)) throw new Exception(401, 'Administrator session must be renewed.');
        if (!AdminElevation::valid($_SESSION)) throw new Exception(403, 'Confirm your password to continue in the Control Center.');
        $context = RequestContext::scope('control_center', 'page.'.$module);
        try {
            if ($module !== 'control_center') { $legacy($module); return; }
            if (!in_array($method, ['GET','HEAD'], true)) throw new Exception(405, 'The Control Center landing page is read-only.', ['Allow'=>'GET, HEAD']);
            $data = [
                'name'=>'OmniDragon Control Center', 'role'=>AdminPolicy::role($admins, $username),
                'migration'=>'partial', 'workspaces'=>$this->workspaces->available($admins, $username),
                'catalog_scope'=>'curated_administration_workspaces', 'legacy_routes_supported'=>true,
            ];
            $selection = $this->workspaces->selection($this->workspaces->navigation($admins, $username), $query);
            $data += $selection;
            if ($selection['view'] === 'overview') {
                if ($this->sdkFactory === null) throw new \LogicException('SDK gateway is not configured for operational overview.');
                $sdk = ($this->sdkFactory)();
                if (!$sdk instanceof \WebEngine\Backend\Omniversal\OmniversalSdkInterface) throw new \LogicException('Invalid SDK instance for operational overview.');
                $legacyConfig = $this->config->legacy();
                $data['overview'] = $this->overviewSummary->compose(
                    $admins,
                    $username,
                    static function() use ($sdk) { return $sdk->overviewCounts(); },
                    static function() use ($sdk) { return $sdk->overviewDirectory(); },
                    $legacyConfig
                );
            }
            // Isolated template scope: never inherit legacy DB handles or deployment configuration.
            (static function(string $template, array $data, string $adminUrl): void { require $template; })($this->template, $data, $adminUrl);
        } finally { RequestContext::restore($context); }
    }
}