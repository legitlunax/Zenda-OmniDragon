<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
// Reuse the offline checkout contract fixture with owned settings, not the
// installed XML. A sibling copy preserves its dirname(__DIR__, 2) imports.
$settings=tempnam(sys_get_temp_dir(),'ws-profile-');
$runner=__DIR__.'/webshop-profile-fixture-'.bin2hex(random_bytes(6)).'.php';
if($settings===false)throw new RuntimeException('Cannot create settings fixture.');
try{
    require_once dirname(__DIR__,2).'/includes/backend/autoload.php';
    \ZendaMod\CommerceCore\Config\WebshopSettings::write($settings,\ZendaMod\CommerceCore\Config\WebshopSettings::defaults());
    $source=file_get_contents(__DIR__.'/webshop-multiwarehouse.php');
    $needle='$webshop = new WebshopService($conn, $adapter, $codec, $catalog, $wsCatalog, $pkgService, $tooltipService, $compatValidator, $multiWarehouse, \'dbo\');';
    $source=str_replace($needle,substr($needle,0,-2).', '.var_export($settings,true).');',$source,$count);
    if($count!==1)throw new RuntimeException('Webshop fixture constructor changed.');
    $insertion=<<<'PHP'
\ZendaMod\CommerceCore\Config\WebshopSettings::write($fixtureSettings,array_replace(\ZendaMod\CommerceCore\Config\WebshopSettings::defaults(),['maker_base_price'=>'750','maker_currency_code'=>'WCOINC']));
$profilePreview=$webshop->previewTooltip(['custom_maker'=>true,'group'=>0,'index'=>22,'base_price'=>1,'currency_code'=>'ZEN']);
wsCheck($profilePreview['pricing']['base_price']===750&&$profilePreview['pricing']['currency_code']==='WCOINC','Profile pricing ignores client price and currency overrides.');
\ZendaMod\CommerceCore\Config\WebshopSettings::write($fixtureSettings,\ZendaMod\CommerceCore\Config\WebshopSettings::defaults());
PHP;
    $source=str_replace('$unsupportedMaker = $webshop->previewTooltip', '$fixtureSettings='.var_export($settings,true).';'."\n".$insertion."\n".'$unsupportedMaker = $webshop->previewTooltip',$source,$count);
    if($count!==1)throw new RuntimeException('Webshop fixture preview changed.');
    if(file_put_contents($runner,$source)===false)throw new RuntimeException('Cannot create offline runner.');
    (static function(string $path):void{global $wsChecks;require $path;})($runner);
}finally{
    if(is_file($runner))unlink($runner);
    if(is_file($settings))unlink($settings);
}