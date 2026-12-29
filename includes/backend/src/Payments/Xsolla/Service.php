<?php
declare(strict_types=1);
namespace WebEngine\Backend\Payments\Xsolla;

/** Evidence and rewards share the same MSSQL transaction and permanent ledger. */
final class Service
{
    private $db;
    private \VIPShop $shop;
    private Settings $settings;
    private Client $client;
    private $account;
    public function __construct($database,\VIPShop $shop,Settings $settings,Client $client,?callable $account=null)
    {
        $this->db=$database;$this->shop=$shop;$this->settings=$settings;$this->client=$client;
        $this->account=$account??function(int $id):string {
            $currencies=new \WebEngine\Backend\Commerce\CreditCurrencies($this->db);
            $username=$currencies->usernameForId($id);
            if($this->db->db->inTransaction()) {
                $account=$currencies->lockAccount($username);
                if((int)$account['user_id']!==$id)throw new WebhookException('INVALID_USER','Order owner changed');
            }
            return $username;
        };
    }
    private function table(string $constant): string
    {
        $value=defined($constant)?constant($constant):$constant;
        if(!is_string($value)||!preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/D',$value))throw new \LogicException('Invalid payment table mapping.');
        if(preg_match('/(?:ZendaWeb|WEBENGINE)_/i', $value) && function_exists('webengineConfigs')) {
            $config = webengineConfigs();
            $use3 = !empty($config['SQL_USE_3_DB']) || !empty($config['SQL_USE_WEB_DB']);
            $db3 = (string)($config['SQL_DB_3_NAME'] ?? $config['SQL_DB_WEB_NAME'] ?? '');
            $database = $use3 && $db3 !== '' ? $db3 : (!empty($config['SQL_USE_2_DB']) ? (string)($config['SQL_DB_2_NAME'] ?? '') : (string)($config['SQL_DB_NAME'] ?? ''));
            if($database !== '') {
                return '['.str_replace(']', ']]', $database).'].dbo.['.$value.']';
            }
        }
        return '[dbo].['.$value.']';
    }
    private function orders():string { return $this->table('ZendaWeb_VIPSHOP_ORDERS'); }
    private function bindings():string { return $this->table('ZendaWeb_XSOLLA_ORDERS'); }
    private function events():string { return $this->table('ZendaWeb_XSOLLA_EVENTS'); }
    private function active():void
    {
        $state=$this->db->fetchOneOrFail('SELECT @@TRANCOUNT AS transaction_count, XACT_STATE() AS transaction_state');
        if((int)($state['transaction_count']??0)<1||(int)($state['transaction_state']??0)!==1)throw new \RuntimeException('Xsolla transaction was rolled back.');
    }
    private function configureConnection():void
    {
        // Filtered indexes on our own ledger require these SQL Server session options.
        // Do not add filtered indexes to the shared legacy order table.
        if($this->db->db instanceof \PDO) $this->write('SET XACT_ABORT ON; SET ANSI_NULLS ON; SET QUOTED_IDENTIFIER ON; SET ANSI_PADDING ON; SET ANSI_WARNINGS ON; SET CONCAT_NULL_YIELDS_NULL ON; SET ARITHABORT ON; SET NUMERIC_ROUNDABORT OFF;',[]);
    }
    private function write(string $sql,array $params):void
    {
        if(!$this->db->query($sql,$params))throw new \RuntimeException('Xsolla database write failed.');
    }
    private function transaction(callable $operation)
    {
        $this->configureConnection();
        return $this->db->transaction(function()use($operation) { $result=$operation();$this->active();return $result; });
    }
    private function order(string $token,bool $lock=false):?array
    {
        return $this->db->fetchOneOrFail('SELECT * FROM '.$this->orders().($lock?' WITH (UPDLOCK,HOLDLOCK)':'').' WHERE order_token=?',[$token]);
    }
    private function binding(string $token,bool $lock=false):?array
    {
        return $this->db->fetchOneOrFail('SELECT * FROM '.$this->bindings().($lock?' WITH (UPDLOCK,HOLDLOCK)':'').' WHERE order_token=?',[$token]);
    }
    public function bind(string $token,int $variant):void
    {
        if(!$this->db->db->inTransaction())throw new \LogicException('Xsolla binding requires the order transaction.');
        $this->configureConnection();
        $order=$this->order(Protocol::local($token));
        if(!$order||$order['gateway']!=='xsolla')throw new \DomainException('Invalid Xsolla order.');
        if(($this->account)((int)$order['user_id'])!==$order['username'])throw new \DomainException('Invalid order owner.');
        $binding=$this->settings->binding($order,$variant);
        $this->write('INSERT INTO '.$this->bindings().' (order_token,project_id,sandbox,webhook_model,sku,reward_hash) VALUES (?,?,?,?,?,?)',
            [$token,$binding['project_id'],$binding['sandbox'],$binding['webhook_model'],$binding['sku'],$binding['reward_hash']]);
        $saved=$this->binding($token);
        if(!$saved||!hash_equals($binding['reward_hash'],(string)$saved['reward_hash'])||$saved['sku']!==$binding['sku'])throw new \RuntimeException('Xsolla order binding was not persisted.');
    }
    private function immutable(array $order,array $binding):void
    {
        if($order['gateway']!=='xsolla'||!hash_equals((string)$binding['reward_hash'],Settings::rewardHash($order)))throw new WebhookException('INCORRECT_INVOICE','Order binding changed');
        if((int)$binding['project_id']!==$this->settings->projectId()||(bool)$binding['sandbox']!==$this->settings->sandbox()||$binding['webhook_model']!==$this->settings->model())throw new WebhookException('INVALID_PARAMETER','Project configuration mismatch');
        if(($this->account)((int)$order['user_id'])!==$order['username'])throw new WebhookException('INVALID_USER','Order owner unavailable');
    }
    public function checkoutOrder(string $token,int $userId):array
    {
        if(!$this->settings->ready()||!$this->shop->isActive())throw new \DomainException('Xsolla checkout is unavailable.');
        $order=$this->order(Protocol::local($token));$binding=$this->binding($token);
        if(!$order||!$binding||(int)$order['user_id']!==$userId)throw new \DomainException('Order not found.');
        $this->immutable($order,$binding);
        if($this->settings->sandbox()&&(!function_exists('canAccessAdminCP')||!\canAccessAdminCP($order['username'])))throw new \DomainException('Sandbox checkout requires administrator access.');
        if($order['status']!=='pending'||(int)$order['delivered']!==0||(int)$binding['canceled']!==0||$binding['checkout_state']!=='new')throw new \DomainException('Checkout was already attempted. Inspect this order or create a new order.');
        return $order;
    }
    public function checkout(string $token,int $userId,string $requestId):string
    {
        // Commit reservation before network I/O, without keeping reward/account locks open.
        [$order,$binding]=$this->transaction(function()use($token,$userId,$requestId):array {
            $this->order(Protocol::local($token),true);$this->binding($token,true);
            $order=$this->checkoutOrder($token,$userId);$binding=$this->binding($token);
            $this->write('UPDATE '.$this->bindings()." SET checkout_state='creating',last_request_id=?,updated_at=SYSUTCDATETIME() WHERE order_token=?",[$requestId,$token]);
            $saved=$this->binding($token);
            if(!$saved||$saved['checkout_state']!=='creating'||$saved['last_request_id']!==$requestId)throw new \RuntimeException('Checkout reservation was not persisted.');
            return [$order,$binding];
        });
        try {
            $result=$this->client->create($order,$binding);
            $this->transaction(function()use($token,$result,$requestId):void {
                $order=$this->order($token,true);$binding=$this->binding($token,true);
                if(!$order||!$binding||$binding['checkout_state']!=='creating')throw new \RuntimeException('Checkout reservation changed.');
                $this->immutable($order,$binding);
                $this->recordPrice($order,$result['amount'],$result['currency']);
                $this->write('UPDATE '.$this->bindings()." SET provider_order_id=?,checkout_state='ready',last_request_id=?,updated_at=SYSUTCDATETIME() WHERE order_token=?",[$result['order_id'],$requestId,$token]);
                $saved=$this->binding($token);
                if(!$saved||$saved['provider_order_id']!==$result['order_id']||$saved['checkout_state']!=='ready')throw new \RuntimeException('Checkout binding was not persisted.');
            });
            return $result['url'];
        } catch(\Throwable $error) {
            try {
                $this->transaction(function()use($token,$requestId):void {
                    $this->order($token,true);$this->binding($token,true);
                    $this->write('UPDATE '.$this->bindings()." SET checkout_state='uncertain',review_reason='checkout_unconfirmed',last_request_id=?,updated_at=SYSUTCDATETIME() WHERE order_token=? AND checkout_state='creating'",[$requestId,$token]);
                });
            } catch(\Throwable $ignored) {}
            throw $error;
        }
    }
    private function audit(string $hash,string $type,?string $token,?string $transaction,string $requestId,string $outcome):void
    {
        $this->write('INSERT INTO '.$this->events().' (body_hash,event_type,order_token,transaction_id,request_id,outcome) VALUES (?,?,?,?,?,?)',[$hash,$type,$token,$transaction,$requestId,$outcome]);
    }
    private function duplicate(string $hash):bool
    {
        return $this->db->fetchOneOrFail('SELECT event_id FROM '.$this->events().' WITH (UPDLOCK,HOLDLOCK) WHERE body_hash=?',[$hash])!==null;
    }
    private function recordPrice(array $order,string $amount,string $currency):array
    {
        $amount=Protocol::positiveMoney($amount);$currency=Protocol::currency($currency);
        if(Protocol::money($order['price'])===$amount&&$order['currency']===$currency)return $order;
        // Only authenticated preflight or the signed, bound catalog order can
        // revise financial fields. The saved reward/account/SKU never changes.
        $order['price']=$amount;$order['currency']=$currency;$hash=Settings::rewardHash($order);$token=$order['order_token'];
        $this->write('UPDATE '.$this->orders().' SET price=?,currency=?,updated_at=GETDATE() WHERE order_token=?',[$amount,$currency,$token]);
        $this->write('UPDATE '.$this->bindings().' SET reward_hash=?,updated_at=SYSUTCDATETIME() WHERE order_token=?',[$hash,$token]);
        $savedOrder=$this->order($token);$savedBinding=$this->binding($token);
        if(!$savedOrder||!$savedBinding||Protocol::money($savedOrder['price'])!==$amount||$savedOrder['currency']!==$currency||!hash_equals($hash,(string)$savedBinding['reward_hash'])||!hash_equals($hash,Settings::rewardHash($savedOrder)))throw new \RuntimeException('Provider price was not persisted.');
        return $savedOrder;
    }
    private function financialScope(array $data):void
    {
        if((string)$this->settings->projectId()!==$data['project_id']||$this->settings->sandbox()!==$data['sandbox'])throw new WebhookException('INVALID_PARAMETER','Project or sandbox mismatch');
        if(isset($data['merchant_id'])&&$this->settings->merchantId()>0&&(string)$this->settings->merchantId()!==$data['merchant_id'])throw new WebhookException('INVALID_PARAMETER','Merchant mismatch');
        if(strlen($data['user_id'])>10||(int)$data['user_id']>2147483647)throw new WebhookException('INVALID_USER','Invalid user');
        try { ($this->account)((int)$data['user_id']); }
        catch(\DomainException $error) { throw new WebhookException('INVALID_USER','Invalid user'); }
    }
    private function evidenceHash(string $kind,array $data):string
    {
        // An explicit internal event, separate from the unchanged received-body
        // hash. It binds a paid/refunded fact to project/environment/account/tx;
        // variable financial totals are not a reward or order identifier.
        return hash('sha256','webengine-xsolla-evidence-v1:'.json_encode([$kind,(string)$this->settings->projectId(),$data['sandbox'],$data['user_id'],$data['transaction_id']],JSON_THROW_ON_ERROR));
    }
    private function waiting(array $data,string $hash,string $requestId):string
    {
        $this->financialScope($data);
        return $this->transaction(function()use($data,$hash,$requestId):string {
            if($this->duplicate($hash))return 'duplicate';
            $kind=$data['payment']?'payment_evidence':($data['chargeback']?'chargeback_evidence':($data['partial']?'partial_refund_evidence':'refund_evidence'));
            $proof=$this->evidenceHash($kind,$data);
            if(!$this->duplicate($proof))$this->audit($proof,$kind,null,$data['transaction_id'],$requestId,'awaiting_order');
            $this->audit($hash,$data['type'],null,$data['transaction_id'],$requestId,'awaiting_order');
            if(!$this->duplicate($proof)||!$this->duplicate($hash))throw new \RuntimeException('Unlinked financial evidence was not persisted.');
            return 'awaiting_order';
        });
    }
    private function pendingEvidence(array $data,string $token):array
    {
        foreach(['payment_evidence','refund_evidence','partial_refund_evidence','chargeback_evidence'] as $kind) {
            $hash=$this->evidenceHash($kind,$data);
            $event=$this->db->fetchOneOrFail('SELECT order_token FROM '.$this->events().' WITH (UPDLOCK,HOLDLOCK) WHERE body_hash=? AND event_type=? AND transaction_id=?',[$hash,$kind,$data['transaction_id']]);
            if(!$event)continue;
            if($event['order_token']!==null&&$event['order_token']!==$token)throw new WebhookException('INCORRECT_INVOICE','Financial evidence already linked');
            if($kind==='payment_evidence')$data['payment']=true;
            else {$data['cancel']=true;if($kind==='chargeback_evidence')$data['chargeback']=true;if($kind==='partial_refund_evidence')$data['partial']=true;}
            $this->write('UPDATE '.$this->events()." SET order_token=?,outcome='linked_evidence' WHERE body_hash=? AND order_token IS NULL",[$token,$hash]);
            $saved=$this->db->fetchOneOrFail('SELECT order_token FROM '.$this->events().' WHERE body_hash=? AND event_type=? AND transaction_id=?',[$hash,$kind,$data['transaction_id']]);
            if(!$saved||$saved['order_token']!==$token)throw new \RuntimeException('Financial evidence link was not persisted.');
        }
        return $data;
    }
    private function find(array $data):?string
    {
        if($data['external_id']!==null)return $data['external_id'];
        if($data['order_id']!==null){$column='provider_order_id';$value=$data['order_id'];}
        else {$column='transaction_id';$value=$data['transaction_id'];}
        if($value===null)return null;
        $binding=$this->db->fetchOneOrFail('SELECT order_token FROM '.$this->bindings().' WHERE project_id=? AND sandbox=? AND '.$column.'=?',[$this->settings->projectId(),$data['sandbox']?1:0,$value]);
        return $binding['order_token']??null;
    }
    private function validate(array $data,array $order,array $binding):void
    {
        $this->immutable($order,$binding);
        if((isset($data['project_id'])&&(string)$binding['project_id']!==$data['project_id'])||(bool)$binding['sandbox']!==$data['sandbox'])throw new WebhookException('INVALID_PARAMETER','Project or sandbox mismatch');
        if(isset($data['merchant_id'])&&$this->settings->merchantId()>0&&(string)$this->settings->merchantId()!==$data['merchant_id'])throw new WebhookException('INVALID_PARAMETER','Merchant mismatch');
        if((string)$order['user_id']!==$data['user_id'])throw new WebhookException('INVALID_USER','Order owner mismatch');
        if($data['external_id']!==null&&$data['external_id']!==$order['order_token'])throw new WebhookException('INCORRECT_INVOICE','Order reference mismatch');
        if($data['order_id']!==null&&$data['order_id']!==$binding['provider_order_id'])throw new WebhookException('INCORRECT_INVOICE','Provider order mismatch');
        if(isset($data['sku'])&&$data['sku']!==$binding['sku'])throw new WebhookException('INVALID_PARAMETER','Package mismatch');
        // Xsolla owns final prices and payment currencies. Amounts are parsed
        // exactly, but never used to choose an order or calculate its rewards.
        if(!empty($binding['transaction_id'])&&$binding['transaction_id']!==$data['transaction_id'])throw new WebhookException('INCORRECT_INVOICE','Transaction mismatch');
        if($binding['checkout_state']!=='ready')throw new \RuntimeException('Checkout binding is not ready.');
    }
    public function handleRaw(string $raw,string $authorization,string $requestId):string
    {
        Protocol::authenticate($raw,$authorization,$this->settings->secret());
        $event=Protocol::json($raw);$type=$event['notification_type'];$hash=hash('sha256',$raw);
        if($type==='user_validation') {
            if(isset($event['settings']['project_id'])&&Protocol::id($event['settings']['project_id'])!==(string)$this->settings->projectId())throw new WebhookException('INVALID_PARAMETER','Project mismatch');
            if(isset($event['settings']['merchant_id'])&&$this->settings->merchantId()>0&&Protocol::id($event['settings']['merchant_id'])!==(string)$this->settings->merchantId())throw new WebhookException('INVALID_PARAMETER','Merchant mismatch');
            try {
                // User validation failures must use INVALID_USER, including IDs
                // generated by Publisher Account's nonexistent-user test.
                $id=Protocol::id($event['user']['id']??null);
                if(strlen($id)>10||(int)$id>2147483647)throw new WebhookException('INVALID_USER','Invalid user');
                ($this->account)((int)$id);
            } catch(\DomainException $error) { throw new WebhookException('INVALID_USER','Invalid user'); }
            return 'user_validated';
        }
        if(in_array($type,['ps_declined','dispute'],true))return $this->advisory($event,$hash,$requestId);
        $data=Protocol::normalize($event,$this->settings->model());$token=$this->find($data);
        if($token===null) {
            // Permission options can remove both custom parameters and purchase.order.
            // Persist signed financial evidence so sequential delivery can continue.
            if($data['external_id']===null&&$data['order_id']===null&&in_array($type,['payment','refund','partial_refund'],true)) {
                $outcome=$this->waiting($data,$hash,$requestId);
                // An item callback may have committed while the financial proof
                // waited for its event lock. Join it now instead of stranding both.
                $token=$this->find($data);
                if($token===null)return $outcome;
            } else { throw new WebhookException('INCORRECT_INVOICE','Unknown order'); }
        }
        return $this->transaction(function()use($data,$token,$hash,$requestId,$type):string {
            // Fixed lock order: generic order, Xsolla binding, event hash, reward account.
            $order=$this->order($token,true);$binding=$this->binding($token,true);
            if(!$order||!$binding)throw new WebhookException('INCORRECT_INVOICE','Unknown order');
            $this->validate($data,$order,$binding);
            $receipt=$this->db->fetchOneOrFail('SELECT order_token,outcome FROM '.$this->events().' WITH (UPDLOCK,HOLDLOCK) WHERE body_hash=?',[$hash]);
            $adopting=$receipt&&$receipt['order_token']===null&&$receipt['outcome']==='awaiting_order';
            if($receipt&&!$adopting)return 'duplicate';
            $data=$this->pendingEvidence($data,$token);
            if($data['items']&&!$data['cancel']&&(int)$binding['fulfilled']===0&&(int)$binding['canceled']===0)$order=$this->recordPrice($order,$data['amount'],$data['currency']);
            // Separate item cancellation does not carry the chargeback reason. Retain
            // financial classification regardless of financial/item arrival order.
            if($data['cancel']&&$binding['review_reason']==='chargeback_ignored')$data['chargeback']=true;
            $expectedPayment=($binding['payment_seen']||$data['payment'])?1:0;
            $expectedItems=($binding['items_seen']||$data['items'])?1:0;
            $expectedCanceled=($binding['canceled']||$data['cancel'])?1:0;
            $expectedReason=$data['cancel']?($data['chargeback']?'chargeback_ignored':($data['partial']?'partial_refund':'provider_cancellation')):$binding['review_reason'];
            $this->write('UPDATE '.$this->bindings().' SET transaction_id=?,payment_seen=?,items_seen=?,canceled=?,review_reason=?,last_request_id=?,updated_at=SYSUTCDATETIME() WHERE order_token=?',
                [$data['transaction_id'],$expectedPayment,$expectedItems,$expectedCanceled,$expectedReason,$requestId,$token]);
            $binding=$this->binding($token);
            if(!$binding||$binding['transaction_id']!==$data['transaction_id']||(int)$binding['payment_seen']!==$expectedPayment
                ||(int)$binding['items_seen']!==$expectedItems||(int)$binding['canceled']!==$expectedCanceled||$binding['review_reason']!==$expectedReason)throw new \RuntimeException('Payment evidence was not persisted.');
            $outcome='awaiting_evidence';
            if($data['cancel']) {
                $outcome=$data['chargeback']?'chargeback_ignored':((int)$binding['fulfilled']===1?'refund_review':'canceled');
                $status=(int)$binding['fulfilled']===1?($data['chargeback']?((int)$binding['sandbox']===1?'sandbox_paid':'paid'):'refund_review'):'refunded';
                $this->write('UPDATE '.$this->orders().' SET status=?,gateway_txn_id=?,updated_at=GETDATE() WHERE order_token=?',[$status,$this->transactionName($binding),$token]);
            } elseif((int)$binding['canceled']===1) {
                $outcome='cancellation_retained';
            } elseif((int)$binding['fulfilled']===1) {
                if((int)$order['delivered']!==1)throw new \RuntimeException('Fulfillment ledger and order disagree.');
                $outcome='already_fulfilled';
            } elseif((int)$binding['payment_seen']===1&&(int)$binding['items_seen']===1) {
                if((int)$order['delivered']!==0||!in_array($order['status'],['pending','failed','sandbox_paid'],true))throw new \RuntimeException('Order requires reconciliation.');
                if($order['product_type']==='coins') {
                    if((int)$order['credits_amount']<1)throw new \RuntimeException('Invalid coin reward.');
                    $this->shop->deliverCoins($order['username'],$order['credits_type'],(int)$order['credits_amount'],(int)$binding['sandbox']===1?'vipshop-xsolla-sandbox':'vipshop-xsolla');
                } elseif($order['product_type']==='vip') {
                    if((int)$order['vip_level']<1||(int)$order['vip_level']>3||(int)$order['vip_days']<1)throw new \RuntimeException('Invalid VIP reward.');
                    $this->shop->deliverVip($order['username'],(int)$order['vip_level'],(int)$order['vip_days']);
                } else { throw new \RuntimeException('Invalid reward type.'); }
                $this->write('UPDATE '.$this->bindings().' SET fulfilled=1,updated_at=SYSUTCDATETIME() WHERE order_token=?',[$token]);
                $this->write('UPDATE '.$this->orders()." SET status=?,delivered=1,paid_at=COALESCE(paid_at,GETDATE()),gateway_txn_id=?,updated_at=GETDATE() WHERE order_token=?",[(int)$binding['sandbox']===1?'sandbox_paid':'paid',$this->transactionName($binding),$token]);
                $outcome=(int)$binding['sandbox']===1?'sandbox_fulfilled':'fulfilled';
            }
            if($adopting)$this->write('UPDATE '.$this->events().' SET order_token=?,outcome=? WHERE body_hash=?',[$token,$outcome,$hash]);
            else $this->audit($hash,$type,$token,$data['transaction_id'],$requestId,$outcome);
            $savedReceipt=$this->db->fetchOneOrFail('SELECT order_token,outcome FROM '.$this->events().' WHERE body_hash=?',[$hash]);
            if(!$savedReceipt||$savedReceipt['order_token']!==$token||$savedReceipt['outcome']!==$outcome)throw new \RuntimeException('Payment event was not persisted.');
            $saved=$this->binding($token);$savedOrder=$this->order($token);
            if(!$saved||!$savedOrder||$saved['transaction_id']!==$data['transaction_id']
                || (in_array($outcome,['fulfilled','sandbox_fulfilled'],true)&&((int)$saved['fulfilled']!==1||(int)$savedOrder['delivered']!==1||$savedOrder['status']!==($outcome==='sandbox_fulfilled'?'sandbox_paid':'paid')))
                || ($data['cancel']&&((int)$saved['canceled']!==1||$savedOrder['status']!==$status)))throw new \RuntimeException('Payment state was not persisted.');
            return $outcome;
        });
    }
    private function transactionName(array $binding):string { return ((int)$binding['sandbox']===1?'sandbox:':'live:').$binding['project_id'].':'.$binding['transaction_id']; }
    private function advisory(array $event,string $hash,string $requestId):string
    {
        $type=$event['notification_type'];
        if(Protocol::id($event['settings']['project_id']??null)!==(string)$this->settings->projectId())throw new WebhookException('INVALID_PARAMETER','Project mismatch');
        if(isset($event['settings']['merchant_id'])&&$this->settings->merchantId()>0&&Protocol::id($event['settings']['merchant_id'])!==(string)$this->settings->merchantId())throw new WebhookException('INVALID_PARAMETER','Merchant mismatch');
        $transaction=Protocol::id($event['transaction']['id']??null);$user=Protocol::id($event['user']['id']??null);
        // Disputes have no documented dry_run field. They are audit-only and
        // use the configured project/environment plus an existing transaction binding.
        $sandbox=$type==='dispute'&&!isset($event['transaction']['dry_run'])?$this->settings->sandbox():Protocol::sandboxFlag($event['transaction']['dry_run']??0);
        if($sandbox!==$this->settings->sandbox())throw new WebhookException('INVALID_PARAMETER','Sandbox mismatch');
        $external=isset($event['transaction']['external_id'])?Protocol::local($event['transaction']['external_id']):null;
        $token=$this->find(['external_id'=>$external,'order_id'=>null,'transaction_id'=>$transaction,'sandbox'=>$sandbox]);
        return $this->transaction(function()use($type,$token,$transaction,$user,$hash,$requestId):string {
            $order=$token!==null?$this->order($token,true):null;$binding=$token!==null?$this->binding($token,true):null;
            if($token!==null&&(!$order||!$binding))throw new WebhookException('INCORRECT_INVOICE','Unknown order');
            if($order) {
                $this->immutable($order,$binding);
                if((string)$order['user_id']!==$user)throw new WebhookException('INVALID_USER','Order owner mismatch');
                if($type==='dispute'&&!empty($binding['transaction_id'])&&$binding['transaction_id']!==$transaction)throw new WebhookException('INCORRECT_INVOICE','Transaction mismatch');
            }
            if($this->duplicate($hash))return 'duplicate';
            if($type==='ps_declined'&&$order&&(int)$binding['fulfilled']===0&&(int)$binding['canceled']===0&&$order['status']==='pending')
                $this->write('UPDATE '.$this->orders()." SET status='failed',updated_at=GETDATE() WHERE order_token=?",[$token]);
            $outcome=$type==='dispute'?'dispute_ignored':($token===null?'unmatched_decline':'declined');
            $this->audit($hash,$type,$token,$transaction,$requestId,$outcome);
            if(!$this->duplicate($hash))throw new \RuntimeException('Payment event was not persisted.');
            return $outcome;
        });
    }
    public function inspect(int $limit=100):array
    {
        $limit=max(1,min(250,$limit));
        return ['orders'=>$this->db->fetchAllOrFail('SELECT TOP '.$limit.' o.*,x.project_id,x.sandbox,x.webhook_model,x.sku,x.provider_order_id,x.transaction_id,x.checkout_state,x.payment_seen,x.items_seen,x.fulfilled,x.canceled,x.review_reason,x.last_request_id,x.updated_at AS xsolla_updated_at FROM '.$this->orders().' o INNER JOIN '.$this->bindings().' x ON x.order_token=o.order_token ORDER BY o.order_id DESC'),
            'events'=>$this->db->fetchAllOrFail('SELECT TOP '.$limit.' event_id,event_type,order_token,transaction_id,request_id,outcome,created_at FROM '.$this->events().' ORDER BY event_id DESC')];
    }
}
