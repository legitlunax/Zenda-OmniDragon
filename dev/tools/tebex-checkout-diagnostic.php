<?php
// CLI only; opens an unpaid basket for the most recent pending Tebex order.
if(PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root=dirname(__DIR__, 2);
require_once $root.'/includes/classes/class.database.php';
require_once $root.'/includes/classes/class.vipshoptebex.php';
$c=json_decode(file_get_contents($root.'/includes/config/webengine.json'),true);
$cfg=json_decode(file_get_contents($root.'/includes/config/vipshop.json'),true);
$db=new dB($c['SQL_DB_HOST'],$c['SQL_DB_PORT'],$c['SQL_DB_NAME'],$c['SQL_DB_USER'],$c['SQL_DB_PASS'],$c['SQL_PDO_DRIVER']);
if($db->dead) { echo "Database connection failed\n"; exit(1); }
$q=$db->db->query("SELECT TOP 1 * FROM ZendaWeb_VIPSHOP_ORDERS WHERE gateway='tebex' AND status='pending' AND delivered=0 ORDER BY order_id DESC");
$order=$q->fetch(PDO::FETCH_ASSOC); $q->closeCursor();
if(!$order) { echo "No pending Tebex order\n"; exit(1); }
$secrets=array_filter(array($cfg['tebex_public_token'],$cfg['tebex_webhook_secret'],$cfg['tebex_private_key']??'', $cfg['tebex_project_id']??'', $order['username'],$order['order_token'],VIPShopTebex::binding($order)['key']));
$http=function($method,$path,$body)use(&$secrets,$cfg){
    $ch=curl_init('https://headless.tebex.io/api'.$path);
    curl_setopt_array($ch,array(CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>25,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>array('Content-Type: application/json','Accept: application/json')));
    if(!empty($cfg['tebex_public_token']) && !empty($cfg['tebex_private_key'])) curl_setopt_array($ch,array(CURLOPT_HTTPAUTH=>CURLAUTH_BASIC,CURLOPT_USERPWD=>$cfg['tebex_public_token'].':'.$cfg['tebex_private_key']));
    if($body!==null) curl_setopt($ch,CURLOPT_POSTFIELDS,json_encode($body));
    $raw=curl_exec($ch); $status=curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
    echo $method.' '.preg_replace('~/accounts/[^/]+~','/accounts/[redacted]',preg_replace('~/baskets/[^/]+~','/baskets/[redacted]',$path)).' HTTP '.$status.PHP_EOL;
    if($status<200 || $status>=300) throw new Exception(str_replace($secrets,'[redacted]',substr((string)$raw,0,2000)));
    $data=json_decode($raw,true); $data=$data['data']??$data;
    if(isset($data['links']['checkout'])) echo 'Checkout URL host: '.parse_url($data['links']['checkout'],PHP_URL_HOST).PHP_EOL;
    return $data;
};
try {
    if(in_array('--production', $argv, true)) {
        require_once $root.'/includes/classes/class.vipshop.php';
        define('ZendaWeb_VIPSHOP_ORDERS', 'ZendaWeb_VIPSHOP_ORDERS');
        define('__BASE_URL__', 'http://localhost/');
        function check_value($value) { return isset($value) && $value !== '' && $value !== array(); }
        $reflection=new ReflectionClass(VIPShop::class);
        $shop=$reflection->newInstanceWithoutConstructor();
        foreach(array('_config'=>$cfg, '_dbMuOnline'=>$db) as $name=>$value) {
            $property=$reflection->getProperty($name); $property->setAccessible(true); $property->setValue($shop,$value);
        }
        $url=$shop->tebexCheckout($order['order_token'], $order['user_id'], $order['ip']);
        if(!VIPShopTebex::validCheckoutUrl($url)) throw new Exception('Invalid saved checkout URL');
        echo "Production UserCP checkout method succeeded; unpaid checkout saved. No payment submitted.\n";
        exit;
    }
    $result=VIPShopTebex::checkout($cfg,$order,$cfg['site_base_url']?:'http://localhost/',$order['ip'],$http);
    echo "Checkout accepted; package and account verified. No payment submitted.\n";
} catch(Throwable $e) { echo str_replace($secrets,'[redacted]',$e->getMessage()).PHP_EOL; exit(1); }
