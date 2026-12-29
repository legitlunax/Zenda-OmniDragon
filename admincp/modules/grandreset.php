<?php
if(!defined('access')||access!=='admincp')exit;
echo '<h1 class="page-header">Grand Reset</h1><p>Grand Reset is configured with the other character services.</p><a class="btn btn-primary" href="'.htmlspecialchars(admincp_base('character'),ENT_QUOTES,'UTF-8').'">Open character service settings</a>';
