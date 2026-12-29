<?php
declare(strict_types=1);
namespace WebEngine\Backend\PublicSite;

/** The administrator and public selector share the template's existing color schemes. */
final class Palettes
{
    private static array $cache=[];
    public static function all(?string $root=null):array
    {
        $root=$root??dirname(__DIR__,4);
        $path=$root.'/templates/default/css/palettes.json';
        $stat=@stat($path);
        if(is_array($stat)&&isset(self::$cache[$path])&&self::$cache[$path]['mtime']===$stat['mtime']&&self::$cache[$path]['size']===$stat['size']){
            return self::$cache[$path]['data'];
        }
        $data=json_decode(file_get_contents($path),true,16,JSON_THROW_ON_ERROR);
        if(!is_array($data)||!$data)throw new \RuntimeException('Template color schemes are unavailable.');
        $seen=[];
        foreach($data as $palette){
            $id=$palette['id']??null;
            if(!is_string($id)||!preg_match('/\A[a-z][a-z0-9_-]*\z/D',$id)||isset($seen[$id])||!is_string($palette['labels']['en']??null))throw new \RuntimeException('Invalid template color scheme.');
            $seen[$id]=true;
        }
        if(!isset($seen['blue']))throw new \RuntimeException('The default blue color scheme is unavailable.');
        $result=array_values($data);
        if(is_array($stat))self::$cache[$path]=['mtime'=>$stat['mtime'],'size'=>$stat['size'],'data'=>$result];
        return $result;
    }
    public static function selected($value,array $palettes):string
    {
        return is_string($value)&&in_array($value,array_column($palettes,'id'),true)?$value:'blue';
    }
}
