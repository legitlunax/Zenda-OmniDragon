<?php
declare(strict_types=1);
namespace WebEngine\Backend\PublicSite;

/**
 * The cover images an article may carry.
 *
 * The pictures live in the template of the website, so a cover is served by
 * the same origin as the article that shows it. This reader only lists the
 * images the template owns; it never uploads, moves or rewrites a picture.
 */
final class NewsImages
{
    private const EXTENSIONS=['webp'=>'image/webp','png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','gif'=>'image/gif'];

    private string $directory;
    private string $base;
    private string $path;

    /**
     * @param string $directory Where the pictures live on this server.
     * @param string $base The public address the pictures are served from.
     * @param string $path The address of the folder relative to the site root.
     */
    public function __construct(string $directory, string $base, string $path='')
    {
        $this->directory=rtrim($directory,'/\\').'/';
        $this->base=rtrim($base,'/\\').'/';
        $this->path=$path===''?$this->base:rtrim($path,'/\\').'/';
    }

    /**
     * Every picture the template offers, in a stable order.
     *
     * @return array<int,array{file:string,url:string,name:string,bytes:int}>
     */
    public function available(): array
    {
        if(!is_dir($this->directory)||!is_readable($this->directory))return [];
        $entries=[];
        foreach(scandir($this->directory)?:[] as $entry){
            if($entry==='.'||$entry==='..')continue;
            $extension=strtolower((string)pathinfo($entry,PATHINFO_EXTENSION));
            if(!isset(self::EXTENSIONS[$extension]))continue;
            $path=$this->directory.$entry;
            if(!is_file($path)||!is_readable($path))continue;
            $size=filesize($path);
            $entries[]=[
                'file'=>$entry,
                'url'=>$this->base.$entry,
                'name'=>self::label($entry),
                'bytes'=>is_int($size)?$size:0,
            ];
        }
        usort($entries,static fn(array $a,array $b): int => strcasecmp($a['file'],$b['file']));
        return $entries;
    }

    /**
     * Whether a file name belongs to the pictures this template offers.
     *
     * The name never carries a directory: an editor can only choose a picture
     * of the folder, never a path somewhere else on the server.
     */
    public function owns(string $file): bool
    {
        $file=trim($file);
        if($file===''||strpbrk($file,"/\\")!==false||strpos($file,'..')!==false)return false;
        if(!isset(self::EXTENSIONS[strtolower((string)pathinfo($file,PATHINFO_EXTENSION))]))return false;
        return is_file($this->directory.$file);
    }

    /** The public address of a picture the template owns. */
    public function url(string $file): string
    {
        return $this->base.$file;
    }

    /**
     * The address of a picture relative to the site root.
     *
     * An article keeps this one: the website may be served from another
     * address tomorrow, and the picture travels with the article.
     */
    public function path(string $file): string
    {
        return $this->path.$file;
    }

    /** The readable name of a picture: its file name without the extension. */
    private static function label(string $file): string
    {
        $name=(string)pathinfo($file,PATHINFO_FILENAME);
        return ucwords(str_replace(['-','_'],' ',$name));
    }
}
