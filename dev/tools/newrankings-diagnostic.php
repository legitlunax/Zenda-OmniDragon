<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__,2).'/includes/backend/bootstrap.php';
$db=backend()->connections()->get('Me_MuOnline');
$rows=$db->query_fetch("SELECT slug,display_template,query_select,query_from,query_where,query_orderby,results_limit,cache_ttl,columns_definition FROM ZendaWeb_NEWRANKINGS WHERE is_active=1 ORDER BY sort_order,id");
foreach(is_array($rows)?$rows:[] as $row){
    if($row['display_template']!=='guild_list'&&stripos($row['columns_definition'],'G_Name')===false)continue;
    echo json_encode($row,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
}
$guilds=backend()->connections()->get('MuOnline')->query_fetch('SELECT TOP 5 G_Name,G_Master,G_Score FROM Guild ORDER BY G_Score DESC,G_Name ASC');
echo 'Current native guild leaders: '.json_encode($guilds,JSON_UNESCAPED_UNICODE).PHP_EOL;
