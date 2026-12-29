<?php
declare(strict_types=1);
namespace WebEngine\Backend\Native;

use WebEngine\Backend\Account\LoginCredentials;
use WebEngine\Backend\Account\LoginRepository;
use WebEngine\Backend\Account\SqlLoginAttempts;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Http\Exception;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Http\Response;
use WebEngine\Backend\Http\Router;
use WebEngine\Backend\Modules\DownloadSettingsRoutes;
use WebEngine\Backend\Modules\LoginRoutes;
use WebEngine\Backend\Modules\RecoveryRoutes;
use WebEngine\Backend\Security\RateLimiter;
use WebEngine\Backend\Security\Session;
use WebEngine\Backend\Security\SessionIdentity;
use WebEngine\Backend\Support\Logger;
use WebEngine\Backend\Support\RequestContext;

/** Small composition root: existing guards/routes/services, with no host Kernel or profile lookup. */
final class Application
{
    private Repository $config;
    private Logger $logger;
    private Router $router;
    private SessionIdentity $identity;
    private string $privateDirectory;
    private string $presentation;
    /** Explicit native draft composition; transport selection never changes contract semantics. */
    public static function fromActiveDraft(Repository $config, callable $transports, string $websiteConnection,
        string $attemptTable, string $privateDirectory, Logger $logger, callable $downloads, ?callable $recovery=null): self
    {
        $accounts=new DraftLoginProvider($config,$transports);
        return new self($config,$accounts,$accounts->attempts($websiteConnection,$attemptTable),$privateDirectory,$logger,$downloads,$recovery);
    }
    public function __construct(Repository $config, LoginRepository $accounts, SqlLoginAttempts $attempts,
        string $privateDirectory, Logger $logger, callable $downloads, ?callable $recovery=null)
    {
        $private=realpath($privateDirectory);
        $this->presentation=dirname(__DIR__,4).'/native';
        $public=realpath($this->presentation.'/public');
        if (!$private || !is_dir($private) || !is_writable($private) || !$public
            || $private===$public || strpos(str_replace('\\','/',$private).'/', str_replace('\\','/',$public).'/')===0) {
            throw new \InvalidArgumentException('Native state must be a writable private directory.');
        }
        $this->config=$config; $this->logger=$logger; $this->privateDirectory=$private;
        $this->identity=new SessionIdentity($config); $this->router=new Router();
        LoginRoutes::register($this->router,$this->identity,$config,new LoginCredentials($accounts),$attempts,new RateLimiter($private.'/rate-limits'));
        DownloadSettingsRoutes::register($this->router,$this->identity,$config,$downloads);
        RecoveryRoutes::register($this->router,$this->identity,$config,new RateLimiter($private.'/rate-limits'),$logger,$recovery);
    }
    public function run(array $server): void
    {
        $context=RequestContext::start('native','request');
        $head=($server['REQUEST_METHOD'] ?? 'GET')==='HEAD';
        try {
            $path=parse_url($server['REQUEST_URI'] ?? '/',PHP_URL_PATH);
            if (!is_string($path)) throw new Exception(400,'Invalid request path.');
            if ($path==='/api/v1' || strpos($path,'/api/v1/')===0) {
                Session::start($server,$this->privateDirectory,$this->config->xml('login') ?? []);
                $request=Request::capture(16384);
                $response=$this->router->dispatch($request,[$this->identity,'guard']);
                $response->send($context->id(),$head);
                return;
            }
            $files=['/'=>['/views/control-center.php','text/html; charset=utf-8'],
                '/assets/cms.css'=>['/public/assets/cms.css','text/css; charset=utf-8'],
                '/assets/cms.js'=>['/public/assets/cms.js','text/javascript; charset=utf-8']];
            if (!isset($files[$path])) throw new Exception(404,'Page not found.');
            if (!in_array($server['REQUEST_METHOD'] ?? 'GET',['GET','HEAD'],true)) throw new Exception(405,'Method not allowed.',['Allow'=>'GET, HEAD']);
            header('Content-Type: '.$files[$path][1]);
            header('Cache-Control: no-store');
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: DENY');
            header('Referrer-Policy: same-origin');
            header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
            if (!$head) readfile($this->presentation.$files[$path][0]);
        } catch (Exception $error) {
            (new Response(['error'=>['message'=>$error->getMessage(),'request_id'=>$context->id()]],$error->status,$error->headers))->send($context->id(),$head);
        } catch (\Throwable $error) {
            $this->logger->error($context->id(),$error,['module'=>'native','operation'=>'request']);
            (new Response(['error'=>['message'=>'Could not complete the request. Reload to check the latest settings.',
                'request_id'=>$context->id()]],500))->send($context->id(),$head);
        }
    }
}
