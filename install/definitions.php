<?php
if (!defined('access') || access !== 'install') { http_response_code(404); exit; }
define('INSTALLER_VERSION', 'Custom setup / recovery');
$setupSteps = array(0=>'Start', 1=>'Requirements', 2=>'Connections', 3=>'Website schemas', 4=>'Universal draft', 5=>'Currencies', 6=>'Review & recover');
