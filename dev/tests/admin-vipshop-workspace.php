<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
// Isolated settings and synthetic database only; never connects to the live store.
$root=dirname(__DIR__,2);
$originalXsollaConfig=getenv('XSOLLA_CONFIG_FILE');
$privateFixture=sys_get_temp_dir().'/webengine-xsolla-workspace-'.bin2hex(random_bytes(6));
mkdir($privateFixture);
$privateDirectory=$privateFixture.'/includes/config/private';
mkdir($privateDirectory,0700,true);
file_put_contents($privateDirectory.'/.htaccess',"Require all denied\n");
$xsollaFixture=$privateDirectory.'/webengine-xsolla.json';
$GLOBALS['workspacePrivateRoot']=$privateFixture;
file_put_contents($xsollaFixture,json_encode(['enabled'=>false,'sandbox'=>true,'project_id'=>0,'merchant_id'=>0,'webhook_model'=>'combined','country'=>'AR','return_url'=>'','api_key'=>'SECRET-XSOLLA-API','webhook_secret'=>'SECRET-XSOLLA-HOOK','packages'=>[],'sandbox_verified'=>false,'security_review_passed'=>false,'production_enabled'=>false]));
putenv('XSOLLA_CONFIG_FILE='.$xsollaFixture);
$fixture=__DIR__.'/runtime-vipshop-workspace-'.bin2hex(random_bytes(6));
mkdir($fixture);
define('access','fixture');define('__BASE_URL__','https://fixture.invalid/');
define('__PATH_CONFIGS__',$fixture.'/');define('__PATH_ADMINCP_INC__',$root.'/admincp/inc/');
require_once $root.'/includes/classes/class.vipshop.php';
file_put_contents($fixture.'/webengine.json',json_encode(['SQL_DB_NAME'=>'Fixture']));
$GLOBALS['workspaceConfigRepository']=new \WebEngine\Backend\Config\Repository($fixture);
function loadConfig($name){return !empty($GLOBALS['useCachedConfig'])?backend()->config()->json($name):json_decode(file_get_contents(__PATH_CONFIGS__.$name.'.json'),true,512,JSON_THROW_ON_ERROR);}
function config($name,$return=false){if($name!=='admins')throw new RuntimeException('Only fixture administrators are permitted.');return ['FixtureOwner'=>100,'FixtureStaff'=>50];}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture-token">';}
function csrf_validate(){return $GLOBALS['validCsrf']??true;}
function check_value($value){return $value!==null&&$value!=='';}
function canAccessAdminCP($username){return $username==='FixtureOwner';}
function message($type,$message){$GLOBALS['messages'][]=[$type,$message];}
function enabledisableCheckboxes($name,$value,$enabled,$disabled){echo '<label><input type="radio" name="'.$name.'" value="1" '.($value?'checked':'').'>'.$enabled.'</label><label><input type="radio" name="'.$name.'" value="0" '.(!$value?'checked':'').'>'.$disabled.'</label>';}
class WorkspaceDatabase{
    public function fetchAllOrFail($query,$args=[]){
        if(strpos($query,'WEBENGINE_XSOLLA')!==false||strpos($query,'ZendaWeb_XSOLLA')!==false){$GLOBALS['xsollaReads']=($GLOBALS['xsollaReads']??0)+1;throw new RuntimeException('RAW-SQL-ERROR-XsollaFixture');}
        if(strpos($query,'ZendaWeb_CREDITS_CONFIG')===false)throw new RuntimeException('Only fixture currency reads are permitted.');
        return [['config_id'=>1,'config_title'=>'Fixture coins','config_database'=>'MuOnline','config_table'=>'CashShopData','config_credits_col'=>'WCoinC','config_user_col'=>'AccountID','config_user_col_id'=>'username','config_checkonline'=>1]];
    }
    public function query($query,$args=[]){$GLOBALS['fixtureWrites']=($GLOBALS['fixtureWrites']??0)+1;throw new RuntimeException('Unexpected fixture database write.');}
}
class Connection{public static function Database($name){return new WorkspaceDatabase();}}
class WorkspaceOrders extends VIPShop{
    public function getAllOrders($limit=250){$paypal=['order_id'=>12,'username'=>'Fixture','product_name'=>'VIP Gold','product_type'=>'vip','vip_days'=>30,'price'=>'4.50','currency'=>'USD','gateway'=>'paypal','gateway_txn_id'=>'fixture-txn','status'=>'paid','created_at'=>'2026-10-01 12:00:00','paid_at'=>'2026-10-01 12:01:00','updated_at'=>'2026-10-01 12:01:01','order_token'=>str_repeat('a',64),'delivered'=>1];return $GLOBALS['fixtureOrderRows']??[$paypal,array_replace($paypal,['order_id'=>13,'gateway'=>'xsolla','gateway_txn_id'=>'live:123:456','order_token'=>str_repeat('b',64)])];}
    public function adminResendOrder($token,$expectedUpdatedAt){$GLOBALS['manualOrderActions']=($GLOBALS['manualOrderActions']??0)+1;throw new RuntimeException('Unexpected manual order delivery.');}
    public function refundOrder($token,$expectedUpdatedAt=null,$paymentwallEvent=null){$GLOBALS['manualOrderActions']=($GLOBALS['manualOrderActions']??0)+1;throw new RuntimeException('Unexpected manual order reversal.');}
}
class WorkspaceKernel{
    public function root(){return $GLOBALS['workspacePrivateRoot'];}
    public function config(){return $GLOBALS['workspaceConfigRepository'];}
    public function services(){return new class{public function get($name){if($name!=='payments.shop')throw new RuntimeException('Unexpected service.');return new WorkspaceOrders();}};}
}
function backend(){return new WorkspaceKernel();}
$checks=0;
function workspaceCheck($condition,$message){global $checks;if(!$condition)throw new RuntimeException($message);$checks++;}
function workspaceDom($html){$doc=new DOMDocument();libxml_use_internal_errors(true);$doc->loadHTML('<html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>');libxml_clear_errors();return new DOMXPath($doc);}
function workspaceFormPost(DOMXPath $dom,string $formId):array{
    $pairs=[];
    foreach($dom->query('//*[@id="'.$formId.'"]//input | //*[@id="'.$formId.'"]//textarea | //*[@id="'.$formId.'"]//select') as $field){
        if($dom->query('ancestor::template',$field)->length)continue;
        $name=$field->getAttribute('name');if($name===''||$field->hasAttribute('disabled'))continue;
        $type=$field->getAttribute('type');if(in_array($type,['checkbox','radio'],true)&&!$field->hasAttribute('checked'))continue;
        if($field->tagName==='select'){$selected=$dom->query('.//option[@selected]',$field)->item(0)??$dom->query('.//option',$field)->item(0);$value=$selected?$selected->getAttribute('value'):'';}
        else $value=$field->tagName==='textarea'?$field->textContent:$field->getAttribute('value');
        $pairs[]=urlencode($name).'='.urlencode($value);
    }
    parse_str(implode('&',$pairs),$post);return $post;
}
$config=['active'=>true,'shop_title'=>'Fixture store','currency'=>'USD','site_base_url'=>__BASE_URL__,'coins_max_multiplier'=>10,'vip_durations'=>[7,30],'vip_discounts'=>[],'coins_discounts'=>[],
    'gateways'=>['paypal'=>true,'mercadopago'=>true,'tebex'=>false,'paymentwall'=>true,'test'=>true],
    'paypal_email'=>'seller@example.invalid','paypal_client_id'=>'client-id','paypal_client_secret'=>'SECRET-PAYPAL','paypal_webhook_id'=>'hook-id','paypal_enable_sandbox'=>true,
    'mercadopago_access_token'=>'SECRET-MP','mercadopago_public_key'=>'public-mp','mercadopago_sandbox'=>true,
    'tebex_public_token'=>'public-tebex','tebex_private_key'=>'SECRET-TEBEX','tebex_webhook_secret'=>'SECRET-HOOK','tebex_packages'=>['gold'=>['30'=>'123']],
    'paymentwall_project_key'=>'public-pw','paymentwall_secret_key'=>'SECRET-PW','paymentwall_widget'=>'p1_1','paymentwall_test_mode'=>true,
    'vips'=>[],'coins'=>[['code'=>'coins','name'=>'Coins','credit_type'=>'credit:1','active'=>true,'amount'=>100,'price'=>2,'description'=>'Coin pack']]];
