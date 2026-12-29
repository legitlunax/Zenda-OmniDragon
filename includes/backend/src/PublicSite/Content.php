<?php
declare(strict_types=1);
namespace WebEngine\Backend\PublicSite;

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\CharacterLimits;
use WebEngine\Backend\Game\Features;

/** Validated display content, independent of gameplay configuration and database writes. */
final class Content
{
    private Repository $config;
    private string $root;
    private $newsReader;
    private ?array $palettes = null;

    public function __construct(Repository $config, string $root, ?callable $newsReader = null)
    {
        $this->config=$config; $this->root=$root; $this->newsReader=$newsReader;
    }

        public static function fields(): array
    {
        return Dataset::instance()->fields();
    }

        public static function tables(): array
    {
        return Dataset::instance()->tables();
    }

    public static function links(): array
    {
        return Dataset::instance()->links();
    }

    public static function promotionAreas():array
    {
        return Dataset::instance()->promotionAreas();
    }

    public static function cardDefinitions():array
    {
        return Dataset::instance()->cards();
    }

    private static function cardDescriptionKey(string $key):string
    {
        return ['rankings_system'=>'rankings_desc','guilds_panel'=>'guilds_desc'][$key]??$key.'_desc';
    }

    public static function defaults(bool $withCommands = true): array
    {
        $dataset=Dataset::instance();
        $data=[];
        foreach(self::fields() as $key=>$field)$data[$key]=$field[2];
        if($withCommands)$data['commands']=self::defaultCommands();
        $data['maps']=array_map(static function($row){return ['name'=>$row[0],'level'=>$row[1],'zen'=>$row[2]];},$dataset->maps());
        $data['mixes']=[];
        foreach($dataset->mixes() as $row)$data['mixes'][]=['name'=>$row['name'],'rate'=>$row['rate'],'group'=>$row['group']];
        $data['vip']=$dataset->vip();
        $data['systems']=[];
        foreach($dataset->systems() as $row)$data['systems'][]=['name'=>$row['name'],'enabled'=>$row['enabled']];
        $data['footer']=[];
        foreach($dataset->footerGroups() as $section=>$links)foreach($links as $link)$data['footer'][]=['section'=>$section,'link'=>$link];
        $data['news_limit']=$dataset->newsLimit();
        $data['cards']=$dataset->defaultCards();
        $data['promotions']=[];
        $data['footer_options']=['show_tagline'=>true,'show_discord'=>true];
        return $data;
    }
    /** The command descriptions of every listed language. */
    private static function defaultCommands(): array
    {
        $data=[];
        foreach(Dataset::instance()->commands() as $index=>$command){
            $row=['command'=>$command];
            foreach(array_slice(array_keys(\WebEngine\Backend\Localization\Catalog::locales()),0,8) as $locale)$row[$locale]=Copy::get('command-descriptions',$locale)[$index]??'';
            $data[]=$row;
        }
        return $data;
    }

    /**
     * The stored public content. The command descriptions are only rendered by
     * the information page and the administration editor, so a page that shows
     * the public content does not build them.
     */
    public function settings(bool $withCommands = true): array
    {
        $stored=$this->config->legacy()['public_content']??[];
        return array_replace(self::defaults($withCommands),is_array($stored)?$stored:[]);
    }

