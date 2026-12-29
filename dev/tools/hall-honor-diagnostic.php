<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__,2).'/includes/backend/bootstrap.php';
require_once dirname(__DIR__,2).'/includes/config/webengine.tables.php';
$db=backend()->connections()->get('MuOnline');
$table=ZendaWeb_VIPSHOP_ORDERS;
if(!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D',$table))throw new RuntimeException('Invalid orders table.');
if(isset($argv[1])) {
    $columns='order_id,order_token,status,delivered,paid_at,gateway,gateway_txn_id,price';
    if($argv[1]==='--paid')$orders=$db->fetchAllOrFail('SELECT '.$columns.' FROM ['.$table."] WHERE status='paid' ORDER BY order_id DESC");
    else {
        if(!ctype_digit($argv[1]) || (int)$argv[1]<1)throw new InvalidArgumentException('Use a positive order ID or --paid.');
        $orders=$db->fetchAllOrFail('SELECT '.$columns.' FROM ['.$table.'] WHERE order_id = ?',[(int)$argv[1]]);
    }
    $diagnostics=[];
    foreach($orders as $order){
    $reasons=[];
    if($order['status']!=='paid')$reasons[]='status_not_paid';
    if((int)$order['delivered']!==1)$reasons[]='not_delivered';
    if(empty($order['paid_at']))$reasons[]='missing_paid_at';
    if(!in_array($order['gateway'],['paypal','mercadopago','tebex'],true))$reasons[]='not_real_money_gateway';
    if(trim((string)$order['gateway_txn_id'])==='')$reasons[]='missing_provider_transaction';
    if((float)$order['price']<=0)$reasons[]='nonpositive_price';
    $events=[];$log=dirname(__DIR__,2).'/includes/logs/vipshop.log';
    if(is_file($log)&&($stream=fopen($log,'rb'))!==false){
        while(($line=fgets($stream))!==false){
            if(strpos($line,(string)$order['order_token'])!==false&&preg_match('/^\[([^\]]+)\] \[([^\]]+)\]/',$line,$match))$events[]=['time'=>$match[1],'event'=>$match[2]];
        }
        fclose($stream);
    }
    $diagnostics[]=['order_id'=>(int)$order['order_id'],'status'=>$order['status'],'delivered'=>(int)$order['delivered'],'paid_at'=>$order['paid_at'],'gateway'=>$order['gateway'],'has_provider_transaction'=>trim((string)$order['gateway_txn_id'])!=='','eligible'=>$reasons===[],'exclusion_reasons'=>$reasons,'log_events'=>$events];
    }
    echo json_encode($diagnostics,JSON_PRETTY_PRINT).PHP_EOL;
    exit;
}
$rows=$db->fetchAllOrFail("SELECT currency,gateway,COUNT(*) AS eligible_orders FROM [".$table."] WHERE status='paid' AND delivered=1 AND paid_at IS NOT NULL AND gateway IN ('paypal','mercadopago','tebex') AND NULLIF(LTRIM(RTRIM(gateway_txn_id)),'') IS NOT NULL AND price>0 GROUP BY currency,gateway");
echo json_encode($rows,JSON_PRETTY_PRINT).PHP_EOL;