foreach(['bronze','silver','gold'] as $index=>$code)$config['vips'][]=['code'=>$code,'name'=>ucfirst($code),'level'=>$index+1,'active'=>true,'days'=>30,'price'=>$index+2,'description'=>'Benefits','perks'=>['Bonus']];
try{
    file_put_contents($fixture.'/vipshop.json',json_encode($config));
    $_GET=['module'=>'modules_manager','config'=>'vipshop','vipshop_tab'=>'paypal'];$_POST=[];$_SESSION=['username'=>'FixtureOwner'];$_SERVER['REQUEST_METHOD']='GET';$GLOBALS['messages']=[];
    $combinedAction=$argv[1]??'';
    if(in_array($combinedAction,['--combined-resend','--combined-refund'],true)){
        $privateView=\WebEngine\Backend\Payments\Xsolla\AdminSettings::view($privateFixture);
        $_SESSION['vipshop_resend_nonce']='fixture-order-nonce';$_SERVER['REQUEST_METHOD']='POST';
        $_POST=['submit_xsolla_changes'=>'1','submit_changes'=>'1','vipshop_tab'=>'xsolla','xsolla_revision'=>$privateView['revision'],
            'setting_xsolla_enabled'=>'0','setting_xsolla_sandbox'=>'1','setting_xsolla_project_id'=>'0','setting_xsolla_merchant_id'=>'0',
            'setting_xsolla_webhook_model'=>'combined','setting_xsolla_country'=>'AR','setting_xsolla_return_url'=>'','setting_xsolla_api_key'=>'','setting_xsolla_webhook_secret'=>'',
            'xsolla_rows'=>[['mapping'=>'','sku'=>'','amount'=>'','currency'=>'']],
            ($combinedAction==='--combined-resend'?'vipshop_resend':'vipshop_refund')=>'1','order_token'=>str_repeat('a',64),'order_updated_at'=>'2026-10-01 12:01:01','resend_nonce'=>'fixture-order-nonce'];
    }
    ob_start();require $root.'/admincp/modules/vipshop.php';$html=ob_get_clean();$dom=workspaceDom($html);
    if(in_array($combinedAction,['--combined-resend','--combined-refund'],true)){
        workspaceCheck($GLOBALS['messages']===[['success','Xsolla settings saved.']],'A combined POST executes only the Xsolla configuration handler.');
        workspaceCheck(file_get_contents($fixture.'/vipshop.json')===json_encode($config),'A combined POST leaves all other provider settings unchanged.');
        workspaceCheck(($GLOBALS['manualOrderActions']??0)===0&&($GLOBALS['fixtureWrites']??0)===0,'A combined POST cannot deliver, reverse or write payment orders.');
        workspaceCheck($_SESSION['vipshop_resend_nonce']==='fixture-order-nonce','A combined POST does not consume the manual order action nonce.');
        workspaceCheck($dom->query('//*[@id="vipshop-panel-xsolla" and not(@hidden)]')->length===1,'A combined POST remains on the Xsolla settings tab.');
        echo "PASS: $checks combined Xsolla configuration and manual-action isolation checks.\n";
        return;
    }
    workspaceCheck(!$GLOBALS['messages'],'Actual workspace renders without errors.');
    workspaceCheck(strpos($html,'https://fixture.invalid/api/payments/tebex-webhook.php')!==false&&strpos($html,'tebex/vipshop/webhook/')===false,'AdminCP shows the canonical Tebex API webhook URL.');
    workspaceCheck($dom->query('//*[@role="tab"]')->length===10,'Ten section tabs render, including Stripe and the independent Xsolla inspector.');
    foreach(['general','products','paypal','mercadopago','tebex','paymentwall','stripe','xsolla','test','orders'] as $tab)workspaceCheck($dom->query('//*[@role="tab" and @data-vipshop-tab="'.$tab.'"]')->length===1,'The existing section or additive inspector is available: '.$tab);
    workspaceCheck($dom->query('//*[@role="tabpanel" and not(@hidden)]')->length===1&&$dom->query('//*[@id="vipshop-panel-paypal" and not(@hidden)]')->length===1,'Requested provider is the only visible panel.');
    foreach(['paypal'=>'setting_paypal_secret','mercadopago'=>'setting_mp_access_token','tebex'=>'setting_tebex_webhook_secret','paymentwall'=>'setting_paymentwall_secret_key','stripe'=>'setting_stripe_webhook_secret','test'=>'setting_gw_test','products'=>'vip_rows[0][name]','general'=>'setting_title'] as $tab=>$field){
        workspaceCheck($dom->query('//*[@id="vipshop-settings"]//*[@data-vipshop-panel="'.$tab.'"]//*[@name="'.$field.'"]')->length>=1,'Configuration field belongs to its section and the shared settings form: '.$field);
    }
    foreach(['SECRET-PAYPAL','SECRET-MP','SECRET-TEBEX','SECRET-HOOK','SECRET-PW'] as $secret)workspaceCheck(strpos($html,$secret)===false,'Saved secret is never printed.');
    workspaceCheck($dom->query('//*[@id="vipshop-settings"]//form')->length===0,'No order action is nested in the settings form.');
    workspaceCheck($dom->query('//*[@id="vipshop-settings"]//*[@data-vipshop-panel="xsolla"]')->length===0,'Xsolla inspection is outside the shared configuration form.');
    workspaceCheck($dom->query('//*[@id="vipshop-panel-xsolla"]//form[@id="xsolla-settings"]')->length===1&&$dom->query('//*[@id="vipshop-settings"]//*[@id="xsolla-settings"]')->length===0,'Xsolla has an independent settings form outside other payment settings.');
    workspaceCheck($dom->query('//*[@id="xsolla-settings"]//input[@name="csrf_token"]')->length===1&&$dom->query('//*[@id="xsolla-settings"]//input[@name="xsolla_revision" and string-length(@value)=64]')->length===1,'Xsolla settings have their own CSRF token and revision.');
    foreach(['SECRET-XSOLLA-API','SECRET-XSOLLA-HOOK'] as $secret)workspaceCheck(strpos($html,$secret)===false,'Saved Xsolla secret is never rendered.');
    foreach(['setting_xsolla_api_key','setting_xsolla_webhook_secret'] as $field)workspaceCheck($dom->query('//*[@id="xsolla-settings"]//input[@name="'.$field.'" and @type="password" and @value="" and @autocomplete="new-password"]')->length===1,'Xsolla secret replacement input is empty and protected: '.$field);
    workspaceCheck($dom->query('//*[@id="xsolla-settings"]//input[@name="setting_xsolla_sandbox" and @value="0" and not(@disabled)]')->length===1,'Production is selectable through the owner form.');
    workspaceCheck(strpos($dom->document->textContent,'Mobile-game support does not establish approval for PC emulator')!==false,'Project eligibility copy distinguishes mobile games from PC emulators.');
    workspaceCheck($dom->query('//*[@id="xsolla-settings"]//*[@name="sandbox_verified" or @name="security_review_passed" or @name="production_enabled"]')->length===0,'Host-only production approvals cannot be edited from the form.');
    workspaceCheck($dom->query('//*[@id="xsolla-settings"]//select[@name="xsolla_rows[0][code]"]')->length===1&&$dom->query('//*[@id="xsolla-settings"]//select[@name="xsolla_rows[0][variant]"]')->length===1&&$dom->query('//*[@id="xsolla-settings"]//button[@data-xsolla-add and @type="button"]')->length===1,'Xsolla package mappings start with product and variant selections and an add control.');
    workspaceCheck($dom->query('//*[@id="xsolla-settings"]//*[@name="vipshop_resend" or @name="vipshop_refund" or @name="submit_changes"]')->length===0,'Xsolla configuration cannot submit generic order or provider actions.');
    workspaceCheck($dom->query('//*[@id="xsolla-settings"]//input[@name="setting_xsolla_webhook_model" and @type="radio"]')->length===2&&$dom->query('//*[@id="xsolla-settings"]//input[@name="setting_xsolla_webhook_model" and @value="combined" and @checked]')->length===1,'Webhook comparison cards retain one authoritative combined/separate choice.');
    workspaceCheck($dom->query('//*[@data-xsolla-model="combined"]//code[normalize-space(.)="order_paid"]')->length>=1&&$dom->query('//*[@data-xsolla-model="separate"]//code[normalize-space(.)="payment"]')->length>=1,'Both model descriptions explain the actual events used for payment verification.');
    workspaceCheck(strpos($html,'waits for both valid payment and item evidence')!==false&&strpos($html,'Either notification alone keeps delivery pending')!==false,'Separate model guidance explains the website\'s two-event delivery requirement.');
    workspaceCheck($dom->query('//*[@id="xsolla-settings"]//section[@aria-labelledby]')->length===5,'Xsolla settings are organized into five labeled setup sections.');
    workspaceCheck($dom->query('//*[@id="xsolla-settings"]//a[@href="https://developers.xsolla.com/webhooks" and @rel="noopener noreferrer"]')->length===1,'Webhook setup includes a safe direct link to the official documentation.');
    $separateFormPost=workspaceFormPost($dom,'xsolla-settings');
    workspaceCheck($separateFormPost['setting_xsolla_webhook_model']==='combined','Comparison cards submit the saved combined model through the actual form.');
    workspaceCheck(strpos($html,'Xsolla records are unavailable.')!==false&&strpos($html,'RAW-SQL-ERROR-XsollaFixture')===false,'Missing Xsolla schema renders a safe status without driver diagnostics.');
    workspaceCheck(($GLOBALS['xsollaReads']??0)>0&&($GLOBALS['fixtureWrites']??0)===0,'Xsolla inspection attempts only synthetic reads and performs no database writes.');
    $xsollaRow=$dom->query('//*[@data-vipshop-panel="orders"]//tr[td[7][normalize-space(.)="xsolla"]]');
    workspaceCheck($xsollaRow->length===1,'Xsolla purchases remain visible in the existing orders table.');
    workspaceCheck($dom->query('.//form',$xsollaRow->item(0))->length===0&&$dom->query('.//a[contains(@href,"vipshop_tab=xsolla") and contains(@href,"#xsolla-order-")]',$xsollaRow->item(0))->length===1,'Xsolla order actions only link to inspection and cannot resend or reverse goods.');
    foreach($dom->query('//*[@data-vipshop-panel="orders"]//form') as $form){
        foreach(['csrf_token','order_token','order_updated_at','resend_nonce','vipshop_tab'] as $field)workspaceCheck($dom->query('.//input[@name="'.$field.'"]',$form)->length===1,'Order action retains '.$field);
        workspaceCheck($form->hasAttribute('data-confirm'),'Order actions retain their confirmation.');
    }
    // Submit the actual rendered form, including controls in hidden tabs.
    $_POST=workspaceFormPost($dom,'vipshop-settings');$_POST['setting_title']='Updated fixture';$_SERVER['REQUEST_METHOD']='POST';
    foreach(['paymentwall_return_url','paymentwall_cancel_url','paymentwall_webhook_url','tebex_return_url','tebex_cancel_url','tebex_webhook_url','mercadopago_return_url','mercadopago_pending_url','mercadopago_cancel_url'] as $field) {
        workspaceCheck(array_key_exists('setting_'.$field,$_POST),'Actual form exposes configurable '.$field);
        $_POST['setting_'.$field]='https://fixture.invalid/'.$field;
    }
    vipshopSaveChanges();$saved=loadConfig('vipshop');
    foreach(['paymentwall_return_url','paymentwall_cancel_url','paymentwall_webhook_url','tebex_return_url','tebex_cancel_url','tebex_webhook_url','mercadopago_return_url','mercadopago_pending_url','mercadopago_cancel_url'] as $field)workspaceCheck($saved[$field]==='https://fixture.invalid/'.$field,'Actual form saves '.$field);
    $savedUrlBytes=file_get_contents($fixture.'/vipshop.json');$_POST['setting_paymentwall_return_url']='javascript:alert(1)';
    try{vipshopSaveChanges();throw new RuntimeException('Unsafe return URL was accepted.');}catch(DomainException $error){workspaceCheck(strpos($error->getMessage(),'Payment callback URL')!==false,'Unsafe configured return URL is rejected.');}
    workspaceCheck(file_get_contents($fixture.'/vipshop.json')===$savedUrlBytes,'Rejected URL does not change saved settings.');
    $_POST['setting_paymentwall_return_url']='https://fixture.invalid/paymentwall_return_url';
    workspaceCheck($saved['shop_title']==='Updated fixture','Actual rendered configuration can save edits.');
    $stripeBefore=file_get_contents($fixture.'/vipshop.json');
    $_POST['setting_gw_stripe']='1';$_POST['setting_stripe_test_mode']='1';
    $_POST['setting_stripe_secret_key']='sk_live_fixture';$_POST['setting_stripe_webhook_secret']='whsec_fixture';
    try{vipshopSaveChanges();throw new RuntimeException('Wrong Stripe environment accepted.');}catch(DomainException $error){workspaceCheck(strpos($error->getMessage(),'matching test/live')!==false,'Admin rejects a Stripe key from the wrong environment.');}
    workspaceCheck(file_get_contents($fixture.'/vipshop.json')===$stripeBefore,'Invalid Stripe credentials cannot change configuration.');
    $_POST['setting_stripe_secret_key']='sk_test_fixture';vipshopSaveChanges();$stripeSaved=loadConfig('vipshop');
    workspaceCheck($stripeSaved['gateways']['stripe']&&$stripeSaved['stripe_test_mode']&&$stripeSaved['stripe_secret_key']==='sk_test_fixture','Rendered shared settings save Stripe configuration.');
    $_POST['setting_stripe_secret_key']='';$_POST['setting_stripe_webhook_secret']='';vipshopSaveChanges();
    workspaceCheck(loadConfig('vipshop')['stripe_webhook_secret']==='whsec_fixture','Blank Stripe secret fields retain configured credentials.');
    $stripeCfg=$cfg;$cfg=loadConfig('vipshop');ob_start();require $root.'/admincp/inc/vipshop-workspace.php';$stripeHtml=ob_get_clean();$cfg=$stripeCfg;
    workspaceCheck(strpos($stripeHtml,'sk_test_fixture')===false&&strpos($stripeHtml,'whsec_fixture')===false,'Saved Stripe credentials never appear in rendered AdminCP.');
    $_POST['setting_gw_stripe']='0';$_POST['setting_stripe_secret_key_clear']='1';$_POST['setting_stripe_webhook_secret_clear']='1';vipshopSaveChanges();
    workspaceCheck(loadConfig('vipshop')['stripe_secret_key']===''&&loadConfig('vipshop')['stripe_webhook_secret']==='','Disabled Stripe credentials can be explicitly cleared.');
    unset($_POST['setting_stripe_secret_key_clear'],$_POST['setting_stripe_webhook_secret_clear']);
    $expectedGateways=$config['gateways'];$expectedGateways['stripe']=false;
    workspaceCheck($saved['gateways']===$expectedGateways,'Saving another section retains providers and defaults Stripe to disabled.');
    foreach(['paypal_client_secret','mercadopago_access_token','tebex_private_key','tebex_webhook_secret','tebex_packages','paymentwall_secret_key','paymentwall_project_key','paymentwall_widget','paymentwall_test_mode'] as $key)workspaceCheck($saved[$key]===$config[$key],'Saving another section retains '.$key);
    workspaceCheck(count($saved['vips'])===3&&count($saved['coins'])===1,'Saving retains all products across hidden tabs.');
    $before=file_get_contents($fixture.'/vipshop.json');$_POST['setting_paymentwall_secret_key_clear']='1';
    try{vipshopSaveChanges();throw new RuntimeException('Missing Paymentwall credential rejection.');}catch(DomainException $error){workspaceCheck(strpos($error->getMessage(),'To enable Paymentwall')!==false,'Enabled Paymentwall rejects cleared credentials.');}
    workspaceCheck(file_get_contents($fixture.'/vipshop.json')===$before,'Invalid Paymentwall credentials leave saved configuration unchanged.');
    $_POST['setting_gw_paymentwall']='0';vipshopSaveChanges();$cleared=loadConfig('vipshop');
    workspaceCheck(!$cleared['gateways']['paymentwall']&&$cleared['paymentwall_secret_key']==='','Disabled provider allows deliberately clearing its saved secret.');
    // Catalog changes use only this temporary configuration and fake read services.
    $catalogFixture=$config;
    $catalogFixture['coins'][]=['code'=>'unused','active'=>false,'name'=>'','credit_type'=>'credit:99','amount'=>'','price'=>'invalid','description'=>''];
    $catalogFixture['tebex_public_token']='';
    $catalogFixture['tebex_packages']['coins']=['20'=>'456']; // stale quantity while provider is disabled
    file_put_contents($fixture.'/vipshop.json',json_encode($catalogFixture));$cfg=$catalogFixture;$_POST=[];
    ob_start();require $root.'/admincp/inc/vipshop-workspace.php';$catalogHtml=ob_get_clean();$catalogDom=workspaceDom($catalogHtml);
    workspaceCheck($catalogDom->query('//button[@data-shop-product-add and @type="button"]')->length===2,'VIP and currency catalogs have independent add buttons.');
    workspaceCheck($catalogDom->query('//*[@data-shop-product and not(ancestor::template)]//input[@data-shop-remove and @type="checkbox"]')->length===7,'Existing and blank products have reversible remove controls.');
    workspaceCheck($catalogDom->query('//*[@name="coin_rows[1][credit_type]"]/option[@value="credit:99" and @selected]')->length===1,'A missing inactive currency remains visible and selected.');
    $catalogPost=workspaceFormPost($catalogDom,'vipshop-settings');$_POST=$catalogPost;vipshopSaveChanges();
    $draftSaved=loadConfig('vipshop');
    workspaceCheck($draftSaved['coins'][1]['credit_type']==='credit:99'&&$draftSaved['coins'][1]['price']==='invalid'&&!$draftSaved['coins'][1]['active'],'Inactive incomplete products no longer block a configuration save.');
    workspaceCheck($draftSaved['tebex_private_key']===$config['tebex_private_key']&&$draftSaved['tebex_packages']['coins'][20]==='456','Disabled Tebex retains its secret and stale quantity without requiring an API token.');
    $rejectCatalog=static function(array $post,string $label)use($fixture){
        $before=file_get_contents($fixture.'/vipshop.json');$_POST=$post;
        try{vipshopSaveChanges();throw new RuntimeException('Expected catalog rejection: '.$label);}
        catch(DomainException $error){workspaceCheck(file_get_contents($fixture.'/vipshop.json')===$before,$label);}
    };
    $bad=$catalogPost;$bad['coin_rows'][1]['active']='1';$rejectCatalog($bad,'Enabling an incomplete product fails without writing configuration.');
    $bad=$catalogPost;unset($bad['coin_rows'][0]);$rejectCatalog($bad,'A missing existing row cannot silently remove a product.');
    $bad=$catalogPost;unset($bad['vipshop_form_complete']);$rejectCatalog($bad,'Truncated forms cannot disable payment methods or remove products.');
    $bad=$catalogPost;$bad['coin_rows'][0]['code']='renamed';$rejectCatalog($bad,'Existing product codes remain immutable.');
    $bad=$catalogPost;$bad['vip_rows'][1]['level']='1';$rejectCatalog($bad,'Two active VIP products cannot target the same game level.');
    $bad=$catalogPost;$bad['products_json']='{"vips":false,"coins":[]}';$rejectCatalog($bad,'Malformed JSON product payloads fail before saving.');
    $bad=$catalogPost;$bad['coin_rows'][2]=['code'=>'coins','name'=>'Duplicate','credit_type'=>'credit:1','amount'=>'10','price'=>'1','active'=>'1'];$rejectCatalog($bad,'New products cannot reuse existing product codes.');
    $_POST=$catalogPost;
    $_POST['coin_rows'][1]=['original_code'=>'unused','remove'=>'1'];
    $_POST['vip_rows'][2]=['original_code'=>'gold','remove'=>'1'];
    $_POST['coin_rows'][2]=['original_code'=>'','code'=>'new_coins','name'=>'New coins','credit_type'=>'credit:1','amount'=>'50','price'=>'1.25','active'=>'1'];
    $_POST['coin_rows'][17]=['original_code'=>'','code'=>'extra_coins','name'=>'Extra coins','credit_type'=>'credit:1','amount'=>'200','price'=>'3','active'=>'1'];
    vipshopSaveChanges();$changedCatalog=loadConfig('vipshop');
    workspaceCheck(array_column($changedCatalog['coins'],'code')===['coins','new_coins','extra_coins'],'A save can remove an invalid pack and add multiple currency products with sparse row indexes.');
    workspaceCheck(array_column($changedCatalog['vips'],'code')===['bronze','silver']&&!isset($changedCatalog['tebex_packages']['gold']),'Removing a VIP product removes its future Tebex mappings.');
    workspaceCheck($changedCatalog['coins'][1]['amount']===50&&$changedCatalog['coins'][1]['credit_type']==='credit:1'&&$changedCatalog['coins'][1]['price']===1.25,'New active products retain validated currency, amount and price.');
    $cfg=$changedCatalog;$_POST=[];ob_start();require $root.'/admincp/inc/vipshop-workspace.php';$changedDom=workspaceDom(ob_get_clean());
    $jsonPost=workspaceFormPost($changedDom,'vipshop-settings');
    $jsonPost['vip_rows'][2]=['original_code'=>'','code'=>'vip_returned','name'=>'Returned tier','level'=>'3','days'=>'30','price'=>'4','active'=>'1','perks'=>'New benefit'];
    $jsonPost['products_json']=json_encode(['vips'=>array_values($jsonPost['vip_rows']),'coins'=>array_values($jsonPost['coin_rows'])]);
    unset($jsonPost['vip_rows'],$jsonPost['coin_rows']);$_POST=$jsonPost;vipshopSaveChanges();$jsonSaved=loadConfig('vipshop');
    workspaceCheck(count($jsonSaved['vips'])===3&&$jsonSaved['vips'][2]['code']==='vip_returned'&&$jsonSaved['vips'][2]['level']===3,'Serialized catalogs support adding a VIP tier after removal.');
    workspaceCheck($jsonSaved['vips'][2]['perks']===['New benefit'],'New VIP perks are saved through the shared presentation format.');
    $defaultFixture=$config;unset($defaultFixture['gateways']);$cfg=$defaultFixture;$_POST=[];
    ob_start();require $root.'/admincp/inc/vipshop-workspace.php';$defaultDom=workspaceDom(ob_get_clean());
    foreach(['paypal','mercadopago','tebex','paymentwall','stripe','test'] as $method)workspaceCheck($defaultDom->query('//*[@id="vipshop-settings"]//input[@name="setting_gw_'.$method.'" and @value="0" and @checked]')->length===1,'An absent '.$method.' toggle defaults to disabled.');
    workspaceCheck((new VIPShop(null,$defaultFixture))->availableGateways()===[],'Stored credentials alone do not enable a payment method.');
    $cleanDefault=json_decode(file_get_contents($root.'/dev/defaults/vipshop.json'),true,512,JSON_THROW_ON_ERROR);
    workspaceCheck(count($cleanDefault['gateways'])===6&&!array_filter($cleanDefault['gateways']),'Every packaged payment method defaults to disabled.');
    workspaceCheck(!array_filter(array_column($cleanDefault['coins'],'active')),'Packaged currency samples remain inactive until configured.');
    workspaceCheck(($GLOBALS['fixtureWrites']??0)===0&&($GLOBALS['manualOrderActions']??0)===0,'Catalog editing performs no database writes, deliveries or reversals.');
    $maximumCatalog=['vips'=>[],'coins'=>[]];$maximumRows=['vips'=>[[]],'coins'=>[]];
    for($productIndex=0;$productIndex<200;++$productIndex){
        $pack=['code'=>'draft_'.$productIndex,'name'=>'','active'=>false,'credit_type'=>'credit:99','amount'=>'','price'=>'','description'=>''];
        $maximumCatalog['coins'][]=$pack;$maximumRows['coins'][]=array_replace($pack,['original_code'=>$pack['code'],'active'=>'0']);
    }
    $maximumRows['coins'][]=[];
    $maximumPost=['vipshop_form_complete'=>'1','products_json'=>json_encode($maximumRows)];
    $maximumValidated=vipshopValidateProducts($maximumCatalog,$maximumPost,new VIPShop(null,$maximumCatalog));
    workspaceCheck(count($maximumValidated['coins'])===200,'A full 200-product catalog saves despite two unused optional blank rows.');
    $maximumRows['coins'][200]=['code'=>'too_many','active'=>'0'];$maximumPost['products_json']=json_encode($maximumRows);
    try{vipshopValidateProducts($maximumCatalog,$maximumPost,new VIPShop(null,$maximumCatalog));throw new RuntimeException('Missing catalog limit rejection.');}
    catch(DomainException $error){workspaceCheck(strpos($error->getMessage(),'200 products')!==false,'Adding a 201st saved product is rejected.');}
    $maximumRows['coins'][0]=['original_code'=>'draft_0','remove'=>'1'];$maximumPost['products_json']=json_encode($maximumRows);
    $maximumValidated=vipshopValidateProducts($maximumCatalog,$maximumPost,new VIPShop(null,$maximumCatalog));
    workspaceCheck(count($maximumValidated['coins'])===200&&$maximumValidated['coins'][199]['code']==='too_many','A full catalog can replace a removed product without exceeding its saved limit.');
    file_put_contents($fixture.'/vipshop.json',json_encode($cleared));$cfg=$cleared;
    backend()->config()->forget('vipshop');$GLOBALS['useCachedConfig']=true;
    $cachedBefore=loadConfig('vipshop');$_POST=workspaceFormPost($dom,'vipshop-settings');
    $_POST['setting_title']='Saved title without refresh';$_POST['vip_rows'][0]['name']='Updated Bronze';
    $_POST['setting_gw_paymentwall']='0';
    vipshopSaveChanges();$cfg=loadConfig('vipshop');
    workspaceCheck($cachedBefore['shop_title']!==$cfg['shop_title']&&$cfg['shop_title']==='Saved title without refresh','Saving updates the real configuration repository in the same request.');
    ob_start();require $root.'/admincp/inc/vipshop-workspace.php';$refreshedDom=workspaceDom(ob_get_clean());
    workspaceCheck($refreshedDom->query('//input[@name="setting_title" and @value="Saved title without refresh"]')->length===1&&$refreshedDom->query('//input[@name="vip_rows[0][name]" and @value="Updated Bronze"]')->length===1,'The panel immediately renders the saved title and product fields without a manual refresh.');
    $GLOBALS['useCachedConfig']=false;
    $otherProvidersBefore=file_get_contents($fixture.'/vipshop.json');
    $_POST=workspaceFormPost($dom,'xsolla-settings');$_POST['setting_xsolla_project_id']='123';$_POST['setting_xsolla_return_url']='https://fixture.invalid/return';
    $_POST['xsolla_rows'][0]=['code'=>'gold','variant'=>'30','sku'=>'vip_gold_30','amount'=>'4.00','currency'=>'USD'];
    $xsollaBefore=file_get_contents($xsollaFixture);$GLOBALS['validCsrf']=false;
    try{vipshopSaveXsollaChanges();throw new RuntimeException('Missing Xsolla CSRF rejection.');}catch(Exception $error){workspaceCheck(strpos($error->getMessage(),'Invalid request token.')===0,'Xsolla settings reject invalid CSRF.');}
    workspaceCheck(file_get_contents($xsollaFixture)===$xsollaBefore,'Failed CSRF leaves private Xsolla settings unchanged.');
    $GLOBALS['validCsrf']=true;$_SESSION['username']='FixtureStaff';
    try{vipshopSaveXsollaChanges();throw new RuntimeException('Missing owner authorization rejection.');}catch(DomainException $error){workspaceCheck(strpos($error->getMessage(),'Only the website owner')===0,'Xsolla settings reject non-owner administrators.');}
    workspaceCheck(file_get_contents($xsollaFixture)===$xsollaBefore,'Failed owner authorization leaves private Xsolla settings unchanged.');
    $_SESSION['username']='FixtureOwner';vipshopSaveXsollaChanges();$xsollaSaved=json_decode(file_get_contents($xsollaFixture),true,512,JSON_THROW_ON_ERROR);
    workspaceCheck($xsollaSaved['project_id']===123&&$xsollaSaved['packages']['gold:30']['sku']==='vip_gold_30','The rendered Xsolla form saves project and package edits.');
    workspaceCheck($xsollaSaved['api_key']==='SECRET-XSOLLA-API'&&$xsollaSaved['webhook_secret']==='SECRET-XSOLLA-HOOK','Blank Xsolla credential fields preserve private credentials.');
    workspaceCheck(file_get_contents($fixture.'/vipshop.json')===$otherProvidersBefore,'Saving Xsolla settings leaves every other provider unchanged.');
    workspaceCheck(!$xsollaSaved['enabled']&&$xsollaSaved['sandbox']&&!$xsollaSaved['production_enabled']&&!$xsollaSaved['sandbox_verified']&&!$xsollaSaved['security_review_passed'],'Form edits retain disabled sandbox and locked production approvals.');
    $_POST['xsolla_revision']=\WebEngine\Backend\Payments\Xsolla\AdminSettings::view($privateFixture)['revision'];$_POST['setting_xsolla_sandbox']='0';vipshopSaveXsollaChanges();
    $productionSaved=json_decode(file_get_contents($xsollaFixture),true,512,JSON_THROW_ON_ERROR);
    workspaceCheck(!$productionSaved['sandbox']&&$productionSaved['production_owner_approved']&&!$productionSaved['sandbox_verified']&&!$productionSaved['security_review_passed'],'The owner can save Production without fabricating verification results.');
    ob_start();require $root.'/admincp/inc/vipshop.xsolla.php';$productionSettings=workspaceDom(ob_get_clean());
    workspaceCheck($productionSettings->query('//input[@name="setting_xsolla_sandbox" and @value="0" and @checked and not(@disabled)]')->length===1,'Saved Production reopens selected and enabled.');
    workspaceCheck(file_get_contents($fixture.'/vipshop.json')===$otherProvidersBefore,'Production selection preserves other provider settings.');
    $_POST['xsolla_revision']=\WebEngine\Backend\Payments\Xsolla\AdminSettings::view($privateFixture)['revision'];$_POST['setting_xsolla_sandbox']='1';vipshopSaveXsollaChanges();
    $_POST['xsolla_revision']=\WebEngine\Backend\Payments\Xsolla\AdminSettings::view($privateFixture)['revision'];$_POST['setting_xsolla_webhook_model']='separate';vipshopSaveXsollaChanges();
    ob_start();require $root.'/admincp/inc/vipshop.xsolla.php';$separateSettings=workspaceDom(ob_get_clean());
    workspaceCheck($separateSettings->query('//input[@name="setting_xsolla_webhook_model" and @value="separate" and @checked]')->length===1&&$separateSettings->query('//input[@name="setting_xsolla_webhook_model" and @value="combined" and @checked]')->length===0,'Saved separate model reopens with the correct comparison card selected.');
    $_POST=[];$_GET['vipshop_tab']='orders';ob_start();require $root.'/admincp/inc/vipshop-workspace.php';$orders=workspaceDom(ob_get_clean());
    workspaceCheck($orders->query('//*[@id="vipshop-settings" and @hidden]')->length===1&&$orders->query('//*[@id="vipshop-panel-orders" and not(@hidden)]')->length===1,'Orders route hides settings and shows orders.');
    $categoryFixture=(new WorkspaceOrders())->getAllOrders();
    foreach(['pending','processing','refunded','refund_review','failed','error','sandbox_paid'] as $index=>$status){
        $categoryFixture[]=array_replace($categoryFixture[0],['order_id'=>100+$index,'status'=>$status,'order_token'=>str_repeat(dechex($index+1),64),'gateway'=>$status==='sandbox_paid'?'xsolla':'paypal','delivered'=>in_array($status,['refund_review','sandbox_paid'],true)?1:0,'paid_at'=>null]);
    }
    $GLOBALS['fixtureOrderRows']=$categoryFixture;
    $expectedCategories=['all'=>[12,13,100,101,102,103,104,105,106],'paid'=>[12,13,106],'pending'=>[100,101],'refunded'=>[102,103]];
    foreach($expectedCategories as $filterCategory=>$expectedIds){
        $_GET['order_category']=$filterCategory;
        ob_start();require $root.'/admincp/inc/vipshop-workspace.php';$categoryDom=workspaceDom(ob_get_clean());
        $actualIds=[];foreach($categoryDom->query('//*[@id="zero_config"]/tbody/tr[not(@hidden)]/td[1]') as $idCell)$actualIds[]=(int)$idCell->textContent;
        workspaceCheck($categoryDom->query('//*[@id="zero_config"]/tbody/tr')->length===9,'Every category retains all loaded orders for instant switching without a request.');
        workspaceCheck($actualIds===$expectedIds,'Category '.$filterCategory.' contains exactly the matching orders, with newest-order sequence preserved.');
        workspaceCheck($categoryDom->query('//*[@aria-label="Order categories"]/a[@aria-current="page" and contains(@href,"order_category='.$filterCategory.'")]')->length===1,'Selected '.$filterCategory.' category is accessible and has a reloadable route.');
        foreach($expectedCategories as $countCategory=>$ids)workspaceCheck((int)$categoryDom->query('//*[@aria-label="Order categories"]/a[contains(@href,"order_category='.$countCategory.'")]/strong')->item(0)->textContent===count($ids),'Counts for '.$countCategory.' retain the complete latest-order totals when filtering '.$filterCategory.'.');
        foreach($categoryDom->query('//*[@id="zero_config"]//form') as $actionForm)workspaceCheck($categoryDom->query('.//input[@name="order_category" and @value="'.$filterCategory.'"]',$actionForm)->length===1,'Payment actions retain the selected '.$filterCategory.' category.');
        if($filterCategory==='refunded')workspaceCheck($categoryDom->query('//*[contains(@class,"vipshop-order-status--refund_review") and normalize-space(.)="Refund review"]')->length===1,'Retained-reward refund review stays visibly distinct from a completed refund.');
        if($filterCategory==='paid')workspaceCheck($categoryDom->query('//*[contains(@class,"vipshop-order-status--sandbox_paid") and normalize-space(.)="Sandbox rewarded"]')->length===1,'Rewarded sandbox payment remains visibly distinct from live payment.');
    }
    $_GET['order_category']=['bad'];ob_start();require $root.'/admincp/inc/vipshop-workspace.php';$invalidCategory=workspaceDom(ob_get_clean());
    workspaceCheck($invalidCategory->query('//*[@aria-label="Order categories"]/a[@aria-current="page" and contains(@href,"order_category=all")]')->length===1&&$invalidCategory->query('//*[@id="zero_config"]/tbody/tr')->length===9,'Malformed categories safely fall back to All without hiding orders.');
    $_GET['order_category']='paid';$_POST['order_category']='pending';ob_start();require $root.'/admincp/inc/vipshop-workspace.php';$postCategory=workspaceDom(ob_get_clean());
    workspaceCheck($postCategory->query('//*[@aria-label="Order categories"]/a[@aria-current="page" and contains(@href,"order_category=pending")]')->length===1,'An action POST retains its category ahead of the previous URL category.');
    $_POST=[];$GLOBALS['fixtureOrderRows']=[$categoryFixture[0]];$_GET['order_category']='refunded';ob_start();require $root.'/admincp/inc/vipshop-workspace.php';$emptyCategory=workspaceDom(ob_get_clean());
    workspaceCheck($emptyCategory->query('//*[@role="status" and contains(@class,"vipshop-orders-empty") and not(@hidden)]')->length===1&&$emptyCategory->query('//*[@data-order-table and @hidden]//*[@id="zero_config"]')->length===1,'An empty category shows its empty state and retains the hidden table for instant switching.');
    unset($GLOBALS['fixtureOrderRows'],$_GET['order_category']);
    $beforeInspector=file_get_contents($fixture.'/vipshop.json');
    $_GET['vipshop_tab']='xsolla';ob_start();require $root.'/admincp/inc/vipshop-workspace.php';$inspectorHtml=ob_get_clean();$inspector=workspaceDom($inspectorHtml);
    workspaceCheck($inspector->query('//*[@id="vipshop-settings" and @hidden]')->length===1&&$inspector->query('//*[@id="vipshop-panel-xsolla" and not(@hidden)]')->length===1&&$inspector->query('//*[@role="tabpanel" and not(@hidden)]')->length===1,'Xsolla route shows only the inspector and hides configuration.');
    workspaceCheck(file_get_contents($fixture.'/vipshop.json')===$beforeInspector&&($GLOBALS['fixtureWrites']??0)===0,'Reading the Xsolla inspector leaves provider settings and database data unchanged.');
    workspaceCheck(strpos($inspectorHtml,'Unavailable until Xsolla settings are complete and enabled')!==false&&strpos($inspectorHtml,'Xsolla records are unavailable.')!==false,'Disabled settings and missing schema are handled without blocking administration.');
    $_GET['vipshop_tab']=['unexpected'];ob_start();require $root.'/admincp/inc/vipshop-workspace.php';$fallback=workspaceDom(ob_get_clean());
    workspaceCheck($fallback->query('//*[@id="vipshop-panel-general" and not(@hidden)]')->length===1,'Malformed tab requests safely fall back to general.');
    $maximumConfig=$xsollaSaved;$maximumConfig['packages']=[];
    for($mapping=1;$mapping<=200;$mapping++)$maximumConfig['packages']['coins:'.$mapping]=['sku'=>'fixture_coins_'.$mapping,'amount'=>'1.00','currency'=>'USD'];
    file_put_contents($xsollaFixture,json_encode($maximumConfig));$_GET['vipshop_tab']='xsolla';ob_start();require $root.'/admincp/inc/vipshop-workspace.php';$maximumDom=workspaceDom(ob_get_clean());
    workspaceCheck($maximumDom->query('//*[@id="xsolla-settings"]//tr[@data-xsolla-row]')->length===200,'At the mapping limit, the form renders 200 rows without appending an invalid extra row.');
    workspaceCheck($maximumDom->query('//*[@id="xsolla-settings"]//input[@name="xsolla_rows_complete" and @value="1"]')->length===1&&strpos(file_get_contents($root.'/admincp/js/xsolla-settings.js'),'xsolla_mapping_json')!==false,'The largest Xsolla form uses a serialized payload and detects incomplete native submissions.');
    foreach(['--combined-resend','--combined-refund'] as $combinedMode){
        $pipes=[];$worker=proc_open([PHP_BINARY,__FILE__,$combinedMode],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
        if(!is_resource($worker))throw new RuntimeException('Cannot start combined POST fixture.');
        $workerOutput=stream_get_contents($pipes[1]);$workerError=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$workerExit=proc_close($worker);
        workspaceCheck($workerExit===0&&strpos($workerOutput,'PASS: 5 combined Xsolla')===0&&$workerError==='','Real controller combined POST isolation passes: '.$combinedMode.' '.$workerOutput.' '.$workerError);
    }
}finally{if($originalXsollaConfig===false)putenv('XSOLLA_CONFIG_FILE');else putenv('XSOLLA_CONFIG_FILE='.$originalXsollaConfig);foreach(scandir($fixture)?:[] as $fixtureFile)if($fixtureFile!=='.'&&$fixtureFile!=='..'&&is_file($fixture.'/'.$fixtureFile))unlink($fixture.'/'.$fixtureFile);rmdir($fixture);foreach(scandir($privateDirectory)?:[] as $privateFile)if($privateFile!=='.'&&$privateFile!=='..'&&is_file($privateDirectory.'/'.$privateFile))unlink($privateDirectory.'/'.$privateFile);rmdir($privateDirectory);rmdir($privateFixture.'/includes/config');rmdir($privateFixture.'/includes');rmdir($privateFixture);}
if(($argv[1]??'')==='--render')echo $html;
else echo "PASS: $checks VIP Store tab, form preservation and protected order checks. Synthetic fixtures only.\n";
