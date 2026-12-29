<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__,2).'/includes/classes/class.vipshop.php';
define('access','fixture');define('__BASE_URL__','https://fixture.invalid/');
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture-only">';}
function check_value($value){return $value!==null&&$value!=='';}
function backend(){return new class{public function config(){return new class{public function legacy(){return ['SQL_DB_NAME'=>'Fixture'];}};}};}
class CommerceFixtureDatabase{
    public function fetchAllOrFail($sql,$params=[]){
        if(strpos($sql,'ZendaWeb_CREDITS_CONFIG')===false)throw new LogicException('Only synthetic currency catalog reads are permitted.');
        $rows=[];
        foreach([1=>['WCoinC','WCoinC'],2=>['HuntPoints','GoblinPoint'],3=>['Vote Points','VotePoints']] as $id=>$currency)$rows[]=['config_id'=>$id,'config_title'=>$currency[0],'config_database'=>'MuOnline','config_table'=>'CashShopData','config_credits_col'=>$currency[1],'config_user_col'=>'AccountID','config_user_col_id'=>'username','config_checkonline'=>1];
        return $rows;
    }
}
$checks=0;
$commerceFixtureTheme=in_array('--globalmu',$argv,true)?'GlobalMu':'default';
function commerceCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException($message);++$checks;}
function renderCommerce(string $mode,string $language='en',bool $gatewaysEnabled=true):string{
    global $commerceFixtureTheme;
    $_SESSION=['language_display'=>$language];
    $vipShop=new VIPShop(new CommerceFixtureDatabase(),['currency'=>'USD','vip_discounts'=>[['days_from'=>90,'discount'=>3],['days_from'=>30,'discount'=>10]],'coins_discounts'=>[['multiplier_from'=>5,'discount'=>15]]]);
    // Play the module: templates receive formatted values, never a service.
    $commercePrice=static function($price,$currency=null)use($vipShop){return $vipShop->formatPrice($price,$currency);};
    $commerceCurrencyTitle=static function($reference)use($vipShop){return $vipShop->currencyTitle($reference);};
    $commerceVipDiscount=static function($days)use($vipShop){return $vipShop->vipDiscountPercent($days);};
    $commerceCoinsDiscount=static function($multiplier)use($vipShop){return $vipShop->coinsDiscountPercent($multiplier);};
    $shopSymbol=$vipShop->currencySymbol();$shopCurrency=$vipShop->shopCurrency();
    require dirname(__DIR__,2).'/templates/'.$commerceFixtureTheme.'/inc/commerce/helpers.php';
    $shopMode=$mode==='checkout'?'store':$mode;$shopTitle=$mode==='vote'?'Community Rewards':'VIP Store';
    $myVipStatus=['active'=>true,'level'=>2,'expire'=>1792000000];$myCurrencyLabels=$vipShop->accountCurrencyLabels();$myBalances=['credit:1'=>1000,'credit:2'=>30,'credit:3'=>200];
    $durationsList=[7,30,90];$defaultDays=30;$maxMult=100;
    $vips=[['code'=>'bronze','name'=>'VIP Bronze','level'=>1,'locked'=>true,'days'=>30,'price'=>2,'base_days'=>30,'base_cost'=>100,'perks'=>['DailyVIP','+30% EXP']],['code'=>'silver','name'=>'VIP Silver','level'=>2,'locked'=>false,'days'=>30,'price'=>4,'base_days'=>30,'base_cost'=>201,'perks'=>['BattlePass','ArenaVIP & BossVIP']],['code'=>'gold','name'=>'VIP Gold','level'=>3,'locked'=>false,'days'=>30,'price'=>6,'base_days'=>30,'base_cost'=>300,'description'=>'Keep <script>alert(1)</script> as text.','perks'=>['DailyVIP','BattlePass','+50% EXP','+30% DROP','Access to maps ArenaVIP & BossVIP','Literal <script>perk()</script> & <img src=x onerror=alert(1)>']]];
    $coins=[['code'=>'coin:pack','name'=>'WCoinC x1,000','amount'=>1000,'credit_type'=>'credit:1','currency_title'=>'WCoinC','price'=>1,'cost'=>5,'description'=>'Coins for your adventures.']];
    $catalogGroups=['vip'=>$vips,'coins'=>$coins];
    $gateways=$gatewaysEnabled?['paypal'=>'PayPal','mercadopago'=>'MercadoPago','tebex'=>'Tebex','test'=>'Test (admin)']:[];
    $orders=[['product_name'=>'VIP Gold','price'=>6,'currency'=>'USD','gateway'=>'paypal','status'=>'paid','delivered'=>1,'created_at'=>'2026-09-30 06:10','order_token'=>str_repeat('a',64)],['product_name'=>'WCoinC','price'=>1,'currency'=>'USD','gateway'=>'tebex','status'=>'pending','delivered'=>0,'created_at'=>'2026-10-01','order_token'=>str_repeat('b',64)]];
    $pointsBalance=200;$pointsName='Vote Points';
    // This storefront fixture represents a site where optional Discord linking has not been configured.
    $discordView=['enabled'=>false,'configured'=>false,'linked'=>false,'reward_points'=>50];
    $voteSites=[['id'=>0,'title'=>'Top 100','points'=>10,'cooldown_hours'=>12,'cooldown_left'=>0],['id'=>1,'title'=>'MU Ranking','points'=>20,'cooldown_hours'=>24,'cooldown_left'=>3599]];
    $votesLog=[['vote_site'=>0,'site_title'=>'Top 100','points'=>10,'created_at'=>'2026-09-30']];$pointsReference='credit:3';$redemptions=[['reward_name'=>'VIP Silver','points_spent'=>100,'created_at'=>'2026-09-30']];
    $voteShop=new class{public function findVoteSite($id){return ['title'=>'Top 100'];}public function pointsReference(){return 'credit:3';}};
    $shopClient=$mode==='vote'?['mode'=>'vote','balance'=>$pointsBalance,'pointsName'=>$pointsName,'copy'=>$commerceCopy]:['mode'=>'store','currency'=>'USD','symbol'=>'$','discounts'=>['vip'=>$vipShop->discountSteps('vip'),'coins'=>$vipShop->discountSteps('coins')],'copy'=>$commerceCopy];
    $order=$orders[1];$order['username']='Fixture';$order['product_type']='coins';$order['credits_type']='credit:1';$order['credits_amount']=1000;$discountShown=0;
    ob_start();require dirname(__DIR__,2).'/templates/'.$commerceFixtureTheme.'/inc/commerce/'.$mode.'.php';return ob_get_clean();
}
function commerceDom(string $html):DOMXPath{$doc=new DOMDocument();libxml_use_internal_errors(true);$doc->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>');libxml_clear_errors();return new DOMXPath($doc);}
$fixtures=[];
foreach(['store','vote','checkout'] as $mode){
    $html=renderCommerce($mode);$fixtures[$mode]=$html;$xpath=commerceDom($html);
    commerceCheck(!preg_match('/<style\b|\bstyle\s*=/i',$html),'Storefront CSS belongs to the template');
    commerceCheck($xpath->query('//script')->length===0,'Product descriptions cannot inject scripts');
    if($mode==='checkout'){
        commerceCheck($xpath->query('//a[contains(@href,"api/payments/tebex.php?token=")]')->length===1,'Saved checkout continues through the original Tebex route');
        commerceCheck($xpath->query('//a[contains(@href,"?switch=")]')->length===0,'Immutable Tebex orders never offer gateway switching');
        continue;
    }
    commerceCheck(strpos($html,'Ruud')===false&&strpos($html,'WCoinP')===false&&strpos($html,'HuntPoints')!==false,'Wallet hides Ruud and uses the HuntPoints name');
    commerceCheck($xpath->query('//input[@name="product" and @value="bronze" and @disabled]')->length===1,'Downgrade restriction remains disabled');
    commerceCheck($xpath->query('//input[@name="product" and @checked and @value="silver"]')->length===1,'First selectable product is selected');
    commerceCheck($xpath->query('//select[@data-commerce-variant]')->length===3,'Every selectable package has an associated variant control');
    commerceCheck($xpath->query('//ul[contains(concat(" ",normalize-space(@class)," ")," commerce-perks ")]')->length===3,'Each VIP package displays its own perks list, including a locked package');
    commerceCheck($xpath->query('//li[contains(concat(" ",normalize-space(@class)," ")," commerce-perk ")]/span[contains(concat(" ",normalize-space(@class)," ")," commerce-perk-text ")]')->length===10,'Perks appear as separate readable rows');
    commerceCheck($xpath->query('//img')->length===0,'Perk descriptions cannot inject image event handlers');
    commerceCheck(strpos($html,'Literal &lt;script&gt;perk()&lt;/script&gt; &amp; &lt;img')!==false,'Perks are escaped as literal text');
    foreach($xpath->query('//form') as $form)commerceCheck($xpath->query('.//input[@name="csrf_token"]',$form)->length===1,'Every state-changing form includes its CSRF token');
    if($mode==='store'){
        commerceCheck($xpath->query('//input[@name="gateway" and @value="test"]')->length===1,'Admin Test payment method remains available');
        commerceCheck(strpos($html,'$3.60 USD')!==false,'Initial VIP preview applies the configured discount');
        commerceCheck($xpath->query('//a[contains(@href,"/pay/")]')->length===1,'Pending purchase has a resume link');
    }else{
        commerceCheck($xpath->query('//button[@name="submit_vote"]')->length===1,'Only ready sites have an actionable vote form');
        commerceCheck($xpath->query('//button[@disabled and contains(@class,"commerce-site-button")]')->length===1,'Cooldown site cannot submit a vote');
        commerceCheck($xpath->query('//input[@name="gateway"]')->length===0,'Vote rewards have no payment gateway fields');
    }
}
$storePerks=commerceDom($fixtures['store'])->query('//span[contains(concat(" ",normalize-space(@class)," ")," commerce-perk-text ")]');
$votePerks=commerceDom($fixtures['vote'])->query('//span[contains(concat(" ",normalize-space(@class)," ")," commerce-perk-text ")]');
foreach($storePerks as $index=>$perk)commerceCheck($perk->textContent===$votePerks->item($index)->textContent,'Both storefronts retain the same perk ordering and literal text');
$none=commerceDom(renderCommerce('store','en',false));commerceCheck($none->query('//button[@data-commerce-submit and @disabled]')->length===1,'No payment providers disables checkout');
commerceCheck(strpos(renderCommerce('store','es'),'Rangos VIP')!==false,'Spanish presentation is supported');
commerceCheck(strpos(renderCommerce('vote','pt'),'Ganhar pontos')!==false,'Portuguese presentation is supported');
foreach(['en'=>'Included perks','es'=>'Beneficios incluidos','pt'=>'Benefícios incluídos'] as $locale=>$label)commerceCheck(commerceDom(renderCommerce('store',$locale))->query('//ul[@aria-label="'.$label.'"]')->length===3,'Perk lists have translated accessible labels.');
if(($argv[1]??'')==='--preview'&&$commerceFixtureTheme==='GlobalMu'){
    $previewMode=$argv[2]??'store';if(!isset($fixtures[$previewMode]))throw new InvalidArgumentException('Unknown commerce preview');
    $previewCss='';foreach(['vendor/google/fonts.css','vendor/fontawesome/css/all.min.css','vendor/bootstrap-3.4.1.css','muex-theme.css','modules.css','global-blue.css','components/shared.css','commerce.css','preferences.css','palettes.css','globalmu.css','globalmu-gaming.css'] as $sheet)$previewCss.='<link rel="stylesheet" href="/templates/GlobalMu/css/'.$sheet.'">';
    echo '<!doctype html><html data-theme-color="blue"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'self\' \'unsafe-inline\'; font-src \'self\'; img-src \'self\' data:; script-src \'self\'; connect-src \'none\'; form-action \'none\'; base-uri \'none\'">'.$previewCss.'<title>Synthetic GlobalMu commerce</title></head><body class="globalmu-body"><main style="position:relative;z-index:2;width:calc(100% - 28px);max-width:1280px;margin:30px auto">'.$fixtures[$previewMode].'</main></body></html>';exit;
}
if(in_array('--browser-fixture',$argv,true)){
    $root=str_replace('\\','/',dirname(__DIR__,2));
    $fixture=__DIR__.'/runtime-commerce.html';
    $assets=['vendor/google/fonts.css','vendor/fontawesome/css/all.min.css','vendor/bootstrap.css','muex-theme.css','modules.css','global-blue.css','components/template.css','components/shared.css','commerce.css','preferences.css','palettes.css'];
    $data=['views'=>$fixtures,'assets'=>array_map(static function($file)use($root){return 'file:///'.$root.'/templates/default/css/'.$file;},$assets),'script'=>'file:///'.$root.'/templates/default/js/commerce.js','routes'=>['store'=>'file:///'.$root.'/templates/default/css/components/usercp-vipshop.css','vote'=>'file:///'.$root.'/templates/default/css/components/usercp-voteshop.css']];
    $json=json_encode($data,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR);
    file_put_contents($fixture,'<!doctype html><html><head><meta charset="utf-8"><title>Commerce checks pending</title></head><body><pre id="results"></pre><script id="fixtures" type="application/json">'.$json.'</script><script src="commerce-browser.js"></script></body></html>');
    echo "Browser fixture: $fixture\n";
}
echo "PASS: $checks storefront rendering checks. No database, charges, votes or deliveries.\n";
