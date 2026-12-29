<?php
declare(strict_types=1);
namespace WebEngine\Backend\Security;
final class Session
{
    public static function start(array $server, ?string $root = null, array $login = []): void
    {
        if(session_status() === PHP_SESSION_ACTIVE) return;
        $root=$root??dirname(__DIR__,4);
        $root=realpath($root)?:$root;
        $storage=$root.'/includes/cache/sessions';
        if(!is_dir($storage)&&!mkdir($storage,0700,true)&&!is_dir($storage))throw new \RuntimeException('Could not create private session cache.');
        if(!is_writable($storage))throw new \RuntimeException('Private session cache is not writable.');
        $days=max(0,min(365,(int)($login['persistent_session_days']??365)));
        $lifetime=$days*86400;
        $documentRoot=isset($server['DOCUMENT_ROOT'])?realpath($server['DOCUMENT_ROOT']):false;
        $path='/';
        if($documentRoot){
            $prefix=rtrim(str_replace('\\','/',$documentRoot),'/').'/';
            $normalized=str_replace('\\','/',$root).'/';
            if(strncasecmp($normalized,$prefix,strlen($prefix))===0)$path='/'.substr($normalized,strlen($prefix));
        }
        $name='WESESSID_'.substr(hash('sha256',$root),0,12);
        $oldParams=session_get_cookie_params();
        session_name($name);
        ini_set('session.save_handler','files');
        session_save_path($storage);
        $secure = !empty($server['HTTPS']) && strtolower($server['HTTPS']) === 'on';
        ini_set('session.cookie_httponly', '1'); ini_set('session.cookie_secure', $secure ? '1' : '0');
        ini_set('session.use_only_cookies', '1'); ini_set('session.use_strict_mode', '1');
        ini_set('session.cookie_samesite', 'Lax');
        ini_set('session.gc_maxlifetime',(string)max(7200,$lifetime,(int)($login['session_timeout']??3600)));
        // Pin the website cookie to this host instead of inheriting a PHP-wide domain.
        session_set_cookie_params(['lifetime'=>0,'path'=>$path,'domain'=>'','secure'=>$secure,'httponly'=>true,'samesite'=>'Lax']);
        $copies=self::cookieCopies($server,$name);
        if(count($copies)>1){
            $unique=array_unique($copies);
            if(count($unique)>1){
                $foundId=null;
                foreach($unique as $candidateId){
                    if(preg_match('/\A[a-zA-Z0-9,-]{1,128}\z/D',$candidateId)){
                        $file=$storage.'/sess_'.$candidateId;
                        if(is_file($file)&&filesize($file)>0){$foundId=$candidateId;break;}
                    }
                }
                if($foundId!==null){session_id($foundId);$_COOKIE[$name]=$foundId;}
                else{unset($_COOKIE[$name]);session_id('');}
            }
        }
        if(!session_start()) throw new \RuntimeException('Could not start the website session.');
        if(count($copies)>1){
            // session_start removes prior cookies with this name, so expire stale scopes afterwards.
            self::expireCookieScopes($server,$name,$path,$secure,$oldParams);
            self::renew(!empty($_SESSION['valid'])?$lifetime:0,true);
        }
        elseif(!empty($_SESSION['valid']))self::renew($lifetime);
        // Keep the persistence policy server-side for successful login and ID rotation.
        $_SESSION['session_cookie_lifetime']=$lifetime;
    }
    private static function cookieCopies(array $server,string $name): array
    {
        $values=[];
        foreach(explode(';',(string)($server['HTTP_COOKIE']??'')) as $cookie){
            $pair=explode('=',$cookie,2);
            if(count($pair)===2&&trim($pair[0])===$name)$values[]=trim($pair[1]);
        }
        return $values;
    }
    private static function expireCookieScopes(array $server,string $name,string $path,bool $secure,array $oldParams): void
    {
        $paths=['/',$path,(string)$oldParams['path']];
        $requestPath=parse_url((string)($server['REQUEST_URI']??'/'),PHP_URL_PATH);
        if(is_string($requestPath)&&substr($requestPath,0,1)==='/'&&!preg_match('/[\x00-\x20;,]/',$requestPath)){
            $prefix='';
            foreach(array_slice(explode('/',trim($requestPath,'/')),0,16) as $segment){
                if($segment==='')continue;
                $prefix.='/'.$segment;$paths[]=$prefix;$paths[]=$prefix.'/';
            }
        }
        $domains=[''];
        $host=strtolower((string)parse_url('http://'.($server['HTTP_HOST']??''),PHP_URL_HOST));
        if(!filter_var($host,FILTER_VALIDATE_IP)&&filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)){
            $domains[]=$host;
            if(substr($host,0,4)==='www.')$domains[]=substr($host,4);
            $oldDomain=strtolower(ltrim((string)$oldParams['domain'],'.'));
            if($oldDomain!==''&&($host===$oldDomain||substr($host,-strlen('.'.$oldDomain))==='.'. $oldDomain))$domains[]=$oldDomain;
        }
        foreach(array_unique($paths) as $cookiePath){
            if(substr($cookiePath,0,1)!=='/'||preg_match('/[\x00-\x20;,]/',$cookiePath))continue;
            foreach(array_unique($domains) as $domain){
                if($cookiePath===$path&&$domain==='')continue;
                setcookie($name,'',['expires'=>time()-3600,'path'=>$cookiePath,'domain'=>$domain,'secure'=>$secure,'httponly'=>true,'samesite'=>'Lax']);
            }
        }
    }
    public static function renew(?int $lifetime = null, bool $force = false): void
    {
        if(session_status()!==PHP_SESSION_ACTIVE||headers_sent())return;
        $lifetime=$lifetime??(int)($_SESSION['session_cookie_lifetime']??0);
        if(!$force && time()-(int)($_SESSION['session_cookie_renewed_at']??0)<86400)return;
        $params=session_get_cookie_params();unset($params['lifetime']);
        $params['expires']=$lifetime>0?time()+$lifetime:0;
        setcookie(session_name(),session_id(),$params);
        $_SESSION['session_cookie_renewed_at']=time();
    }
    /** Establish only an already verified principal. Credential checks belong to LoginCredentials. */
    public static function authenticate($id, string $username, bool $administrator): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) throw new \LogicException('Authentication requires an active website session.');
        if ((!is_int($id) && !is_string($id)) || (string)$id === '' || $username === '') throw new \InvalidArgumentException('Invalid verified account identity.');
        $token = bin2hex(random_bytes(32));
        if (!session_regenerate_id(true)) throw new \RuntimeException('Could not renew the authenticated session.');
        // A new identity starts its own administrative binding: it never
        // inherits the elevation or the address of the previous one.
        AdminElevation::clearBinding();
        $_SESSION['csrf_token'] = $token;
        $_SESSION['valid'] = true;
        $_SESSION['timeout'] = time();
        $_SESSION['userid'] = $id;
        $_SESSION['username'] = $username;
        if ($administrator) {
            $_SESSION['admincp_verified_at'] = time();
            $_SESSION['admincp_verified_user'] = $username;
        }
        self::renew(null, true);
    }

    public static function destroy(): void
    {
        $_SESSION=[];
        if(session_status()!==PHP_SESSION_ACTIVE)return;
        if(!headers_sent()){
            $params=session_get_cookie_params();unset($params['lifetime']);$params['expires']=time()-3600;
            setcookie(session_name(),'',$params);
        }
        session_destroy();
    }
    public static function clearAuthentication(): void
    {
        $lifetime=(int)($_SESSION['session_cookie_lifetime']??0);
        $_SESSION=['session_cookie_lifetime'=>$lifetime];
        // Keep a fresh anonymous session available for the next login form/CSRF token.
        if(session_status()===PHP_SESSION_ACTIVE&&!session_regenerate_id(true))throw new \RuntimeException('Could not reset expired session.');
    }
    public static function expired(array $session, array $login, ?int $now = null): bool
    {
        return !empty($login['enable_session_timeout']) && ($now??time())-(int)($session['timeout']??0)>max(3600,(int)($login['session_timeout']??3600));
    }
}
