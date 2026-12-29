<?php
/** Preserve bookmarked character selections and legacy form submissions. */
if(!isLoggedIn()){redirect(1,'login');return;}
$query=$_GET;
unset($query['page'],$query['subpage']);
$target=__BASE_URL__.'usercp/myaccount/';
if($query)$target.='?'.http_build_query($query);
header('Location: '.$target,true,($_SERVER['REQUEST_METHOD']??'GET')==='POST'?307:302);
exit;