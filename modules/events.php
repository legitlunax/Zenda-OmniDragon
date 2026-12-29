<?php
if(!defined('access') or !access) die();
// The event calendar was merged into the server information page; this route keeps working.
$category=(isset($_GET['category'])&&is_string($_GET['category'])&&in_array($_GET['category'],array('all','event','invasion','boss'),true))?$_GET['category']:'all';
$query=['tab'=>'events'];
if($category!=='all')$query['category']=$category;
header('Location: '.websiteUrl('info',$query));
die();