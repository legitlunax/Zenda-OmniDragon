<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
$root=dirname(__DIR__,2);require $root.'/includes/backend/bootstrap.php';require $root.'/includes/config/xteam.tables.php';
$editor=new \WebEngine\Backend\Admin\PlayerEditor(backend()->connections()->get('MuOnline')->db,backend()->config()->legacy(),backend()->config()->json('vipshop'),backend()->config()->json('characterpanel'),$custom['character_class']);
foreach(['account','access','vip','coins','identity','progression','stats','master','location','control'] as $group)echo $group.': '.implode(', ',array_keys($editor->fields($group))).PHP_EOL;
echo 'Configured currencies: '.count($editor->currencies()).PHP_EOL;
echo "Read-only schema discovery complete. No player rows were changed.\n";
