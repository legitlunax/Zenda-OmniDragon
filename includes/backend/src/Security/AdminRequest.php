<?php
declare(strict_types=1);
namespace WebEngine\Backend\Security;
use WebEngine\Backend\Http\Exception;

final class AdminRequest
{
    public static function module(array $query): string
    {
        $module=$query['module']??'home';
        if($module==='')$module='home';
        if(!is_string($module)||!preg_match('/\A[a-zA-Z0-9_-]+\z/D',$module))throw new Exception(400,'Choose a valid administration page.');
        if(in_array($module,['searchaccount','accountinfo','searchcharacter','editcharacter','accountsfromip','onlineaccounts','searchban','banaccount','blockedips','creditsmanager'],true))throw new Exception(410,'WebEngine player management has been removed. Open Zenda Editor.');
        return $module;
    }
    public static function guard(array $server,array $post,array $session,string $baseUrl): void
    {
        $method=strtoupper((string)($server['REQUEST_METHOD']??'GET'));
        if(!in_array($method,['GET','HEAD','POST'],true))throw new Exception(405,'This administration page accepts GET and POST only.',['Allow'=>'GET, HEAD, POST']);
        if($method!=='POST')return;
        if((int)($server['CONTENT_LENGTH']??0)>2097152)throw new Exception(413,'The administration submission is too large.');
        if(($server['HTTP_SEC_FETCH_SITE']??'')==='cross-site')throw new Exception(403,'Submit administration forms from this website.');
        $origin=$server['HTTP_ORIGIN']??null;
        if($origin!==null&&(!is_string($origin)||self::origin($origin)===null||!self::originMatches($origin,$baseUrl,$server)))throw new Exception(403,'The administration form came from a different website.');
        $token=$post['csrf_token']??null;$expected=$session['csrf_token']??null;
        if(!is_string($token)||!is_string($expected)||strlen($expected)!==64||!hash_equals($expected,$token))throw new Exception(419,'The security token has expired. Refresh the page and try again.');
    }
    public static function originMatches(string $origin,string $baseUrl,array $server=[]): bool
    {
        $o=self::origin($origin);$b=self::origin($baseUrl);
        if($o!==null&&$o===$b)return true;
        $host=strtolower((string)($server['HTTP_HOST']??''));
        if($host!==''){
            $proto=(!empty($server['HTTPS'])&&strtolower($server['HTTPS'])==='on')?'https':'http';
            $hostPort=strpos($host,':')!==false?$host:$host.':'.($proto==='https'?443:80);
            if($o===$proto.'://'.strtolower($hostPort))return true;
        }
        $oHost=parse_url($origin,PHP_URL_HOST);$bHost=parse_url($baseUrl,PHP_URL_HOST);
        $loopbacks=['127.0.0.1','::1','localhost'];
        if(in_array($oHost,$loopbacks,true)&&in_array($bHost,$loopbacks,true))return true;
        if(is_string($oHost)&&is_string($bHost)){
            $strip=static function(string $h):string{return strpos($h,'www.')===0?substr($h,4):$h;};
            if($strip($oHost)===$strip($bHost))return true;
        }
        return false;
    }
    public static function ipMatches(string $storedIp,string $currentIp,array $server=[]): bool
    {
        if($storedIp===$currentIp)return true;
        $loopbacks=['127.0.0.1','::1','localhost','0.0.0.0'];
        if(in_array($storedIp,$loopbacks,true)&&in_array($currentIp,$loopbacks,true))return true;
        $cfIp=$server['HTTP_CF_CONNECTING_IP']??'';
        if($cfIp!==''&&($storedIp===$cfIp||$currentIp===$cfIp))return true;
        if(strpos($storedIp,':')!==false&&strpos($currentIp,':')!==false){
            $p1=@inet_pton($storedIp);$p2=@inet_pton($currentIp);
            if($p1!==false&&$p2!==false&&substr($p1,0,8)===substr($p2,0,8))return true;
        }
        return false;
    }
    private static function origin(string $url): ?string
    {
        $parts=parse_url($url);
        if(!is_array($parts)||!isset($parts['scheme'],$parts['host'])||!in_array(strtolower($parts['scheme']),['http','https'],true)||isset($parts['user'])||isset($parts['pass']))return null;
        $scheme=strtolower($parts['scheme']);return $scheme.'://'.strtolower($parts['host']).':'.($parts['port']??($scheme==='https'?443:80));
    }
    public static function headers(string $nonce): array
    {
        return ['Cache-Control'=>'no-store, private, max-age=0','Pragma'=>'no-cache','X-Frame-Options'=>'DENY','X-Content-Type-Options'=>'nosniff','Referrer-Policy'=>'same-origin','Permissions-Policy'=>'geolocation=(), microphone=(), camera=(), payment=()',
            'Content-Security-Policy'=>"default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'nonce-".$nonce."'; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'; connect-src 'self';"];
    }
}
