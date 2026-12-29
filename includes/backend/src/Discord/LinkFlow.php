<?php
declare(strict_types=1);
namespace WebEngine\Backend\Discord;

/** Session-bound authorization; only a verified Discord response can create a link. */
final class LinkFlow
{
    public const SESSION_KEY='discord_link_oauth';
    public const LIFETIME=600;
    private Settings $settings;
    private Client $client;
    private Links $links;
    private $clock;
    public function __construct(Settings $settings,Client $client,Links $links,?callable $clock=null)
    {
        $this->settings=$settings;$this->client=$client;$this->links=$links;
        $this->clock=$clock??static function():int{return time();};
    }
    private function ready():void
    {
        if(!$this->settings->enabled()||!$this->settings->configured())throw new \DomainException('Discord linking is not available yet.');
    }
    public function begin(int $id,string $username):string
    {
        $this->ready();
        $state=$this->links->state($id,$username);
        if(!empty($state['linked']))throw new \DomainException('Your account already has a permanent Discord link.');
        $nonce=bin2hex(random_bytes(32));
        $_SESSION[self::SESSION_KEY]=['state'=>$nonce,'issued_at'=>(int)($this->clock)(),'user_id'=>$id,'username'=>$username,'fingerprint'=>$this->settings->configurationFingerprint()];
        return $this->settings->authorizeUrl($nonce);
    }
    public function complete(int $id,string $username,array $query):array
    {
        $pending=$_SESSION[self::SESSION_KEY]??null;$supplied=$query['state']??null;
        if(!is_array($pending)||!is_string($supplied)||!is_string($pending['state']??null)||!hash_equals($pending['state'],$supplied))throw new \DomainException('Discord authorization expired or is invalid. Start linking again.');
        // A valid nonce is single-use even if consent, verification or delivery fails.
        unset($_SESSION[self::SESSION_KEY]);
        $now=(int)($this->clock)();
        if(($pending['user_id']??null)!==$id||($pending['username']??null)!==$username||!is_int($pending['issued_at']??null)||$pending['issued_at']>$now||$now-$pending['issued_at']>=self::LIFETIME)throw new \DomainException('Discord authorization expired or belongs to a different game account.');
        $this->ready();
        if(($pending['fingerprint']??null)!==$this->settings->configurationFingerprint())throw new \DomainException('Discord settings changed. Start linking again.');
        if(isset($query['error']))throw new \DomainException('Discord linking was cancelled. Your account remains unlinked.');
        $code=$query['code']??null;
        if(!is_string($code)||$code===''||strlen($code)>2048||preg_match('/[\x00-\x20\x7f]/',$code))throw new \DomainException('Discord did not return a valid authorization code.');
        $profile=$this->client->verifiedProfile($code);
        return $this->links->link($id,$username,$profile);
    }
}
