<?php
require_once dirname(__DIR__, 3).'/includes/backend/src/PublicSite/Copy.php';
if(!defined('access'))exit;
$siteCopy=\WebEngine\Backend\PublicSite\Copy::get('site',$_SESSION['language_display']??'en');
$siteEscape=static function($value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');};
