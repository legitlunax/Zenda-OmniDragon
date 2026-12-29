<?php
declare(strict_types=1);
namespace WebEngine\Backend\Discord;

/** Authorization codes and tokens stay in request memory and are never logged. */
final class Client
{
    private Settings $settings;
    private $transport;
    public function __construct(Settings $settings,?callable $transport=null) { $this->settings=$settings;$this->transport=$transport; }
    public function verifiedProfile(string $code):array
    {
        if(!$this->settings->enabled()||!$this->settings->configured())throw new \DomainException('Discord linking is unavailable.');
        if($code===''||strlen($code)>2048||preg_match('/[\x00-\x20\x7f]/',$code))throw new \DomainException('Invalid Discord authorization code.');
        $body=http_build_query(['client_id'=>$this->settings->clientId(),'client_secret'=>$this->settings->clientSecret(),'grant_type'=>'authorization_code','code'=>$code,'redirect_uri'=>$this->settings->redirectUri()],'','&',PHP_QUERY_RFC3986);
        $token=$this->request('POST','https://discord.com/api/oauth2/token',['Content-Type: application/x-www-form-urlencoded','Accept: application/json'],$body);
        if(strcasecmp((string)($token['token_type']??''),'Bearer')!==0||!is_string($token['access_token']??null)||!preg_match('/\A[^\x00-\x20\x7f]{1,4096}\z/D',$token['access_token'])||!in_array('identify',preg_split('/\s+/',(string)($token['scope']??''))?:[],true))throw new \RuntimeException('Discord did not authorize identity verification.');
        $user=$this->request('GET','https://discord.com/api/v10/users/@me',['Accept: application/json','Authorization: Bearer '.$token['access_token']]);
        $id=$user['id']??null;$username=$user['username']??null;$display=$user['global_name']??$username;
        if(!is_string($id)||!preg_match('/\A[1-9][0-9]{16,19}\z/D',$id)||!self::validName($username)||!self::validName($display)||!empty($user['bot']))throw new \RuntimeException('Discord returned an invalid user identity.');
        $avatar='';
        if(is_string($user['avatar']??null)&&preg_match('/\A(?:a_)?[a-f0-9]{32}\z/D',$user['avatar']))$avatar='https://cdn.discordapp.com/avatars/'.$id.'/'.$user['avatar'].'.png?size=128';
        return ['id'=>$id,'username'=>$username,'display_name'=>$display,'profile_url'=>'https://discord.com/users/'.$id,'avatar_url'=>$avatar];
    }
    public static function validName($name):bool { return is_string($name)&&trim($name)!==''&&strlen($name)<=128&&preg_match('//u',$name)===1&&!preg_match('/[\x00-\x1f\x7f]/',$name); }
    private function request(string $method,string $url,array $headers,string $body=''):array
    {
        try {
            if($this->transport!==null)$response=($this->transport)($method,$url,$headers,$body);
            else {
                if(!function_exists('curl_init'))throw new \RuntimeException('Discord transport unavailable.');
                $handle=curl_init($url);$received='';
                if($handle===false)throw new \RuntimeException('Discord transport unavailable.');
                curl_setopt_array($handle,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_REDIR_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_CONNECTTIMEOUT=>2,CURLOPT_TIMEOUT=>6,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_NOSIGNAL=>true,CURLOPT_USERAGENT=>'MU Online Community Rewards/1.0',CURLOPT_WRITEFUNCTION=>static function($handle,$chunk)use(&$received){if(strlen($received)+strlen($chunk)>65536)return 0;$received.=$chunk;return strlen($chunk);}]);
                if($method==='POST')curl_setopt($handle,CURLOPT_POSTFIELDS,$body);
                $ok=curl_exec($handle);$status=(int)curl_getinfo($handle,CURLINFO_HTTP_CODE);curl_close($handle);
                $response=['status'=>$ok===false?0:$status,'body'=>$received];
            }
            if(!is_array($response)||($response['status']??0)!==200||!is_string($response['body']??null)||strlen($response['body'])>65536)throw new \RuntimeException('Discord verification failed.');
            $data=json_decode($response['body'],true,32,JSON_THROW_ON_ERROR);
            if(!is_array($data))throw new \RuntimeException('Discord verification failed.');
            return $data;
        } catch(\Throwable $error) { throw new \RuntimeException('Discord verification is temporarily unavailable. Please try again.'); }
    }
}
