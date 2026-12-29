<?php
require_once dirname(__DIR__,2).'/backend/src/Payments/CallbackUrls.php';
/** Paymentwall Digital Goods custom-price widget and SHA-256 pingbacks. */
final class VIPShopPaymentwall
{
    public static function ready(array $cfg): bool
    {
        return !empty($cfg['gateways']['paymentwall']) && !empty($cfg['paymentwall_project_key'])
            && !empty($cfg['paymentwall_secret_key']) && !empty($cfg['paymentwall_widget']);
    }

    public static function receiptEmail(string $email): string
    {
        $email=trim($email);
        if(strlen($email)<=254&&filter_var($email,FILTER_VALIDATE_EMAIL))return $email;
        throw new VIPShopPaymentwallEmailException('Enter a valid email for this payment.');
    }

    /** Paymentwall signature v3: sorted decoded name=value pairs plus project secret. */
    public static function signature(array $params, string $secret): string
    {
        if($secret==='')throw new DomainException('Paymentwall secret is missing.');
        unset($params['sig'],$params['sign']);
        ksort($params,SORT_STRING);$base='';
        foreach($params as $name=>$value){
            if(!is_string($name)||!is_scalar($value)||strlen((string)$value)>2048)throw new DomainException('Invalid Paymentwall parameter.');
            $base.=$name.'='.(string)$value;
        }
        return hash('sha256',$base.$secret);
    }

    public static function verify(array $params, array $cfg): bool
    {
        if(($params['sign_version']??null)!=='3'||!is_string($params['sig']??null)
            ||!preg_match('/\A[a-f0-9]{64}\z/D',$params['sig'])||empty($cfg['paymentwall_secret_key']))return false;
        try{return hash_equals(self::signature($params,(string)$cfg['paymentwall_secret_key']),$params['sig']);}
        catch(Throwable $error){return false;}
    }

    /** Parse the raw query without PHP's duplicate-key and key-normalization ambiguities. */
    public static function parseQuery(string $raw): array
    {
        if(strlen($raw)>16384)throw new DomainException('Pingback query is too large.');
        $params=[];
        foreach(explode('&',$raw) as $pair){
            if($pair==='')continue;
            $parts=explode('=',$pair,2);$name=urldecode($parts[0]);$value=urldecode($parts[1]??'');
            if(!preg_match('/\A[a-zA-Z][a-zA-Z0-9_]{0,63}\z/D',$name)||isset($params[$name])||strlen($value)>2048||preg_match('/[\x00-\x1f\x7f]/',$value))throw new DomainException('Invalid pingback parameter.');
            $params[$name]=$value;
        }
        if(count($params)>64)throw new DomainException('Too many pingback parameters.');
        return $params;
    }

    private static function money($value): string
    {
        if(!is_scalar($value)||!preg_match('/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/D',(string)$value))throw new DomainException('Invalid Paymentwall price.');
        return number_format((float)$value,2,'.','');
    }

    public static function checkout(array $cfg,array $order,string $baseUrl,array $profile=[]): string
    {
        if(!self::ready($cfg))throw new DomainException('Paymentwall is disabled or not configured.');
        if(($order['gateway']??'')!=='paymentwall'||($order['status']??'')!=='pending'||!empty($order['delivered'])
            ||!preg_match('/\A[a-f0-9]{64}\z/D',(string)($order['order_token']??'')))throw new DomainException('This order is not available for Paymentwall checkout.');
        $price=self::money($order['price']);
        if((float)$price<=0)throw new DomainException('Paymentwall requires a paid product.');
        if(!preg_match('/\A[a-zA-Z0-9_]{1,64}\z/D',(string)$order['username'])||!preg_match('/\A[A-Z]{3}\z/D',(string)$order['currency'])
            ||!preg_match('/\A[a-zA-Z0-9_-]{1,50}\z/D',(string)$cfg['paymentwall_widget']))throw new DomainException('Invalid Paymentwall checkout settings.');
        $return=rtrim($baseUrl,'/').'/usercp/vipshop/';
        $params=['key'=>$cfg['paymentwall_project_key'],'uid'=>$order['username'],'widget'=>$cfg['paymentwall_widget'],
            'amount'=>$price,'currencyCode'=>$order['currency'],'ag_name'=>$order['product_name'],'ag_external_id'=>$order['order_token'],
            'ag_type'=>'fixed','ps'=>'all','sign_version'=>'3',
            'success_url'=>\WebEngine\Backend\Payments\CallbackUrls::resolve($cfg['paymentwall_return_url']??'', $return.'?pw=return'),
            'failure_url'=>\WebEngine\Backend\Payments\CallbackUrls::resolve($cfg['paymentwall_cancel_url']??'', $return.'?pw=cancel')];
        if(!empty($cfg['paymentwall_test_mode'])){$params['test_mode']='1';$params['ps']='test';}
        $params['email']=self::receiptEmail((string)($profile['email']??''));
        if(!empty($profile['registered_at'])&&is_int($profile['registered_at']))$params['history[registration_date]']=(string)$profile['registered_at'];
        $params['sign']=self::signature($params,(string)$cfg['paymentwall_secret_key']);
        return 'https://api.paymentwall.com/api/subscription?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);
    }

    /** Bind a signed pingback to the stored recipient, price and one-time order. */
    public static function validate(array $params,array $order,array $cfg): string
    {
        if(!self::verify($params,$cfg))throw new DomainException('Invalid Paymentwall signature.');
        if(($order['gateway']??'')!=='paymentwall'||($params['goodsid']??'')!==($order['order_token']??null)
            ||($params['uid']??'')!==($order['username']??null))throw new DomainException('Paymentwall order or recipient mismatch.');
        if(self::money($params['pw_amount']??null)!==self::money($order['price'])||($params['pw_currency']??'')!==$order['currency'])throw new DomainException('Paymentwall price or currency mismatch.');
        if(!empty($params['slength'])||!empty($params['speriod']))throw new DomainException('Recurring Paymentwall purchases are unsupported.');
        if(isset($params['is_test'])&&!in_array($params['is_test'],['0','1'],true))throw new DomainException('Invalid Paymentwall test flag.');
        $test=($params['is_test']??'0')==='1'||preg_match('/\At[0-9]+\z/D',(string)($params['ref']??''))===1;
        if($test&&(empty($cfg['paymentwall_test_mode'])||!canAccessAdminCP($order['username'])))throw new DomainException('Test payments cannot deliver live purchases.');
        if(!in_array($params['type']??'', ['0','2','200','201','202','203','220'],true))throw new DomainException('Unsupported Paymentwall event.');
        $transaction=$params['ref']??'';
        if(!is_string($transaction)||!preg_match('/\A[a-zA-Z0-9_.:-]{1,100}\z/D',$transaction))throw new DomainException('Invalid Paymentwall transaction reference.');
        // The Test Pingback Tool can send a normal b... reference with is_test=1.
        // Keep those references in the sandbox namespace, also excluded by Hall of Honor.
        if($test&&preg_match('/\At[0-9]+\z/D',$transaction)!==1)
            $transaction='t:'.(strlen($transaction)<=98?$transaction:hash('sha256',$transaction));
        if(!empty($order['gateway_txn_id'])&&$order['gateway_txn_id']!==$transaction)throw new DomainException('Paymentwall transaction mismatch.');
        return $transaction;
    }
}

final class VIPShopPaymentwallEmailException extends DomainException {}
