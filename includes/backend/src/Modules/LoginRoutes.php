<?php
declare(strict_types=1);
namespace WebEngine\Backend\Modules;

use WebEngine\Backend\Account\LoginCredentials;
use WebEngine\Backend\Account\LoginException;
use WebEngine\Backend\Account\SqlLoginAttempts;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Http\Exception;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Http\Response;
use WebEngine\Backend\Http\Router;
use WebEngine\Backend\Security\AdminPolicy;
use WebEngine\Backend\Security\RateLimiter;
use WebEngine\Backend\Security\Session;
use WebEngine\Backend\Security\SessionIdentity;

/** Native browser channel. Dispatch through SessionIdentity::guard, including public POST CSRF. */
final class LoginRoutes
{
    public static function registerSession(Router $router, SessionIdentity $identity): void
    {
        $router->add('GET', '/session', static function () use ($identity): Response {
            return Response::data(['user'=>$identity->user(), 'csrf_token'=>$identity->csrf()]);
        });
    }
    public static function register(Router $router, SessionIdentity $identity, Repository $config,
        LoginCredentials $credentials, SqlLoginAttempts $attempts, RateLimiter $limiter): void
    {
        self::registerSession($router, $identity);
        $router->add('POST', '/login', static function (Request $request) use ($identity,$config,$credentials,$attempts,$limiter): Response {
            if (session_status() !== PHP_SESSION_ACTIVE) throw new \LogicException('Login requires an active website session.');
            $login=$config->xml('login');
            if (!is_array($login) || empty($login['active'])) throw new Exception(403, 'Website login is disabled.');
            if (!filter_var($request->ip, FILTER_VALIDATE_IP)) throw new Exception(400, 'Invalid client address.');
            // Persists across anonymous-session resets and also covers unknown/malformed usernames.
            $limiter->consume('account.login:'.$request->ip, 10, 900);
            if (!$attempts->allowed($request->ip)) throw new Exception(429, 'Login temporarily unavailable. Please try again later.');
            $username=$request->data['username'] ?? null; $password=$request->data['password'] ?? null;
            if (!is_string($username) || !is_string($password) || $username==='' || $password==='') throw new Exception(422, 'Username and password must be nonempty strings.');
            // Request::string trims input; passwords must reach the existing codec byte for byte.
            try { $principal=$credentials->verify($username,$password); }
            catch (LoginException $error) { throw new Exception(401, 'Invalid username or password.'); }
            if ($principal===null) {
                if (!$attempts->recordFailure($username,$request->ip)) throw new \RuntimeException('Could not save login attempt.');
                throw new Exception(401, 'Invalid username or password.');
            }
            if (!$attempts->clear($request->ip)) throw new \RuntimeException('Could not clear login attempts.');
            $admins=(array)($config->legacy()['admins'] ?? []);
            Session::authenticate($principal['id'],$principal['username'],AdminPolicy::level($admins,$principal['username'])>0);
            return Response::data(['user'=>$identity->user(),'csrf_token'=>$identity->csrf()]);
        }, 'public', ['username'=>'string','password'=>'string']);
        $router->add('POST', '/logout', static function (): Response {
            Session::destroy();
            return Response::data(['user'=>null]);
        }, 'session');
    }
}
