<?php
declare(strict_types=1);
namespace WebEngine\Backend\Security;
use WebEngine\Backend\Support\SafePath;

/** A manifest refers only to trusted PHP files already deployed in its plugin directory. */
final class PluginManifest
{
    public static function parse(string $raw): array
    {
        if($raw===''||strlen($raw)>262144||stripos($raw,'<!DOCTYPE')!==false||stripos($raw,'<!ENTITY')!==false)throw new \DomainException('Upload a valid XML manifest of up to 256 KB without external entities.');
        $before=libxml_use_internal_errors(true);
        try{
            $xml=simplexml_load_string($raw,'SimpleXMLElement',LIBXML_NONET);
            if($xml===false)throw new \DomainException('The plugin manifest contains invalid XML.');
            $data=json_decode(json_encode($xml->children(),JSON_THROW_ON_ERROR),true,32,JSON_THROW_ON_ERROR);
            if(!is_array($data))throw new \DomainException('The plugin manifest is empty.');
            foreach(['name','author','version','folder'] as $key)if(!is_string($data[$key]??null)||trim($data[$key])===''||strlen($data[$key])>150||preg_match('/[\x00-\x1f\x7f]/',$data[$key]))throw new \DomainException('The plugin manifest has invalid metadata.');
            self::folder($data['folder']);
            $files=$data['files']['file']??null;$files=is_string($files)?[$files]:$files;
            if(!is_array($files)||!$files||count($files)>100)throw new \DomainException('The plugin manifest needs a list of deployed PHP files.');
            foreach($files as $file)self::relative($file);
            $versions=$data['compatibility']['webengine']??null;$versions=is_string($versions)?[$versions]:$versions;
            if(!is_array($versions)||!$versions||count($versions)>100)throw new \DomainException('The plugin manifest needs supported versions.');
            foreach($versions as $version)if(!is_string($version)||!preg_match('/\A\d+(?:\.\d+){1,3}\z/D',$version))throw new \DomainException('Invalid plugin compatibility version.');
            return $data;
        }finally{libxml_clear_errors();libxml_use_internal_errors($before);}
    }
    public static function folder(string $name): string
    {
        if(!preg_match('/\A[a-zA-Z0-9_-]+\z/D',$name))throw new \DomainException('Invalid plugin folder.');
        return $name;
    }
    private static function relative($file): string
    {
        if(!is_string($file)||strpos($file,'..')!==false||!preg_match('~\A[a-zA-Z0-9][a-zA-Z0-9_.-]*(?:/[a-zA-Z0-9][a-zA-Z0-9_.-]*)*\.php\z~D',$file))throw new \DomainException('Plugin files must be PHP paths inside their own directory.');
        return $file;
    }
    public static function file(string $root,string $folder,$relative): ?string
    {
        self::folder($folder);self::relative($relative);
        // Resolve from the deployment root first, then from the plugin root; both boundaries apply.
        $path=SafePath::file($root,$folder.'/'.$relative);
        if($path===null)return null;
        return SafePath::file($root.'/'.$folder,$relative);
    }
}
