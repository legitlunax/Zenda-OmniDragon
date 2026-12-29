<?php
if(!isLoggedIn()){redirect(1,'login');return;}
redirect(1,'usercp/character/?service=classchange');
