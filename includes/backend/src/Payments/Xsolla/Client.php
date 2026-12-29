<?php
declare(strict_types=1);
namespace WebEngine\Backend\Payments\Xsolla;

/** Fixed API hosts, bounded responses and TLS; injectable transport for offline tests. */
final class Client
{
    private Settings $settings;
    private $transport;
    public function __construct(Settings $settings, ?callable $transport=null) { $this->settings=$settings; $this->transport=$transport; }
    private function request(string $method,string $url,array $headers,?string $body=null): array
    {
        if ($this->transport) return ($this->transport)($method,$url,$headers,$body);
        $response='';$curl=curl_init($url);
        curl_setopt_array($curl,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_CONNECTTIMEOUT_MS=>4000,CURLOPT_TIMEOUT_MS=>10000,
            CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk) use (&$response):int { if(strlen($response)+strlen($chunk)>65536)return 0;$response.=$chunk;return strlen($chunk); }]);
        if ($body!==null) curl_setopt($curl,CURLOPT_POSTFIELDS,$body);
        $ok=curl_exec($curl);$status=$ok===false?0:(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);curl_close($curl);
        return [$status,$response];
    }
    private function verifyCatalog(array $order, array $binding): array
    {
        // Some projects cannot read sandbox orders with opaque server tokens.
        // Production still requires the actual order subtotal preflight below.
        $url='https://store.xsolla.com/api/v2/project/'.$this->settings->projectId().'/items/sku/'.rawurlencode($binding['sku'])
            .'?country='.rawurlencode($this->settings->country());
        [$status,$response]=$this->request('GET',$url,['Accept: application/json']);
        if($status!==200 || !is_string($response))throw CheckoutException::rejected('catalog',(int)$status,$response);
        try {$item=json_decode($response,true,16,JSON_THROW_ON_ERROR);}
        catch(\Throwable $error){throw new \RuntimeException('Invalid Xsolla catalog response.');}
        // Only the selected single virtual good may supply the provider price.
        if(!is_array($item) || ($item['sku']??null)!==$binding['sku'] || ($item['type']??null)!=='virtual_good'
            || ($item['is_free']??null)!==false || ($item['can_be_bought']??null)!==true || ($item['promotions']??null)!==[]
            )throw new \RuntimeException('Xsolla catalog item does not match the store.');
        return ['amount'=>Protocol::positiveMoney($item['price']['amount']??null),'currency'=>Protocol::currency($item['price']['currency']??null)];
    }
    public function create(array $order, array $binding): array
    {
        if (!$this->settings->ready()) throw new \DomainException('Xsolla checkout is disabled.');
        $payload=['sandbox'=>$this->settings->sandbox(),'user'=>['id'=>['value'=>(string)$order['user_id']],'country'=>['value'=>$this->settings->country(),'allow_modify'=>false]],
            'purchase'=>['items'=>[['sku'=>$binding['sku'],'quantity'=>1]]],
            // This project's Pay Station rejects optional settings.external_id (422/2000).
            // The signed custom parameter retains our immutable local order association.
            'settings'=>['currency'=>$order['currency'],'return_url'=>$this->settings->returnUrl()],
            'custom_parameters'=>['webengine_order'=>$order['order_token']]];
        $url='https://store.xsolla.com/api/v3/project/'.$this->settings->projectId().'/admin/payment/token';
        $headers=['Content-Type: application/json','Accept: application/json','Authorization: Basic '.base64_encode($this->settings->projectId().':'.$this->settings->apiKey())];
        $body=json_encode($payload,JSON_THROW_ON_ERROR);
        [$status,$response]=$this->request('POST',$url,$headers,$body);
        // Retain safe status/code/trace diagnostics; no provider message or token enters an exception/log.
        if ($status!==201 || !is_string($response)) throw CheckoutException::rejected('token',(int)$status,$response);
        try { $result=json_decode($response,true,16,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING); }
        catch (\Throwable $error) { throw new \RuntimeException('Invalid Xsolla checkout response.'); }
        if (!is_array($result) || !is_string($result['token']??null) || !preg_match('/\A[A-Za-z0-9_.-]{16,4096}\z/D',$result['token'])) throw new \RuntimeException('Invalid Xsolla checkout response.');
        $providerOrder=Protocol::id($result['order_id']??null);
        // Verify the actual catalog subtotal before exposing a payment UI token.
        [$status,$response]=$this->request('GET','https://store.xsolla.com/api/v2/project/'.$this->settings->projectId().'/order/'.$providerOrder,
            ['Accept: application/json','Authorization: Bearer '.$result['token']]);
        if($this->settings->sandbox() && in_array($status,[401,404],true) && strpos($result['token'],'.')===false) {
            $price=$this->verifyCatalog($order,$binding);
            return ['order_id'=>$providerOrder,'url'=>'https://sandbox-secure.xsolla.com/paystation4/?token='.rawurlencode($result['token'])]+$price;
        }
        if ($status!==200 || !is_string($response)) throw CheckoutException::rejected('order',(int)$status,$response);
        try { $details=json_decode($response,true,16,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING); }
        catch (\Throwable $error) { throw new \RuntimeException('Invalid Xsolla order response.'); }
        $content=$details['content']??[];$items=$content['items']??[];
        if (Protocol::id($details['order_id']??null)!==$providerOrder || ($details['status']??null)!=='new'
            || ($content['is_free']??null)!==false || count($items)!==1 || ($items[0]['sku']??null)!==$binding['sku'] || ($items[0]['quantity']??null)!==1
            || ($items[0]['is_free']??null)!==false) throw new \RuntimeException('Xsolla catalog order does not match the store.');
        return ['order_id'=>$providerOrder,'url'=>($this->settings->sandbox()?'https://sandbox-secure.xsolla.com':'https://secure.xsolla.com').'/paystation4/?token='.rawurlencode($result['token']),
            'amount'=>Protocol::positiveMoney($content['price']['amount']??null),'currency'=>Protocol::currency($content['price']['currency']??null)];
    }
}
