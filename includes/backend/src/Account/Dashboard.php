<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

/** Read-only account overview. Never loads characters or exposes raw account rows. */
final class Dashboard
{
    private AccountReadRepository $accounts;
    private ConnectionHistoryReadRepository $historyReader;
    private $shopFactory, $creditsFactory;
    /**
     * Compatibility entry point: legacy readers/factories/callbacks remain supported.
     * The fourth factory stays inert; vote balances are configured credits only.
     * @param ConnectionHistoryReadRepository|callable $historyReader
     */
    public function __construct($accounts, callable $shopFactory, callable $creditsFactory, callable $voteFactory, $historyReader)
    {
        $this->accounts=$accounts instanceof AccountReadRepository?$accounts:new LegacyAccountReadRepository($accounts);
        $this->shopFactory=$shopFactory;
        $this->creditsFactory=static function()use($creditsFactory):CreditReadRepository{
            $credits=$creditsFactory();
            return $credits instanceof CreditReadRepository?$credits:new LegacyCreditReadRepository($credits);
        };
        $this->historyReader=$historyReader instanceof ConnectionHistoryReadRepository?$historyReader:new CallableConnectionHistoryReadRepository($historyReader);
    }
    /** @param callable $creditRepositoryFactory Creates a fresh reader for each overview read. */
    public static function fromRepositories(AccountReadRepository $accounts, callable $shopFactory, callable $creditRepositoryFactory, ConnectionHistoryReadRepository $history):self
    {
        return new self($accounts,$shopFactory,$creditRepositoryFactory,static function(){return null;},$history);
    }
    private static function date($value): ?int
    {
        if(!is_scalar($value)||$value==='')return null;
        $time=is_numeric($value)?(int)$value:strtotime((string)$value);
        return $time!==false&&$time>0?$time:null;
    }
    public function read(int $userId,string $username,array $display,array $features,string $websiteIp=''): array
    {
        if($userId<1||$username==='')throw new \DomainException('Could not load account information.');
        $account=$this->accounts->accountInformation($userId);
        if(!is_array($account))throw new \DomainException('Could not load account information.');
        // The identifiers of the account belong to the authority in force: an
        // activated draft owns them and refuses one it did not review, and a
        // legacy installation keeps its profile identifiers.
        $memberIdColumn=\WebEngine\Backend\Game\Schema::reviewed('_CLMN_MEMBID_','memb_guid');
        $usernameColumn=\WebEngine\Backend\Game\Schema::reviewed('_CLMN_USERNM_','memb___id');
        if((int)($account[$memberIdColumn]??0)!==$userId||strcasecmp((string)($account[$usernameColumn]??''),$username)!==0)throw new \DomainException('Could not load account information.');
        // The block code decides whether the account is reported as blocked,
        // so it is refused when the authority in force cannot read it: an
        // account reported as active because its block code was unreadable
        // would be a false statement about a real account.
        $blockColumn=\WebEngine\Backend\Game\Schema::reviewed('_CLMN_BLOCCODE_','bloc_code');
        // The address is a detail of the overview, so it is absent when the
        // authority in force does not have the column.
        $emailColumn=\WebEngine\Backend\Game\Schema::reviewedOptional('_CLMN_EMAIL_');
        $data=['username'=>(string)$account[$usernameColumn],'id'=>$userId,'email'=>$emailColumn===null?'':(string)($account[$emailColumn]??''),'blocked'=>!empty($account[$blockColumn]),'created'=>null,
            'online'=>null,'connection'=>null,'vip'=>null,'wallet'=>[],'vote'=>null,'orders'=>null,'history'=>null,'unavailable'=>[],'display'=>$display,'features'=>$features,
            'website_ip'=>filter_var($websiteIp,FILTER_VALIDATE_IP)?$websiteIp:null];
        foreach(['reg_date','RegDate','RegisterDate','RegistrationDate'] as $field){if(isset($account[$field])&&self::date($account[$field])!==null){$data['created']=self::date($account[$field]);break;}}
        $optional=function(string $section,callable $read,$fallback=null)use(&$data){
            try{return $read();}catch(\Throwable $error){$data['unavailable'][]=$section;\WebEngine\Backend\Support\ErrorHandler::report($error,'account.dashboard','read.'.$section,'ACCOUNT_SECTION_UNAVAILABLE');return $fallback;}
        };
        if(!empty($display['show_online_status']))$data['online']=$optional('online',function()use($username){return (bool)$this->accounts->accountOnline($username);});
        if(!empty($display['show_last_connection'])){
            $row=$optional('connection',function()use($username){return $this->accounts->accountMembStat($username);});
            if(is_array($row)){
                // The server name and the address of a status row belong to
                // the authority in force, and an authority that does not have
                // them reports them empty.
                $serverColumn=\WebEngine\Backend\Game\Schema::reviewedOptional('_CLMN_MS_GS_');
                $addressColumn=\WebEngine\Backend\Game\Schema::reviewedOptional('_CLMN_MS_IP_');
                $data['connection']=['login'=>self::date($row['ConnectTM']??null),'logout'=>self::date($row['DisConnectTM']??null),
                    'server'=>$serverColumn===null?'':(string)($row[$serverColumn]??''),
                    'ip'=>$addressColumn===null?'':(string)($row[$addressColumn]??'')];
            }
            $history=$optional('history',function()use($username){return $this->historyReader->recent($username);});
            if(is_array($history)){
                $normalized=$this->historyReader instanceof NormalizedConnectionHistoryReadRepository;
                // The columns of the connection log belong to the authority
                // in force, and a deployment without a reviewed column of it
                // reports no detail instead of a guessed one.
                $historyColumns=['date'=>\WebEngine\Backend\Game\Schema::reviewedOptional('_CLMN_CH_DATE_'),
                    'server'=>\WebEngine\Backend\Game\Schema::reviewedOptional('_CLMN_CH_SRVNM_'),
                    'ip'=>\WebEngine\Backend\Game\Schema::reviewedOptional('_CLMN_CH_IP_'),
                    'state'=>\WebEngine\Backend\Game\Schema::reviewedOptional('_CLMN_CH_STATE_')];
                $data['history']=array_map(static function(array $row)use($normalized,$historyColumns):array{
                    if($normalized)return ['date'=>self::date($row['date']??null),'server'=>(string)($row['server']??''),'ip'=>(string)($row['ip']??''),'state'=>(string)($row['state']??'')];
                    $date=$historyColumns['date']===null?null:($row[$historyColumns['date']]??null);
                    $server=$historyColumns['server']===null?'':(string)($row[$historyColumns['server']]??'');
                    $address=$historyColumns['ip']===null?'':(string)($row[$historyColumns['ip']]??'');
                    $state=$historyColumns['state']===null?'':(string)($row[$historyColumns['state']]??'');
                    return ['date'=>self::date($date),'server'=>$server,'ip'=>$address,'state'=>$state];
                },$history);
            }
        }
        $needsShop=!empty($features['shop']);
        foreach(['show_vip','show_vip_expiry'] as $flag)$needsShop=$needsShop||!empty($display[$flag]);
        $shop=$needsShop?$optional('shop',function(){return ($this->shopFactory)();}):null;
        if($shop!==null){
            if(!empty($display['show_vip'])||!empty($display['show_vip_expiry']))$data['vip']=$optional('vip',function()use($shop,$username){return $shop->currentVipStatus($username);});
            if(!empty($features['shop'])){
                $orders=$optional('orders',function()use($shop,$userId){return $shop->getUserOrders($userId,5);});
                if(is_array($orders))$data['orders']=array_map(static function(array $order):array{
                    $token=(string)($order['order_token']??'');$status=(string)($order['status']??'');
                    return ['id'=>(int)$order['order_id'],'name'=>(string)$order['product_name'],'status'=>$status,'delivered'=>!empty($order['delivered']),
                        'price'=>(float)$order['price'],'currency'=>(string)$order['currency'],'gateway'=>(string)$order['gateway'],'date'=>self::date($order['created_at']??null),
                        'resume'=>$status==='pending'&&empty($order['delivered'])&&preg_match('/^[a-f0-9]{64}$/i',$token)?$token:null];
                },$orders);
            }
        }
        if(!empty($display['show_credits'])){
            $optional('credits',function()use(&$data,$account,$optional,$memberIdColumn,$usernameColumn,$emailColumn){
                $credits=($this->creditsFactory)();$configs=$credits->configurations();
                $references=array_column($data['wallet'],'key');
                foreach(is_array($configs)?$configs:[] as $config){
                    if(empty($config['config_display']))continue;
                    $reference=\WebEngine\Backend\Commerce\CreditCurrencies::reference((int)$config['config_id']);
                    if(in_array($reference,$references,true))continue;
                    $name=(string)$config['config_title'];
                    $identifiers=['userid'=>$account[$memberIdColumn],'username'=>$account[$usernameColumn]];
                    if($emailColumn!==null)$identifiers['email']=$account[$emailColumn]??'';
                    if(!isset($identifiers[$config['config_user_col_id']])){
                        // A configuration that identifies accounts by a column
                        // the authority in force does not have leaves that
                        // balance unknown, and an unknown balance is not a
                        // zero balance.
                        $data['unavailable'][]='credit_balance';
                        continue;
                    }
                    $value=$optional('credit_balance',function()use($credits,$config,$identifiers){return $credits->balance($config['config_id'],$identifiers[$config['config_user_col_id']]);});
                    $data['wallet'][]=['key'=>$reference,'name'=>$name,'icon'=>'fa-coins','value'=>$value===null?null:(float)$value];
                    $references[]=$reference;
                }
            });
        }
        $data['unavailable']=array_values(array_unique($data['unavailable']));
        return $data;
    }
}
