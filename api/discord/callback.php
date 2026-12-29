<?php
define('access','api');
require_once dirname(__DIR__,2).'/includes/backend/autoload.php';
\WebEngine\Backend\Support\RequestContext::start('discord','callback');
require dirname(__DIR__,2).'/includes/webengine.php';
require __PATH_INCLUDES__.'discord/callback.php';
