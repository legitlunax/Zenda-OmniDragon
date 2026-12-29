<?php
/** Retired duplicate account page; use the maintained account dashboard. */
if(!isLoggedIn()){redirect(1,'login');return;}
redirect(1,'usercp/myaccount/');