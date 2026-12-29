<?php
require_once dirname(__DIR__, 1).'/includes/classes/class.sitebranding.php';
if(!defined('access') || !access) die(); require_once __PATH_CLASSES__.'class.legalpages.php'; $l=LegalPages::language();
$d=[$l=>\WebEngine\Backend\Localization\Catalog::runtime()->group('legal-tos',$l)];
$x=$d[$l]; LegalPages::render('fa-file-contract','' . SiteBranding::name() . ' · LEGAL',$x[0],$x[1],$x[2]);
