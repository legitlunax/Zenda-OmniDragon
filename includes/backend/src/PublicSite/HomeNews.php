<?php
declare(strict_types=1);
namespace WebEngine\Backend\PublicSite;

/** Prepare article thumbnails without loading CMS bootstrap or running cache producers. */
final class HomeNews
{
    private string $directory;
    private string $base;
    private string $images;
    public function __construct(string $directory,string $base,string $images)
    {
        $this->directory=rtrim($directory,'/\\').'/';$this->base=$base;$this->images=$images;
    }
    public function prepare(array $articles):array
    {
        foreach($articles as &$article)$article['thumbnail']=$this->thumbnail((int)$article['news_id']);
        unset($article);
        return $articles;
    }
    private function thumbnail(int $id):string
    {
        $fallbacks=['home-news-bg.webp','zenda-blue-citadel.webp','events/event-chaos.webp','zenda-rankings-hero-v2.webp'];
        $fallback=$this->images.$fallbacks[abs($id%count($fallbacks))];
        $file=$this->directory.'news_'.$id.'.cache';
        if(!is_file($file))return $fallback;
        $content=file_get_contents($file);
        if(!$content||stripos($content,'<img')===false)return $fallback;
        $document=new \DOMDocument();$previous=libxml_use_internal_errors(true);
        try{$document->loadHTML('<?xml encoding="UTF-8">'.$content,LIBXML_NONET);}
        finally{libxml_clear_errors();libxml_use_internal_errors($previous);}
        // The address of a picture is read by the one owner of the article
        // pictures, so the overview and the article page name the same one.
        $images=new ArticleImages($this->base);
        foreach($document->getElementsByTagName('img') as $image){
            $address=$images->address(trim($image->getAttribute('src')));
            if($address!=='')return $address;
        }
        return $fallback;
    }
}
