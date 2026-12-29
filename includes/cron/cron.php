<?php
// Optional legacy CLI entry point. Website visits use this same locked runner automatically.
define('access','cron');
require dirname(__DIR__).'/webengine.php';
backend()->services()->get('tasks')->runDue(PHP_INT_MAX,20.0);
