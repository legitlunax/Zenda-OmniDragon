<?php
declare(strict_types=1);
namespace WebEngine\Backend\Payments\Xsolla;

/** Private, atomic configuration writes; callers enforce AdminCP owner/CSRF policy. */
final class AdminSettings
{
    private const DEFAULTS=['enabled'=>false,'sandbox'=>true,'production_enabled'=>false,'sandbox_verified'=>false,'security_review_passed'=>false,'production_owner_approved'=>false,
        'project_id'=>0,'merchant_id'=>0,'api_key'=>'','webhook_secret'=>'','webhook_model'=>'combined','country'=>'AR','return_url'=>'','packages'=>[]];
    private static function approved(array $data):bool
    {
        return ($data['production_owner_approved']??false)===true||($data['production_enabled']===true&&$data['sandbox_verified']===true&&$data['security_review_passed']===true);
    }
    public static function view(string $root):array
    {
        $snapshot=Settings::snapshot($root);
        $data=array_replace(self::DEFAULTS,$snapshot['settings']->configuration());$result=[];
        foreach(['enabled','sandbox','project_id','merchant_id','webhook_model','country','return_url','packages'] as $key)$result[$key]=$data[$key];
        $result['api_key_saved']=$data['api_key']!=='';$result['webhook_secret_saved']=$data['webhook_secret']!=='';
        $result['revision']=$snapshot['revision'];
        $result['production_allowed']=self::approved($data);
        return $result;
    }
    private static function text($value,string $label,int $maximum,bool $required=false):string
    {
        if(!is_string($value)||strlen($value)>$maximum||preg_match('/[\x00-\x1f\x7f]/',$value))throw new \DomainException('Enter a valid '.$label.'.');
        $value=trim($value);
        if($required&&$value==='')throw new \DomainException('Enter '.$label.'.');
        return $value;
    }
    private static function flag($value,string $label):bool
    {
        if(!in_array($value,['0','1',0,1],true))throw new \DomainException('Select '.$label.'.');
        return $value==='1'||$value===1;
    }
    private static function integer($value,string $label):int
    {
        if((!is_int($value)&&!is_string($value))||filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>2147483647]])===false)throw new \DomainException('Enter a valid '.$label.'.');
        return (int)$value;
    }
    private static function rows($rows):array
    {
        if(!is_array($rows)||count($rows)>200)throw new \DomainException('Enter valid Xsolla package rows.');
        $packages=[];$skus=[];
        foreach($rows as $row) {
            if(!is_array($row))throw new \DomainException('Enter a valid Xsolla package row.');
            if(array_key_exists('code',$row)||array_key_exists('variant',$row)) {
                $code=self::text($row['code']??'','shop product',50);
                $variant=self::text($row['variant']??'','package variant',8);
                $mapping=$code===''&&$variant===''?'':$code.':'.$variant;
            } else $mapping=self::text($row['mapping']??'','package variant',64);
            $sku=self::text($row['sku']??'','Xsolla SKU',128);
            $amount=self::text($row['amount']??'','package amount',12);
            $currency=strtoupper(self::text($row['currency']??'','package currency',3));
            if($mapping===''&&$sku===''&&$amount===''&&$currency==='')continue;
            if(!preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,49}:[1-9][0-9]{0,7}\z/D',$mapping)||isset($packages[$mapping]))throw new \DomainException('Use a unique product code and positive variant, such as gold:30.');
            if(!preg_match('/\A[A-Za-z0-9_.:-]{1,128}\z/D',$sku)||isset($skus[$sku]))throw new \DomainException('Use one unique Xsolla SKU for each package variant.');
            if(!preg_match('/\A[A-Z]{3}\z/D',$currency))throw new \DomainException('Enter a three-letter package currency.');
            try {$amount=Protocol::money($amount);}catch(WebhookException $error){throw new \DomainException('Enter a package amount with at most two decimal places.');}
            if($amount==='0.00')throw new \DomainException('Package amounts must be greater than zero.');
            $packages[$mapping]=['sku'=>$sku,'amount'=>$amount,'currency'=>$currency];$skus[$sku]=true;
        }
        return $packages;
    }
    private static function submittedRows(array $post): array
    {
        if(array_key_exists('xsolla_mapping_json',$post)) {
            $raw=$post['xsolla_mapping_json'];
            if(!is_string($raw)||strlen($raw)>65536||substr(ltrim($raw),0,1)!=='[')throw new \DomainException('Enter valid Xsolla package rows.');
            try {$rows=json_decode($raw,true,8,JSON_THROW_ON_ERROR);}
            catch(\Throwable $error){throw new \DomainException('Enter valid Xsolla package rows.');}
            return self::rows($rows);
        }
        if(isset($post['xsolla_selection_rows'])&&($post['xsolla_rows_complete']??null)!=='1')throw new \DomainException('The package form was incomplete. Reload the page and enable JavaScript before saving.');
        return self::rows($post['xsolla_rows']??null);
    }
    private static function prepare(array $post,array $old):array
    {
        foreach(['production_enabled','sandbox_verified','security_review_passed','production_owner_approved'] as $gate) {
            if(array_key_exists($gate,$post)||array_key_exists('setting_xsolla_'.$gate,$post))throw new \DomainException('Select the payment mode instead of editing verification or authorization flags.');
        }
        $new=$old;
        $new['enabled']=self::flag($post['setting_xsolla_enabled']??null,'Xsolla availability');
        $new['sandbox']=self::flag($post['setting_xsolla_sandbox']??null,'Xsolla payment mode');
        $new['project_id']=self::integer($post['setting_xsolla_project_id']??null,'project ID');
        $merchant=$post['setting_xsolla_merchant_id']??0;
        $new['merchant_id']=self::integer($merchant===''?0:$merchant,'merchant ID');
        $new['webhook_model']=self::text($post['setting_xsolla_webhook_model']??'','webhook model',10,true);
        $new['country']=strtoupper(self::text($post['setting_xsolla_country']??'','billing country',2,true));
        if(!preg_match('/\A[A-Z]{2}\z/D',$new['country']))throw new \DomainException('Enter a two-letter billing country.');
        $new['return_url']=self::text($post['setting_xsolla_return_url']??'','HTTPS return URL',2048);
        if($new['return_url']!=='')Settings::httpsUrl($new['return_url']);
        foreach(['api_key','webhook_secret'] as $key) {
            $field='setting_xsolla_'.$key;
            $replacement=self::text($post[$field]??'','payment credential',4096);
            $clear=self::flag($post[$field.'_clear']??'0','clear saved credential');
            if($clear&&$replacement!=='')throw new \DomainException('Choose either replacing or clearing a credential.');
            if($clear)$new[$key]='';elseif($replacement!=='')$new[$key]=$replacement;
        }
        $new['packages']=self::submittedRows($post);
        $changed=false;
        foreach(['project_id','merchant_id','api_key','webhook_secret','webhook_model','country','return_url','packages'] as $key)if($new[$key]!==$old[$key])$changed=true;
        if($changed)foreach(['production_enabled','sandbox_verified','security_review_passed'] as $gate)$new[$gate]=false;
        // The owner-protected form records an explicit environment choice, not
        // an assertion that provider tests or a security review were completed.
        $new['production_owner_approved']=!$new['sandbox'];
        (new Settings($new))->validate();
        return $new;
    }
    public static function save(string $root,array $post):void
    {
        $path=Settings::filePath($root,true);$lockPath=$path.'.lock';
        if(is_link($lockPath))throw new \RuntimeException('Cannot lock private Xsolla settings.');
        $lock=@fopen($lockPath,'c');
        if(!$lock)throw new \RuntimeException('Cannot write private Xsolla settings.');
        @chmod($lockPath,0600);
        $temporary=null;
        try {
            if(!flock($lock,LOCK_EX))throw new \RuntimeException('Cannot lock private Xsolla settings.');
            $snapshot=Settings::snapshot($root);
            $revision=$post['xsolla_revision']??null;
            if(!is_string($revision)||!preg_match('/\A[a-f0-9]{64}\z/D',$revision)||!hash_equals($snapshot['revision'],$revision))throw new \DomainException('Xsolla settings changed. Reload this page before saving.');
            $data=self::prepare($post,array_replace(self::DEFAULTS,$snapshot['settings']->configuration()));
            $json=json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;
            if(strlen($json)>65536)throw new \DomainException('Xsolla package configuration is too large.');
            $temporary=@tempnam(dirname($path),'.xsolla-');
            if($temporary===false)throw new \RuntimeException('Cannot write private Xsolla settings.');
            if(realpath(dirname($temporary))!==realpath(dirname($path)))throw new \RuntimeException('Cannot write private Xsolla settings.');
            if(!@chmod($temporary,0600)||@file_put_contents($temporary,$json,LOCK_EX)!==strlen($json))throw new \RuntimeException('Cannot write private Xsolla settings.');
            // A same-directory replacement keeps failed saves and concurrent readers intact.
            if(!@rename($temporary,$path))throw new \RuntimeException('Cannot save private Xsolla settings.');
            $temporary=null;
        } finally {
            if($temporary!==null&&is_file($temporary))unlink($temporary);
            flock($lock,LOCK_UN);fclose($lock);
        }
    }
}
