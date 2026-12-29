<?php
declare(strict_types=1);
namespace WebEngine\Backend\Modules;
use WebEngine\Backend\Account\RecoveryFlow;
use WebEngine\Backend\Account\RecoveryException;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Http\Exception;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Http\Response;
use WebEngine\Backend\Http\Router;
use WebEngine\Backend\Security\RateLimiter;
use WebEngine\Backend\Security\Session;
use WebEngine\Backend\Security\SessionIdentity;
use WebEngine\Backend\Support\Logger;
use WebEngine\Backend\Support\RequestContext;

/** Opt-in native channel over the shared recovery operation; dispatch through SessionIdentity. */
final class RecoveryRoutes
{
    public static function register(Router $router, SessionIdentity $identity, Repository $config,
        RateLimiter $limiter, Logger $logger, ?callable $factory): void
    {
        $enabled=static function () use ($config,$factory): bool { return $factory!==null && !empty(($config->xml('forgotpassword') ?? [])['active']); };
        $service=static function () use ($enabled,$factory): RecoveryFlow {
            if (!$enabled()) throw new Exception(403,'Account recovery is unavailable.');
            $flow=$factory();
            if (!$flow instanceof RecoveryFlow || !$flow->nativeReady()) throw new \LogicException('Native recovery requires atomic persistence and no legacy-code verifier.');
            return $flow;
        };
        $budget=static function (Request $request,string $operation,int $maximum) use ($limiter,$enabled): void {
            if (!$enabled()) throw new Exception(403,'Account recovery is unavailable.');
            if (!filter_var($request->ip,FILTER_VALIDATE_IP)) throw new Exception(400,'Invalid client address.');
            $limiter->consume('account.recovery.'.$operation.':'.$request->ip,$maximum,900);
        };
        $router->add('GET','/recovery/options',static function () use ($enabled): Response { return Response::data(['enabled'=>$enabled()]); });
        $router->add('POST','/recovery/request',static function (Request $request) use ($budget,$service,$logger): Response {
            $budget($request,'request',3);
            $email=$request->data['email'] ?? null;
            if (!is_string($email) || strlen($email)>254 || !filter_var($email,FILTER_VALIDATE_EMAIL)) throw new Exception(422,'Enter a valid account email address.');
            $flow=$service();
            try { $flow->request($email,$request->ip); }
            catch (\Throwable $error) {
                // Delivery/storage errors cannot turn a known address into a different public response.
                $logger->error(RequestContext::current()->id(),$error,['module'=>'account','operation'=>'recovery.request']);
            }
            return Response::data(['message'=>'If the address matches an account, a recovery link will be sent.'],202);
        },'public',['email'=>'string']);
        $router->add('POST','/recovery/complete',static function (Request $request) use ($budget,$service,$identity): Response {
            $budget($request,'complete',10);
            foreach (['user_id','token','password','confirmation'] as $key) if (!is_string($request->data[$key] ?? null)) throw new Exception(422,'Recovery fields must be strings.');
            $data=$request->data;
            if (!preg_match('/^[0-9]{1,20}$/D',$data['user_id']) || !preg_match('/^R[a-f0-9]{32}$/D',$data['token'])) throw new Exception(400,'Recovery link is invalid or expired.');
            if ($data['password']!==$data['confirmation']) throw new Exception(422,'Passwords do not match.');
            try { $service()->complete($data['user_id'],$data['token'],$data['password'],$data['confirmation']); }
            catch (RecoveryException $error) {
                if ($error->getMessage()==='error_7') throw new Exception(422,'The new password does not meet the account password policy.');
                if ($error->getMessage()==='error_8') throw new Exception(422,'Passwords do not match.');
                if ($error->getMessage()==='error_23') throw new Exception(503,'Password recovery could not be completed.');
                throw new Exception(400,'Recovery link is invalid or expired.');
            }
            Session::clearAuthentication();
            return Response::data(['message'=>'Password updated. Sign in with your new password.','csrf_token'=>$identity->csrf()]);
        },'public',['user_id'=>'string','token'=>'string','password'=>'string','confirmation'=>'string']);
    }
}
