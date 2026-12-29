<?php
declare(strict_types=1);
namespace WebEngine\Backend\SocialSharing;

/** Prepared content and platform links. No provider credentials or remote requests. */
final class Campaigns
{
    public const DEFAULT_REWARD_POINTS=2;
    public const MAX_REWARD_POINTS=2100000000;
    public const PLATFORMS = [
        'facebook'=>['Facebook','fa-facebook-f'], 'x'=>['X','fa-x-twitter'],
        'whatsapp'=>['WhatsApp','fa-whatsapp'], 'telegram'=>['Telegram','fa-telegram'],
        'reddit'=>['Reddit','fa-reddit-alien'],
    ];
    private array $config;
    public function __construct(array $config) { $config=self::normalize($config); self::validate($config); $this->config=$config; }
    /** Adapt deployed captions without rewriting account history or other settings. */
    public static function normalize(array $config): array
    {
        if(!is_array($config['campaigns']??null))return $config;
        foreach($config['campaigns'] as &$campaign){
            if(!is_array($campaign)||!is_array($campaign['posts']??null))continue;
            $existing=$campaign['posts'];
            unset($campaign['posts']['instagram'],$campaign['posts']['tiktok']);
            if(!array_key_exists('reddit',$campaign['posts'])){
                $captions=[
                    'en'=>'Join the MU Online community and discover your next MU Online adventure!',
                    'es'=>'¡Únete a la comunidad de MU Online y descubre tu próxima aventura en MU Online!',
                    'pt'=>'Junte-se à comunidade do MU Online e descubra sua próxima aventura no MU Online!',
                ];
                foreach(['facebook','x','telegram','whatsapp','instagram','tiktok'] as $source){
                    $text=$existing[$source]['text']??null;
                    if(is_array($text)){
                        foreach(['en','es','pt'] as $language)if(is_string($text[$language]??null)&&trim($text[$language])!=='')$captions[$language]=$text[$language];
                        break;
                    }
                }
                $active=false;
                foreach($existing as $post)if(is_array($post)&&($post['active']??null)===true){$active=true;break;}
                $campaign['posts']['reddit']=['active'=>$active,'text'=>$captions,'asset_url'=>''];
            }
        }
        unset($campaign);
        return $config;
    }
    public function enabled(): bool { return !empty($this->config['active']); }
    public function rewardPoints(): int { return $this->config['reward_points']??self::DEFAULT_REWARD_POINTS; }
    public static function httpsUrl(string $url): bool
    {
        $parts=parse_url($url);
        return filter_var($url,FILTER_VALIDATE_URL)!==false && is_array($parts)
            && ($parts['scheme']??'')==='https' && !empty($parts['host'])
            && !isset($parts['user']) && !isset($parts['pass'])
            && !preg_match('/[\x00-\x20\x7f]/',$url);
    }
    public static function validate(array $config): void
    {
        if(!is_bool($config['active']??null)||!is_array($config['campaigns']??null)||count($config['campaigns'])>12)throw new \DomainException('Invalid social sharing settings.');
        if(array_key_exists('reward_points',$config)&&(!is_int($config['reward_points'])||$config['reward_points']<1||$config['reward_points']>self::MAX_REWARD_POINTS))throw new \DomainException('Reward coins must be a whole number between 1 and '.self::MAX_REWARD_POINTS.'.');
        $ids=[];
        foreach($config['campaigns'] as $campaign){
            if(!is_array($campaign)||!is_string($campaign['id']??null)||!preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/D',$campaign['id'])||isset($ids[$campaign['id']]))throw new \DomainException('Campaign IDs must be unique, using letters, digits, dashes or underscores.');
            $ids[$campaign['id']]=true;
            if(!is_bool($campaign['active']??null)||!is_string($campaign['title']??null)||trim($campaign['title'])===''||strlen($campaign['title'])>120||!is_string($campaign['url']??null)||!self::httpsUrl($campaign['url'])||!is_array($campaign['posts']??null))throw new \DomainException('Each campaign needs a title, HTTPS link and prepared posts.');
            foreach($campaign['posts'] as $platform=>$post){
                if(!isset(self::PLATFORMS[$platform])||!is_array($post)||!is_bool($post['active']??null)||!is_array($post['text']??null))throw new \DomainException('Invalid platform settings.');
                foreach(['en','es','pt'] as $language)if(!is_string($post['text'][$language]??null)||trim($post['text'][$language])===''||strlen($post['text'][$language])>2000)throw new \DomainException('Prepare a caption for English, Spanish and Portuguese (up to 2,000 bytes each).');
                if(isset($post['asset_url'])&&(!is_string($post['asset_url'])||($post['asset_url']!==''&&!self::httpsUrl($post['asset_url']))))throw new \DomainException('Media links must use HTTPS.');
            }
        }
    }
    public function posts(string $language='en'): array
    {
        if(!$this->enabled())return [];
        if(!in_array($language,['en','es','pt'],true))$language='en';
        $posts=[];
        foreach($this->config['campaigns'] as $campaign){
            if(!$campaign['active'])continue;
            foreach(self::PLATFORMS as $platform=>$definition){
                $post=$campaign['posts'][$platform]??null;
                if(!$post||!$post['active'])continue;
                $text=trim($post['text'][$language]);$url=$campaign['url'];
                $caption=$text.(strpos($text,$url)===false?"\n".$url:'');
                switch($platform){
                    case 'facebook': $link='https://www.facebook.com/sharer/sharer.php?u='.rawurlencode($url);break;
                    case 'x': $link='https://x.com/intent/tweet?'.http_build_query(['text'=>$text,'url'=>$url],'','&',PHP_QUERY_RFC3986);break;
                    case 'whatsapp': $link='https://wa.me/?text='.rawurlencode($caption);break;
                    case 'telegram': $link='https://t.me/share/url?'.http_build_query(['url'=>$url,'text'=>$text],'','&',PHP_QUERY_RFC3986);break;
                    case 'reddit':
                        $title=preg_replace('/\s+/u',' ',trim(str_replace($url,'',$text)));
                        if(!is_string($title)||$title==='')$title=$campaign['title'];
                        if(preg_match('/\A.{1,300}/us',$title,$match))$title=trim($match[0]);
                        else $title=trim(substr((string)preg_replace('/[^\x20-\x7e]/','',$title),0,300))?:'MU Online community';
                        $link='https://www.reddit.com/submit?'.http_build_query(['url'=>$url,'title'=>$title],'','&',PHP_QUERY_RFC3986);break;
                }
                $posts[]=['campaign'=>$campaign['id'],'title'=>$campaign['title'],'platform'=>$platform,'name'=>$definition[0],'icon'=>$definition[1],
                    'caption'=>$caption,'share_url'=>$link,'asset_url'=>(string)($post['asset_url']??''),'manual'=>false];
            }
        }
        return $posts;
    }
    public function find(string $campaign,string $platform): ?array
    {
        foreach($this->posts() as $post)if($post['campaign']===$campaign&&$post['platform']===$platform)return $post;
        return null;
    }
}
