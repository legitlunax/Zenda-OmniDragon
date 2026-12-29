<?php
declare(strict_types=1);
namespace WebEngine\Backend\PublicSite;
use WebEngine\Backend\Http\Url;
require_once dirname(__DIR__).'/Localization/Catalog.php';
require_once dirname(__DIR__).'/Http/Url.php';

/** Public metadata uses the configured origin, never an untrusted request host. */
final class Seo
{
    public static function base(array $config,string $fallback): string
    {
        $url=(string)($config['website_public_url']??'');
        if($url==='')$url=$fallback;
        $parts=parse_url($url);
        if(!$parts||!in_array($parts['scheme']??'',['https','http'],true)||empty($parts['host'])||isset($parts['user'])||isset($parts['pass'])||isset($parts['query'])||isset($parts['fragment']))throw new \InvalidArgumentException('Set a valid public website URL.');
        return rtrim($url,'/').'/';
    }
    /**
     * The origin this installation publishes itself under.
     *
     * `website_public_url` is the operator's authority and wins whenever it
     * is a valid absolute URL. Without it the origin is detected from the
     * request, so an installation that lives in a subfolder keeps its own base
     * path instead of inheriting a foreign host. The maintenance page is never
     * an origin: it is the offline redirect destination, nothing more.
     */
    public static function origin(array $config,array $server,string $root): string
    {
        $configured=(string)($config['website_public_url']??'');
        if($configured!=='')return self::base($config,'');
        return Url::fromServer($server,$root)->base();
    }
    public static function build(array $config,array $request,string $language,string $fallback,array $news=[]): array
    {
        $base=self::base($config,$fallback);$brand=(string)($config['server_name']??'MU Online');
        $language=isset(\WebEngine\Backend\Localization\Catalog::locales()[$language])?$language:'en';
        $copy=\WebEngine\Backend\Localization\Catalog::runtime()->group('seo',$language);
        $page=is_string($request['page']??null)?$request['page']:'';
        if($page==='newrankings')$page='rankings';
        $sub=is_string($request['subpage']??null)?$request['subpage']:'';
        $pages=$copy['pages']??[];
        $label=$pages[$page]??$brand;
        $path=$page===''?'':rawurlencode($page).'/';$indexable=isset($pages[$page]);$article=null;
        if($page==='character'&&is_string($request['name']??null)&&preg_match('/^[A-Za-z0-9_]{4,10}$/D',$request['name'])){
            $label=$request['name'].' — Character Armory';$path='character/'.rawurlencode($request['name']).'/';$indexable=!empty($config['player_profiles']);
        }
        if($page==='character-market'){$label='Character Market';$indexable=!isset($request['inspect']);}
        // Useful browser-tab titles do not make private account routes indexable.
        $privatePages=$copy['privatePages']??[];
        if(isset($privatePages[$page]))$label=$privatePages[$page];
        if($page==='lottery')$label=\WebEngine\Backend\Localization\Catalog::runtime()->group('lottery',$language)['title']??'Lottery';
        if($page==='usercp'){
            $accountPages=$copy['accountPages']??[];
            if(isset($accountPages[$sub]))$label=$accountPages[$sub];
        }
        if($page==='news'&&ctype_digit($sub)){
            $path='news/'.(int)$sub.'/';$indexable=false;
            foreach($news as $row)if((string)($row['news_id']??'')===(string)(int)$sub){$article=$row;$label=self::plain((string)base64_decode((string)$row['news_title'],true));$indexable=true;break;}
        }elseif($sub!==''&&in_array($page,['newrankings','rankings','guides','changelogs'],true)&&preg_match('/^[A-Za-z0-9_-]+$/D',$sub)){
            $path.=rawurlencode($sub).'/';$label.=' — '.ucwords(str_replace(['-','_'],' ',$sub));
        }elseif($page==='profile'){
            $parts=explode('/',trim(is_string($request['request']??null)?$request['request']:'' ,'/'));
            $name=$parts[0]==='req'?($parts[1]??''):'';
            if(in_array($sub,['player','guild'],true)&&preg_match('/^[A-Za-z0-9_]{1,10}$/D',$name)&&!empty($config[$sub==='guild'?'guild_profiles':'player_profiles'])){
                $path='profile/'.$sub.'/req/'.rawurlencode($name).'/';$label=$name.' — '.($sub==='guild'?'Guild':'MU Online character');$indexable=true;
            }
        }elseif($sub!==''){$path.=rawurlencode($sub).'/';$indexable=false;}
        $description=self::plain((string)($config['website_meta_description']??''));
        $details=trim((string)($config['server_info_season']??'').' · EXP '.(string)($config['server_info_exp']??'').' · Drop '.(string)($config['server_info_drop']??''));
        if($page!==''&&isset($pages[$page]))$description=$label.' | '.$brand.'. '.$details.'. '.$copy['description'];
        if($article)$description=$label.' — '.$brand.' MU Online. '.$details;
        if($description==='')$description=$brand.' MU Online. '.$details;
        $title=$page===''?((string)($config['website_title']??'')?:$brand.' | MU Online '.(string)($config['server_info_season']??'')):$label.' | '.$brand;
        $image=(string)($config['website_social_image']??'');
        if(!filter_var($image,FILTER_VALIDATE_URL)||!in_array(parse_url($image,PHP_URL_SCHEME),['http','https'],true))$image=$base.'templates/'.rawurlencode((string)($config['website_template']??'default')).'/img/zenda-guilds-hero.png';
        $canonical=$base.$path;$robots=$indexable?'index, follow, max-image-preview:large':'noindex, follow';
        $html_language=\WebEngine\Backend\Localization\Catalog::locales()[$language][2]??'en';
        $graph=[['@type'=>'WebSite','@id'=>$base.'#website','url'=>$base,'name'=>$brand,'inLanguage'=>$html_language],['@type'=>'Organization','@id'=>$base.'#organization','name'=>$brand,'url'=>$base]];
        $social=[];foreach(['facebook','instagram','discord'] as $network){$link=$config['social_link_'.$network]??'';if(is_string($link)&&filter_var($link,FILTER_VALIDATE_URL)&&parse_url($link,PHP_URL_SCHEME)==='https')$social[]=$link;}
        if($social)$graph[1]['sameAs']=$social;
        $graph[]=['@type'=>$article?'NewsArticle':'WebPage','@id'=>$canonical.'#page','url'=>$canonical,'name'=>$title,'description'=>$description,'inLanguage'=>$html_language,'isPartOf'=>['@id'=>$base.'#website']];
        if($article){$graph[2]['headline']=$label;$graph[2]['image']=[$image];if(is_numeric($article['news_date']??null))$graph[2]['datePublished']=gmdate('c',(int)$article['news_date']);$graph[2]['publisher']=['@id'=>$base.'#organization'];}
        return compact('base','title','description','canonical','robots','language','image','brand','article','graph','html_language');
    }
    private static function plain(string $text): string { return trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags($text),ENT_QUOTES|ENT_HTML5,'UTF-8'))??''); }
    public static function head(array $meta): string
    {
        $e=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $html='<title>'.$e($meta['title']).'</title><meta name="description" content="'.$e($meta['description']).'"><meta name="robots" content="'.$e($meta['robots']).'"><link rel="canonical" href="'.$e($meta['canonical']).'">';
        foreach(['type'=>$meta['article']?'article':'website','site_name'=>$meta['brand'],'title'=>$meta['title'],'description'=>$meta['description'],'url'=>$meta['canonical'],'image'=>$meta['image'],'image:alt'=>$meta['brand'].' MU Online','locale'=>(\WebEngine\Backend\Localization\Catalog::locales()[$meta['language']][3]??'en_US')] as $key=>$value)$html.='<meta property="og:'.$key.'" content="'.$e($value).'">';
        foreach(['card'=>'summary_large_image','title'=>$meta['title'],'description'=>$meta['description'],'image'=>$meta['image']] as $key=>$value)$html.='<meta name="twitter:'.$key.'" content="'.$e($value).'">';
        if(strpos($meta['robots'],'noindex')===false)$html.='<script type="application/ld+json">'.json_encode(['@context'=>'https://schema.org','@graph'=>$meta['graph']],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).'</script>';
        return $html;
    }
    public static function sitemap(string $base,array $pages,array $news): string
    {
        $e=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_XML1,'UTF-8');
        $xml='<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach($pages as $page)$xml.='<url><loc>'.$e($base.($page===''?'':$page.'/')).'</loc></url>';
        foreach($news as $row)if(ctype_digit((string)($row['news_id']??''))){$xml.='<url><loc>'.$e($base.'news/'.(int)$row['news_id'].'/').'</loc>';if(is_numeric($row['news_date']??null))$xml.='<lastmod>'.gmdate('c',(int)$row['news_date']).'</lastmod>';$xml.='</url>';}
        return $xml.'</urlset>';
    }
}
