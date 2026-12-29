<?php
if(!defined('access'))exit;
$accountCopy=\WebEngine\Backend\Localization\Catalog::runtime()->group('account');


$ae=static function($value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');};
$at=static function(string $key)use($accountCopy):string{return $accountCopy[$key]??$key;};
$adate=static function($value)use($at):string{return $value===null?$at('missing'):date('d/m/Y H:i',(int)$value);};
$accountPresentation=\WebEngine\Backend\PublicSite\Presentation::instance();
$accountRoutes=$accountPresentation->accountRoutes();
$accountActions=$accountPresentation->accountActions();
$vipTierNames=$accountPresentation->vipTiers();
