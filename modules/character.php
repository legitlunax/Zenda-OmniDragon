<?php
/** Friendly alias uses the existing public-profile controller and privacy configuration. */
if(!defined('access'))exit;
$_GET['req']=$_GET['name']??'';
require __DIR__.'/profile/player.php';