    private static function text($value,string $label,int $limit=300):string
    {
        if(!is_string($value)||strlen($value)>$limit||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$value))throw new \DomainException($label.' must be valid text.');
        return trim($value);
    }

    private static function value($value,string $type,string $label)
    {
        if($type==='bool'){
            if(!in_array($value,['0','1',0,1,false,true],true))throw new \DomainException($label.' must be enabled or disabled.');
            return (bool)$value;
        }
        if(in_array($type,['int','percent'],true)){
            $number=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>$type==='percent'?100:2000000000]]);
            if($number===false)throw new \DomainException($label.' is outside its allowed range.');
            return $number;
        }
        $text=self::text($value,$label);
        $choices=['group'=>['upgrade','equipment','materials'],'section'=>['explore','account','community','legal'],'link'=>array_keys(self::links()),'locale'=>array_keys(\WebEngine\Backend\Localization\Catalog::locales()),'area'=>array_keys(self::promotionAreas())];
        if(isset($choices[$type])&&!in_array($text,$choices[$type],true))throw new \DomainException('Choose a valid '.$label.'.');
        return $text;
    }

    public static function validate(array $input):array
    {
        $result=[];
        $options=$input['footer_options']??[];
        if(!is_array($options))throw new \DomainException('Invalid footer options.');
        foreach(['show_tagline','show_discord'] as $key)$result['footer_options'][$key]=self::value($options[$key]??true,'bool','Footer visibility');
        foreach(self::fields() as $key=>$field)$result[$key]=self::value($input[$key]??null,$field[1],$field[0]);
        if($result['max_level']<1)throw new \DomainException('Maximum level must be positive.');
        foreach(self::tables() as $table=>$definition){
            if(!is_array($input[$table]??null)||count($input[$table])>101)throw new \DomainException($definition[0].' supports up to 100 rows.');
            $result[$table]=[];
            $first=array_key_first($definition[1]);
            foreach($input[$table] as $row){
                if(!is_array($row))throw new \DomainException('Invalid '.$definition[0].' row.');
                if(($row['remove']??'')==='1'||($row[$first]??'')==='')continue;
                $clean=[];
                foreach($definition[1] as $key=>$column)$clean[$key]=self::value($row[$key]??($table==='commands'&&$key!=='command'?'':null),$column[1],$column[0]);
                $result[$table][]=$clean;
            }
            if(count($result[$table])>100)throw new \DomainException($definition[0].' supports up to 100 rows.');
        }
        $result['news_limit']=self::value($input['news_limit']??null,'int','Homepage news count');
        if($result['news_limit']<1||$result['news_limit']>20)throw new \DomainException('Homepage news count must be between 1 and 20.');
        if(!is_array($input['cards']??[])||count($input['cards']??[])>count(self::cardDefinitions()))throw new \DomainException('Choose up to six homepage systems.');
        $result['cards']=[];
        foreach($input['cards']??[] as $card){
            if($card==='')continue;
            if(!is_string($card)||!isset(self::cardDefinitions()[$card]))throw new \DomainException('Choose a valid homepage system.');
            if(!in_array($card,$result['cards'],true))$result['cards'][]=$card;
        }
        return $result;
    }

    private function availabilityContext(): array
    {
        $availability=$this->availabilityContextRaw();
        return $availability;
    }

    private function availabilityContextRaw(): array
    {
        $availability=Dataset::instance()->availability();
        $disabled=$this->config->json('backend',[])['modules']['legacy_disabled']??[];
        $inactiveRoutes=[];
        foreach($this->config->json('usercp',[]) as $entry){
            if(!is_array($entry))continue;
            $link=trim((string)($entry['link']??''),'/');
            if(strpos($link,'usercp/')===0&&empty($entry['active']))$inactiveRoutes[$link]=true;
        }
        $newRankingsActive=in_array(($this->config->xml('newrankings')??[])['active']??true,[true,1,'1'],true);
        return ['availability'=>$availability,'disabled'=>$disabled,'inactive_routes'=>$inactiveRoutes,'newrankings_active'=>$newRankingsActive];
    }

    private function available(string $key, ?array $context = null): bool
    {
        $context=$context??$this->availabilityContextRaw();
        $availability=$context['availability'];
        $modules=$availability['modules'];
        if(isset($modules[$key])&&in_array($modules[$key],$context['disabled'],true))return false;
        $json=$availability['json'];
        $xml=$availability['xml'];
        $settings=isset($json[$key])?$this->config->json($json[$key],[]):(isset($xml[$key])?($this->config->xml($xml[$key])??[]):[]);
        if($key!=='guilds'&&isset($settings['active'])&&!in_array($settings['active'],[true,1,'1'],true))return false;
        if($key==='guilds'&&!in_array($settings['show_in_rankings']??true,[true,1,'1'],true))return false;
        if($key==='guilds'&&!$context['newrankings_active'])return false;
        $routes=$availability['routes'];
        if(isset($routes[$key],$context['inactive_routes']['usercp/'.$routes[$key]]))return false;
        return true;
    }

    public function read(string $locale,bool $homepage):array
    {
        $settings=$this->settings(false);$site=$this->config->legacy();
        if($this->palettes===null)$this->palettes=Palettes::all($this->root);
        $news=$homepage&&$this->newsReader?($this->newsReader)((int)$settings['news_limit']):[];
        $cards=[];
        $definitions=self::cardDefinitions();
        // Public content owns promotional visibility. Destination modules still enforce
        // their activation/access rules; hiding a UserCP menu item must not hide a card.
        foreach($settings['cards'] as $key)if(isset($definitions[$key]))$cards[]=['key'=>$key,'icon'=>$definitions[$key][0],'route'=>$definitions[$key][1]];
        $footer=[];
        $links=self::links();
        $availabilityContext=$this->availabilityContextRaw();
        foreach($settings['footer'] as $row){
            $key=$row['link'];
            if(!isset($links[$key])||!$this->available($key,$availabilityContext))continue;
            $url=$key==='discord'?self::url($site['social_link_discord']??''):$links[$key][0];
            if($key==='discord'&&$url==='')continue;
            $footer[$row['section']][]=['key'=>$key,'route'=>$url,'external'=>$key==='discord'];
        }
        $chatEnabled=!empty($site['community_chat_enabled'])&&preg_match('/^[0-9]{15,22}$/D',(string)($site['community_chat_server']??''))&&preg_match('/^[0-9]{15,22}$/D',(string)($site['community_chat_channel']??''));
        $copy=['home'=>Copy::get('home',$locale),'systems'=>Copy::get('systems',$locale),'footer'=>Copy::get('footer',$locale)];
        foreach($settings['promotions'] as $promotion){
            if($promotion['locale']!==$locale||!isset(self::promotionAreas()[$promotion['area']]))continue;
            [$group,$key]=self::promotionAreas()[$promotion['area']];$copy[$group][$key]=$promotion['text'];
        }
        foreach($cards as &$card){
            $card['title']=$copy['systems'][$card['key']]??$definitions[$card['key']][2];
            $card['description']=$copy['systems'][self::cardDescriptionKey($card['key'])]??'';
        }unset($card);
        return ['palettes'=>$this->palettes,'default_palette'=>Palettes::selected($site['template_color_scheme']??null,$this->palettes),
            'news'=>array_slice(is_array($news)?$news:[],0,(int)$settings['news_limit']), 'cards'=>$cards,'footer'=>$footer,
            'footer_options'=>array_replace(['show_tagline'=>true,'show_discord'=>true],is_array($settings['footer_options']??null)?$settings['footer_options']:[]),
            'copy'=>$copy,'discord'=>self::url($site['social_link_discord']??''),'chat'=>['enabled'=>(bool)$chatEnabled,'server'=>$chatEnabled?$site['community_chat_server']:'','channel'=>$chatEnabled?$site['community_chat_channel']:'']];
    }

    public static function url($value):string
    {
        if(!is_string($value)||!filter_var($value,FILTER_VALIDATE_URL))return '';
        $parts=parse_url($value);
        return is_array($parts)&&in_array(strtolower($parts['scheme']??''),['http','https'],true)&&!isset($parts['user'])&&!isset($parts['pass'])&&!preg_match('/[\x00-\x20\x7f]/',$value)?$value:'';
    }

    public function information(string $locale,array $classes):array
    {
        $data=$this->settings();$site=$this->config->legacy();
        $data['max_stats']=CharacterLimits::maximum($this->config->json('characterpanel',[]));
        $data['capacity']=$site['maximum_online']??'';
        $data['master']=Features::supports('master_progression')?($site['server_info_masterexp']??''):'';
        $guild=$this->config->json('guilds',[]);
        $data['guild_members']=min(Features::limit('guild_members')??65535,(int)($guild['max_members']??40));
        $data['classes']=[];
        // The class vocabulary owns the published name of a class code, so the
        // information page never publishes a neutral numeric placeholder.
        foreach($classes as $id=>$class)if((int)$id%16===0&&isset($class[0]))$data['classes'][]=\WebEngine\Backend\Game\CharacterClasses::name((int)$id,$classes);
        $dataset=Dataset::instance();$mixIcons=[];
        foreach($dataset->mixes() as $row)$mixIcons[$row['name']]=$row['icon'];
        foreach($data['mixes'] as &$mix)$mix['icon']=$mixIcons[$mix['name']]??'fa-hammer';
        unset($mix);
        $descriptions=Copy::get('command-descriptions',$locale);
        $defaultCommands=self::defaults()['commands'];
        foreach($data['commands'] as $i=>&$command){
            $text=$command[$locale]??'';
            if($text===''&&($command['command']??null)===($defaultCommands[$i]['command']??null)&&($command['en']??null)===($defaultCommands[$i]['en']??null))$text=$descriptions[$i]??'';
            $command['description']=$text!==''?$text:($command['en']??'');
        }
        unset($command);
        $icons=[];foreach($dataset->systems() as $row)$icons[$row['name']]=$row['icon'];
        foreach($data['systems'] as &$system){
            $system['icon']=$icons[$system['name']]??'fa-gears';
            if($system['name']==='Gens System'&&!Features::supports('gens'))$system['enabled']=false;
        }unset($system);
        return $data;
    }
}
