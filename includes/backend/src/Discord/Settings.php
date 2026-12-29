<?php
declare(strict_types=1);
namespace WebEngine\Backend\Discord;

final class Settings
{
    public const DEFAULT_REWARD_POINTS=50;
    public const MAX_REWARD_POINTS=2100000000;
    private array $config;
    public static function defaults():array { return ['active'=>true,'client_id'=>'','client_secret'=>'','redirect_uri'=>'','reward_points'=>self::DEFAULT_REWARD_POINTS]; }
    public function __construct(array $config) { $this->config=array_replace(self::defaults(),$config);self::validate($this->config); }
    public static function validate(array $config):void
    {
        $config=array_replace(self::defaults(),$config);
        if(!is_bool($config['active'])||!is_int($config['reward_points'])||$config['reward_points']<1||$config['reward_points']>self::MAX_REWARD_POINTS)throw new \DomainException('Choose a whole Discord reward amount between 1 and '.self::MAX_REWARD_POINTS.'.');
        if(!is_string($config['client_id'])||($config['client_id']!==''&&!preg_match('/\A[1-9][0-9]{16,19}\z/D',$config['client_id'])))throw new \DomainException('Enter the Discord application client ID.');
        if(!is_string($config['client_secret'])||strlen($config['client_secret'])>512||preg_match('/[\x00-\x20\x7f]/',$config['client_secret']))throw new \DomainException('Enter a valid Discord client secret.');
        if(!is_string($config['redirect_uri'])||($config['redirect_uri']!==''&&!self::validRedirect($config['redirect_uri'])))throw new \DomainException('Use an absolute HTTPS callback URL, or a local HTTP callback, without credentials, query or fragment.');
    }
    public static function validRedirect(string $url):bool
    {
        $parts=parse_url($url);
        if(strlen($url)>500||filter_var($url,FILTER_VALIDATE_URL)===false||!is_array($parts)||empty($parts['host'])||isset($parts['user'],$parts['pass'])||isset($parts['user'])||isset($parts['pass'])||isset($parts['query'])||isset($parts['fragment'])||preg_match('/[\x00-\x20\x7f]/',$url))return false;
        return ($parts['scheme']??'')==='https'||(($parts['scheme']??'')==='http'&&in_array(strtolower($parts['host']),['localhost','127.0.0.1','[::1]'],true));
    }
    public function enabled():bool { return $this->config['active']; }
    public function configured():bool { return $this->config['client_id']!==''&&$this->config['client_secret']!==''&&$this->config['redirect_uri']!==''; }
    public function rewardPoints():int { return $this->config['reward_points']; }
    public function clientId():string { return $this->config['client_id']; }
    public function clientSecret():string { return $this->config['client_secret']; }
    public function redirectUri():string { return $this->config['redirect_uri']; }
    public function configurationFingerprint():string { return hash('sha256',json_encode($this->config,JSON_THROW_ON_ERROR)); }
    public function authorizeUrl(string $state):string
    {
        if(!$this->enabled()||!$this->configured())throw new \DomainException('Discord linking is not configured or is disabled.');
        if(!preg_match('/\A[A-Za-z0-9_-]{32,128}\z/D',$state))throw new \DomainException('Invalid Discord authorization state.');
        return 'https://discord.com/oauth2/authorize?'.http_build_query(['client_id'=>$this->clientId(),'response_type'=>'code','redirect_uri'=>$this->redirectUri(),'scope'=>'identify','state'=>$state,'prompt'=>'consent'],'','&',PHP_QUERY_RFC3986);
    }
}
