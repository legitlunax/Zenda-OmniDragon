<?php
/** Compatibility route: all marketplace operations live in Character Services. */
if(!isLoggedIn()){redirect(1,'login');return;}
header('Location: '.__BASE_URL__.'character-market/?tab=sell',true,303);exit;
