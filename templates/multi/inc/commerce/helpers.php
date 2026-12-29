<?php
/** Template labels and presentation helpers shared by the two stores. */
if(!defined('access'))exit;
$commerceCopy=\WebEngine\Backend\Localization\Catalog::runtime()->group('commerce');


$e=static function($value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');};
$t=static function(string $key)use($commerceCopy):string{return $commerceCopy[$key]??$key;};
$commercePresentation=\WebEngine\Backend\PublicSite\Presentation::instance()->commerce();
$gatewayIcons=$commercePresentation['gateway_icons']??[];
$coinIcons=$commercePresentation['coin_icons']??[];
$displayProductName=static function($name,$creditType=null):string{return (string)$name;};
// Money and currency labels arrive from the Commerce Core gateway. A module assigns
// these before including this file; the fallbacks keep a partial include safe.
$commercePrice=$commercePrice??static function($price,$currency=null):string{return number_format((float)$price,2);};
$commerceCurrencyTitle=$commerceCurrencyTitle??static function($reference):string{return (string)$reference;};
$commerceVipDiscount=$commerceVipDiscount??static function($days):int{return 0;};
$commerceCoinsDiscount=$commerceCoinsDiscount??static function($multiplier):int{return 0;};
$vipNames=\WebEngine\Backend\PublicSite\Presentation::instance()->vipTiers();
$viewDate=static function($value):string{$time=is_numeric($value)?(int)$value:strtotime((string)$value);return $time?date('d/m/Y H:i',$time):'—';};
