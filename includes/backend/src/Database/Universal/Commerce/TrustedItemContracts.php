<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce;

/** Reviewed deployment PHP only. No JSON approvals, generated registries or legacy fallback. */
final class TrustedItemContracts
{
    public static function layouts(?string $root=null):array
    {
        return self::validateLayouts(self::load('codec-layouts.php',$root));
    }
    public static function serialAllocators(?string $root=null):array
    {
        return self::validateSerialAllocators(self::load('serial-allocators.php',$root));
    }
    private static function load(string $name,?string $root):array
    {
        $directory=$root===null?__DIR__.'/Resources':rtrim($root,'/\\').'/includes/backend/src/Database/Universal/Commerce/Resources';
        $path=$directory.'/'.$name;
        if(!is_file($path)||is_link($path))throw new \DomainException('The SDK trusted item registry is missing or linked: '.$name);
        try {$records=(static function(string $file){return require $file;})($path);}
        catch(\Throwable $error){throw new \DomainException('The SDK trusted item registry could not be loaded: '.$name,0,$error);}
        if(!is_array($records))throw new \DomainException('The SDK trusted item registry must return an array: '.$name);
        // No cache: refusal is retryable and this operation never persists approval.
        return $records;
    }
    public static function validateSerialAllocators(array $records):array
    {
        foreach($records as $hash=>$contract){
            if(!is_string($hash)||!preg_match('/\A[a-f0-9]{64}\z/D',$hash)||!is_array($contract)
                ||!is_string($contract['profile']??null)||trim($contract['profile'])===''
                ||!in_array($contract['bits']??null,[32,64],true)||!is_string($contract['result_column']??null)){
                throw new \InvalidArgumentException('Invalid trusted serial allocator registry.');
            }
            SqlIdentifier::quote($contract['result_column']);
        }
        return $records;
    }
    public static function validateLayouts(array $records):array
    {
        foreach($records as $id=>$layout){
            if(!is_string($id)||!preg_match('/\A[a-zA-Z0-9_-]+\z/D',$id)||!is_array($layout)
                ||($layout['id']??null)!==$id||!is_string($layout['profile']??null)||trim($layout['profile'])===''
                ||!in_array($layout['item_bytes']??null,[25,32],true)||!is_bool($layout['verified_by_deployment']??null)
                ||!is_string($layout['evidence']??null)||trim($layout['evidence'])===''){
                throw new \DomainException('Invalid trusted codec layout registry.');
            }
        }
        return $records;
    }
}