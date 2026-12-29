<?php
declare(strict_types=1);
namespace WebEngine\Backend\Payments\Xsolla;

/** Owner-requested internal configuration; the entire includes tree denies HTTP. */
final class Settings
{
    private array $data;
    public function __construct(array $data = []) { $this->data = $data; }

    /** Fixed default makes AdminCP setup possible without changing Apache's environment. */
    public static function filePath(string $root, bool $createDirectory=false): string
    {
        $rootPath=realpath($root);
        if($rootPath===false||!is_dir($rootPath))throw new \RuntimeException('Cannot verify Xsolla configuration location.');
        $defaultDirectory=$rootPath.'/includes/config/private';
        $override=getenv('XSOLLA_CONFIG_FILE');
        $default=$override===false||$override==='';
        $path=$default?$defaultDirectory.'/webengine-xsolla.json':$override;
        if(!is_string($path)||!preg_match('~\A(?:[A-Za-z]:[\\\\/]|/)~D',$path)||preg_match('/[\x00-\x1f\x7f]/',$path))throw new \RuntimeException('Invalid Xsolla private configuration path.');
        if(file_exists($path)||is_link($path)) {
            $resolved=realpath($path);
            if($resolved===false||!is_file($resolved))throw new \RuntimeException('Xsolla private configuration is unavailable.');
        } else {
            $parent=realpath(dirname($path));
            if($parent===false&&$default) {
                $parent=$defaultDirectory;
                self::assertPrivate($rootPath,$parent);
                if($createDirectory) {
                    if(!@mkdir($parent,0700,true)&&!is_dir($parent))throw new \RuntimeException('Cannot create the private Xsolla directory.');
                    $parent=realpath($parent);
                    if($parent===false)throw new \RuntimeException('Cannot verify the private Xsolla directory.');
                    self::assertPrivate($rootPath,$parent);
                    if(file_put_contents($parent.'/.htaccess',"Require all denied\n",LOCK_EX)===false)throw new \RuntimeException('Cannot protect the private Xsolla directory.');
                }
            } elseif($parent===false||!is_dir($parent))throw new \RuntimeException('The private Xsolla directory is unavailable.');
            $resolved=rtrim($parent,'/\\').'/'.basename($path);
        }
        self::assertPrivate($rootPath,$resolved);
        return $resolved;
    }
    private static function assertPrivate(string $root,string $resolved):void
    {
        $boundary=rtrim(str_replace('\\','/',$root),'/').'/includes/config/private';
        $candidate=str_replace('\\','/',$resolved);
        if(PHP_OS_FAMILY==='Windows'){$boundary=strtolower($boundary);$candidate=strtolower($candidate);}
        if(preg_match('~(?:^|/)\.{1,2}(?:/|$)~',$candidate)||($candidate!==$boundary&&strpos($candidate,$boundary.'/')!==0))throw new \RuntimeException('Xsolla configuration must remain inside includes/config/private.');
        $ancestor=is_file($resolved)?dirname($resolved):$resolved;
        while(!file_exists($ancestor)&&dirname($ancestor)!==$ancestor)$ancestor=dirname($ancestor);
        $actual=realpath($ancestor);
        $expected=rtrim(str_replace('\\','/',$root),'/');
        $actual=$actual===false?'':str_replace('\\','/',$actual);
        if(PHP_OS_FAMILY==='Windows'){$expected=strtolower($expected);$actual=strtolower($actual);}
        if($actual!==$expected&&strpos($actual,$expected.'/')!==0)throw new \RuntimeException('Xsolla private directory cannot escape the application.');
        if(is_link($resolved))throw new \RuntimeException('Xsolla configuration cannot be a symbolic link.');
    }
    public static function load(string $root): self
    {
        return self::snapshot($root)['settings'];
    }
    /** Configuration and optimistic revision must come from the same file bytes. */
    public static function snapshot(string $root): array
    {
        $resolved=self::filePath($root);
        if(!is_file($resolved))return ['settings'=>new self(),'revision'=>hash('sha256','')];
        if(!is_readable($resolved)||filesize($resolved)>65536)throw new \RuntimeException('Xsolla private configuration is unavailable.');
        $raw=@file_get_contents($resolved);
        if($raw===false||strlen($raw)>65536||substr(ltrim($raw),0,1)!=='{')throw new \RuntimeException('Invalid Xsolla private configuration.');
        $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($data)) throw new \RuntimeException('Invalid Xsolla private configuration.');
        $settings = new self($data);
        $settings->validate();
        return ['settings'=>$settings,'revision'=>hash('sha256',$raw)];
    }
    /** Internal configuration writer only; administrator views use a separate allowlist. */
    public function configuration():array { return $this->data; }

    public function validate(): void
    {
        foreach (['api_key','webhook_secret'] as $key) {
            if (array_key_exists($key,$this->data) && (!is_string($this->data[$key]) || strlen($this->data[$key]) > 4096 || preg_match('/[\x00-\x1f\x7f]/', $this->data[$key]))) throw new \DomainException('Invalid Xsolla credential.');
        }
        foreach (['webhook_model','country','return_url'] as $key) {
            if(array_key_exists($key,$this->data)&&!is_string($this->data[$key]))throw new \DomainException('Invalid Xsolla setting.');
        }
        if(isset($this->data['country'])&&!preg_match('/\A[A-Z]{2}\z/D',$this->country()))throw new \DomainException('Configure the Xsolla billing country.');
        if(isset($this->data['return_url'])&&$this->returnUrl()!=='') {
            if(strlen($this->returnUrl())>2048)throw new \DomainException('Invalid Xsolla return URL.');
            self::httpsUrl($this->returnUrl());
        }
        if(array_key_exists('packages',$this->data)) {
            if(!is_array($this->data['packages'])||count($this->data['packages'])>200)throw new \DomainException('Configure Xsolla package mappings.');
            $skus=[];
            foreach($this->data['packages'] as $mapping=>$package) {
                if(!is_string($mapping)||!preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,49}:[1-9][0-9]{0,7}\z/D',$mapping)||!is_array($package)
                    ||!is_string($package['sku']??null)||!preg_match('/\A[A-Za-z0-9_.:-]{1,128}\z/D',$package['sku'])||isset($skus[$package['sku']])
                    ||!is_string($package['currency']??null)||!preg_match('/\A[A-Z]{3}\z/D',$package['currency']))throw new \DomainException('Configure valid Xsolla package mappings.');
                try {$amount=Protocol::money($package['amount']??null);}catch(WebhookException $error){throw new \DomainException('Configure valid Xsolla package prices.');}
                if($amount==='0.00')throw new \DomainException('Configure positive Xsolla package prices.');
                $skus[$package['sku']]=true;
            }
        }
        foreach (['project_id','merchant_id'] as $key) {
            if(array_key_exists($key,$this->data)&&((!is_int($this->data[$key])&&!is_string($this->data[$key]))||filter_var($this->data[$key],FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>2147483647]])===false))throw new \DomainException('Invalid Xsolla project identifier.');
        }
        foreach (['enabled','sandbox','production_enabled','sandbox_verified','security_review_passed','production_owner_approved'] as $key) {
            if (array_key_exists($key,$this->data) && !is_bool($this->data[$key])) throw new \DomainException('Invalid Xsolla setting.');
        }
        if (!in_array($this->model(), ['combined','separate'], true)) throw new \DomainException('Select the Xsolla webhook model.');
        if (!empty($this->data['enabled'])) {
            if(!array_key_exists('webhook_model',$this->data))throw new \DomainException('Select the Xsolla webhook model explicitly.');
            if ($this->projectId() < 1 || $this->apiKey() === '' || $this->secret() === '') throw new \DomainException('Xsolla credentials are incomplete.');
            self::httpsUrl($this->returnUrl());
            if (!preg_match('/\A[A-Z]{2}\z/D', $this->country())) throw new \DomainException('Configure the Xsolla billing country.');
            if (!is_array($this->data['packages'] ?? null) || !$this->data['packages']) throw new \DomainException('Configure Xsolla package mappings.');
        }
    }
    public static function httpsUrl(string $url): void
    {
        $parts = parse_url($url);
        if (!$parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment']) || preg_match('/[\x00-\x20\x7f]/', $url)) throw new \DomainException('Xsolla requires a fixed HTTPS return URL.');
    }
    public function ready(): bool
    {
        try { $this->validate(); } catch (\Throwable $error) { return false; }
        return ($this->data['enabled'] ?? false) === true && $this->projectId() > 0 && $this->apiKey() !== '' && $this->secret() !== ''
            && ($this->sandbox() || ($this->data['production_owner_approved'] ?? false) === true || (($this->data['production_enabled'] ?? false) === true && ($this->data['sandbox_verified'] ?? false) === true && ($this->data['security_review_passed'] ?? false) === true));
    }
    public function sandbox(): bool { return ($this->data['sandbox'] ?? true) === true; }
    public function model(): string { return (string)($this->data['webhook_model'] ?? 'combined'); }
    public function projectId(): int { return (int)($this->data['project_id'] ?? 0); }
    public function merchantId(): int { return (int)($this->data['merchant_id'] ?? 0); }
    public function apiKey(): string { return (string)($this->data['api_key'] ?? ''); }
    public function secret(): string { return (string)($this->data['webhook_secret'] ?? ''); }
    public function country(): string { return (string)($this->data['country'] ?? ''); }
    public function returnUrl(): string { return (string)($this->data['return_url'] ?? ''); }

    public static function rewardHash(array $order): string
    {
        $snapshot = [];
        foreach (['order_token','user_id','username','product_code','product_type','credits_type','credits_amount','vip_level','vip_days','currency'] as $key) $snapshot[$key] = isset($order[$key]) ? (string)$order[$key] : null;
        $snapshot['price'] = Protocol::money($order['price'] ?? null);
        return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
    }
    public function binding(array $order, int $variant): array
    {
        if (!$this->ready()) throw new \DomainException('Xsolla checkout is disabled or awaiting verification.');
        $mapping = $this->data['packages'][($order['product_code'] ?? '').':'.$variant] ?? null;
        if (!is_array($mapping) || !is_string($mapping['sku'] ?? null) || !preg_match('/\A[A-Za-z0-9_.:-]{1,128}\z/D', $mapping['sku'])) throw new \DomainException('This package variant has no Xsolla SKU.');
        // Mapping prices are administrative estimates. The authenticated Xsolla
        // catalog/order sets the final price; rewards remain bound to this SKU.
        if (!preg_match('/\A[A-Z]{3}\z/D', (string)$order['currency']) || Protocol::money($order['price']) === '0.00') throw new \DomainException('Invalid Xsolla purchase price.');
        return ['project_id'=>$this->projectId(), 'sandbox'=>$this->sandbox()?1:0, 'webhook_model'=>$this->model(), 'sku'=>$mapping['sku'], 'reward_hash'=>self::rewardHash($order)];
    }
}
