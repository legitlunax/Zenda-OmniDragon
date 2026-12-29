<?php
require_once dirname(__DIR__).'/inc/configuration.php';
echo '<div class="admin-account-services"><header class="account-services-heading"><div><span>BACKEND / EMAIL DELIVERY</span><h1>Email Delivery</h1><p>Configure the sender and SMTP connection for website emails.</p></div><i class="fa fa-paper-plane" aria-hidden="true"></i></header><section class="account-services-editor"><header><i class="fa fa-envelope" aria-hidden="true"></i><div><span>Email infrastructure</span><h2>Sender & delivery settings</h2><p>Used by registration, password recovery, account changes and contact messages.</p></div></header><div class="account-services-editor-body">';
try{require __DIR__.'/mconfig/email.php';backend()->config()->forget('email');}
catch(Throwable $error){message('error',admincfg_escape($error->getMessage()));}
echo '</div></section></div>';
