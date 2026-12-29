<?php
declare(strict_types=1);
namespace WebEngine\Backend\Security;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Http\Exception;
use WebEngine\Backend\Http\Request;
final class SessionIdentity
{
    private Repository $config;
    public function __construct(Repository $config) { $this->config = $config; }
    public function user(): ?array
    {
        if (empty($_SESSION['valid']) || !isset($_SESSION['userid'], $_SESSION['username'], $_SESSION['timeout']) || !is_string($_SESSION['username']) || $_SESSION['username'] === '') return null;
        $login = $this->config->xml('login') ?? [];
        if (Session::expired($_SESSION,$login)) { Session::clearAuthentication(); return null; }
        $_SESSION['timeout'] = time();
        $admins = $this->config->legacy()['admins'] ?? [];
        return ['id' => $_SESSION['userid'], 'username' => $_SESSION['username'], 'admin' => is_array($admins) && AdminPolicy::level($admins,$_SESSION['username'])>0];
    }
    public function guard(Request $request, string $access): void
    {
        // Reuse the MU session; do not introduce a separate account store.
        if (!in_array($access, ['public','session','admin'], true)) throw new \LogicException('Unknown access policy.');
        $user = $access === 'public' ? null : $this->user();
        if ($access !== 'public' && !$user) throw new Exception(401, 'Sign in through the website first.');
        if ($access === 'admin' && !$user['admin']) throw new Exception(403, 'Administrator access required.');
        if ($access === 'admin') {
            if(!AdminPolicy::isOwner((array)($this->config->legacy()['admins']??[]),$user['username']))throw new Exception(403,'Owner access is required for backend administration.');
            if(isset($_SESSION['admincp_bound_ip']) && !AdminRequest::ipMatches($_SESSION['admincp_bound_ip'], $request->ip, $_SERVER)) {
                // The address changed: the elevation and the binding it was
                // bound to both end, and the session identity is no longer
                // rotated, so a request already in flight cannot hand the
                // browser an identity the workspace would rotate again.
                AdminElevation::clearBinding();
                throw new Exception(401, 'Administrator session must be renewed.');
            }
            $_SESSION['admincp_bound_ip'] = $request->ip;
            if(empty($_SESSION['admincp_rotated'])) {
                if(session_status() === PHP_SESSION_ACTIVE && !headers_sent()) @session_regenerate_id(false);
                Session::renew(null,true);
                $_SESSION['admincp_rotated'] = true;
            }
            if(!AdminElevation::valid($_SESSION))throw new Exception(403,'Confirm your password in AdminCP before using administrative APIs.');
        }
        $csrfExempt = ['/webshop/preview-tooltip', '/webshop/validate-custom'];
        if (!in_array($request->method, ['GET','HEAD','OPTIONS'], true) && !in_array($request->path, $csrfExempt, true)) {
            $token = $request->headers['x-csrf-token'] ?? $request->data['csrf_token'] ?? null;
            if (!is_string($token) || !isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) throw new Exception(419, 'Invalid CSRF token.');
        }
    }
    public function csrf(): string { if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); return $_SESSION['csrf_token']; }
}
