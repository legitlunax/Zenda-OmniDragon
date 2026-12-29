<?php
declare(strict_types=1);
namespace WebEngine\Backend\Payments\Xsolla;

/** Only documented payloads are normalized; authentication uses the unchanged bytes. */
final class Protocol
{
    /** Apache may omit non-Basic Authorization from $_SERVER but retain the native header. */
    public static function authorization(array $server, array $headers = []): string
    {
        foreach (['HTTP_AUTHORIZATION','REDIRECT_HTTP_AUTHORIZATION'] as $key) {
            if (isset($server[$key]) && $server[$key] !== '') return is_string($server[$key]) ? $server[$key] : '';
        }
        $authorization = null;
        foreach ($headers as $name => $value) {
            if (!is_string($name) || strcasecmp($name,'Authorization') !== 0) continue;
            // Multiple differently-cased values are ambiguous; never pick a valid signature from them.
            if ($authorization !== null || !is_string($value)) return '';
            $authorization = $value;
        }
        return $authorization ?? '';
    }
    public static function authenticate(string $raw, string $authorization, string $secret): void
    {
        if ($secret === '' || !preg_match('/\ASignature ([a-f0-9]{40})\z/D', $authorization, $match) || !hash_equals(sha1($raw.$secret), $match[1])) throw new WebhookException('INVALID_SIGNATURE', 'Invalid signature');
    }
    public static function money($value): string
    {
        // Provider prices can include extra insignificant decimal places.
        // Never round a non-zero sub-cent amount or use floating-point comparisons.
        if (is_string($value) && strlen($value)<=64 && preg_match('/\A[0-9]{1,8}\.[0-9]+\z/D',$value)) $value=rtrim(rtrim($value,'0'),'.');
        if ((!is_string($value) && !is_int($value) && !is_float($value)) || !preg_match('/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/D', (string)$value)) throw new WebhookException('INCORRECT_AMOUNT', 'Invalid amount');
        $parts=explode('.',(string)$value,2);
        return (string)(int)$parts[0].'.'.str_pad($parts[1]??'',2,'0');
    }
    public static function currency($value): string
    {
        if (!is_string($value) || !preg_match('/\A[A-Z]{3}\z/D',$value)) throw new WebhookException('INCORRECT_AMOUNT','Invalid currency');
        return $value;
    }
    public static function positiveMoney($value): string
    {
        $amount=self::money($value);
        if ($amount==='0.00') throw new WebhookException('INCORRECT_AMOUNT','Invalid payment amount');
        return $amount;
    }
    private static function financialMoney($value): string
    {
        // Financial totals are evidence only, never stored as a package price
        // or used for rewards. Taxes/converted currencies can have more precision.
        if ((!is_string($value)&&!is_int($value)&&!is_float($value))||!preg_match('/\A[0-9]{1,12}(?:\.[0-9]{1,12})?\z/D',(string)$value))throw new WebhookException('INCORRECT_AMOUNT','Invalid financial amount');
        $parts=explode('.',(string)$value,2);$whole=(string)(int)$parts[0];$fraction=rtrim($parts[1]??'','0');
        if($whole==='0'&&$fraction==='')throw new WebhookException('INCORRECT_AMOUNT','Invalid financial amount');
        return $whole.($fraction!==''?'.'.$fraction:'');
    }
    public static function id($value): string
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/\A[1-9][0-9]{0,19}\z/D', (string)$value)) throw new WebhookException('INCORRECT_INVOICE', 'Invalid identifier');
        return (string)$value;
    }
    public static function local($value): string
    {
        if (!is_string($value) || !preg_match('/\A[a-f0-9]{64}\z/D', $value)) throw new WebhookException('INCORRECT_INVOICE', 'Invalid local order');
        return $value;
    }
    public static function json(string $raw): array
    {
        if (strlen($raw)>1048576) throw new WebhookException('INVALID_PARAMETER','Payload too large');
        try { $event=json_decode($raw,true,32,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING); }
        catch (\Throwable $error) { throw new WebhookException('INVALID_PARAMETER','Invalid JSON'); }
        if (!is_array($event) || !is_string($event['notification_type']??null)) throw new WebhookException('INVALID_PARAMETER','Invalid event');
        return $event;
    }
    public static function sandboxFlag($value): bool
    {
        if (!in_array($value,[0,1,'0','1',false,true],true)) throw new WebhookException('INVALID_PARAMETER','Invalid sandbox flag');
        return in_array($value,[1,'1',true],true);
    }
    private static function items($items, bool $lineitems = false): array
    {
        if (!is_array($items) || count($items)!==1 || !isset($items[0]) || !is_array($items[0])) throw new WebhookException('INVALID_PARAMETER','Unexpected items');
        $item=$items[0];
        if (!is_string($item['sku']??null) || ($item['quantity']??null)!==1 || (!$lineitems && (($item['type']??null)!=='virtual_good' || !empty($item['is_pre_order'])))) throw new WebhookException('INVALID_PARAMETER','Unexpected package');
        return $item;
    }
    private static function financial(array $financial): array
    {
        return ['project_id'=>self::id($financial['settings']['project_id']??null),
            'merchant_id'=>isset($financial['settings']['merchant_id'])?self::id($financial['settings']['merchant_id']):null,
            'transaction_id'=>self::id($financial['transaction']['id']??null),
            'external_id'=>isset($financial['transaction']['external_id'])&&$financial['transaction']['external_id']!==''?self::local($financial['transaction']['external_id']):null,
            'sandbox'=>self::sandboxFlag($financial['transaction']['dry_run']??0),
            'amount'=>self::financialMoney($financial['purchase']['total']['amount']??null),
            'currency'=>self::currency($financial['purchase']['total']['currency']??null)];
    }
    public static function normalize(array $event, string $model): array
    {
        $type=$event['notification_type'];
        $data=['type'=>$type,'payment'=>false,'items'=>false,'cancel'=>false,'chargeback'=>false,'partial'=>false,'price_evidence'=>false,'order_id'=>null,'external_id'=>null,'transaction_id'=>null];
        if (in_array($type,['order_paid','order_canceled'],true)) {
            if(!is_array($event['order']??null)||!is_array($event['user']??null))throw new WebhookException('INVALID_PARAMETER','Invalid order payload');
            if (($model==='combined')!==isset($event['billing'])) throw new WebhookException('INVALID_PARAMETER','Webhook model mismatch');
            $order=$event['order']??[];$item=self::items($event['items']??null);
            if (($order['currency_type']??null)!=='real' || !in_array($order['mode']??null,['sandbox','default'],true)
                || ($type==='order_paid' && ($order['status']??null)!=='paid') || ($order['platform']??'xsolla')!=='xsolla') throw new WebhookException('INVALID_PARAMETER','Unexpected order');
            $data += ['user_id'=>self::id($event['user']['external_id']??null),'sku'=>$item['sku'],
                'amount'=>self::positiveMoney($order['amount']??null),'currency'=>self::currency($order['currency']??null),'sandbox'=>$order['mode']==='sandbox'];
            $data['order_id']=self::id($order['id']??null);$data['transaction_id']=self::id($order['invoice_id']??null);
            $data['items']=$type==='order_paid';$data['cancel']=$type==='order_canceled';$data['price_evidence']=true;
            if ($model==='combined') {
                $financial=$event['billing'];
                if (!is_array($financial) || ($financial['notification_type']??null)!==($type==='order_paid'?'payment':'refund')) throw new WebhookException('INVALID_PARAMETER','Unexpected billing event');
                $f=self::financial($financial);
                if ($f['transaction_id']!==$data['transaction_id']) throw new WebhookException('INCORRECT_INVOICE','Billing transaction mismatch');
                if ($f['sandbox']!==$data['sandbox']) throw new WebhookException('INVALID_PARAMETER','Billing environment mismatch');
                // Cart prices and gross financial totals can differ through tax,
                // fees, currency conversion and provider pricing. Only the signed
                // catalog order supplies the price recorded for this package.
                if (isset($financial['user']['id']) && self::id($financial['user']['id'])!==$data['user_id']) throw new WebhookException('INVALID_USER','Billing user mismatch');
                $data['project_id']=$f['project_id'];$data['merchant_id']=$f['merchant_id'];$data['external_id']=$f['external_id'];$data['payment']=$type==='order_paid';
                $data['chargeback']=$type==='order_canceled' && (string)($financial['refund_details']['code']??'')==='2';
            }
        } elseif (in_array($type,['payment','refund','partial_refund'],true)) {
            if ($type!=='partial_refund' && $model!=='separate') throw new WebhookException('INVALID_PARAMETER','Webhook model mismatch');
            $data=array_replace($data,self::financial($event));$data['user_id']=self::id($event['user']['id']??null);
            $data['payment']=$type==='payment';$data['cancel']=$type!=='payment';$data['partial']=$type==='partial_refund';
            $data['chargeback']=$type==='refund' && (string)($event['refund_details']['code']??'')==='2';
            // Separate financial callbacks need not repeat the catalog order. The
            // signed order_paid callback supplies item/order evidence before delivery.
            // When the optional object is supplied, still validate every field.
            if ($type==='payment' && is_array($event['purchase']??null) && array_key_exists('order',$event['purchase'])) {
                $item=self::items($event['purchase']['order']['lineitems']??null,true);
                $data['order_id']=self::id($event['purchase']['order']['id']??null);$data['sku']=$item['sku'];
                $data['amount']=self::positiveMoney($item['price']['amount']??null);$data['currency']=self::currency($item['price']['currency']??null);$data['price_evidence']=true;
            }
        } else { throw new WebhookException('INVALID_PARAMETER','Unsupported event'); }
        foreach ([$event['custom_parameters']??[], $event['billing']['custom_parameters']??[]] as $parameters) {
            if (!is_array($parameters) || !array_key_exists('webengine_order',$parameters)) continue;
            $custom=self::local($parameters['webengine_order']);
            if ($data['external_id']!==null && $custom!==$data['external_id']) throw new WebhookException('INCORRECT_INVOICE','Local reference mismatch');
            $data['external_id']=$custom;
        }
        return $data;
    }
}
