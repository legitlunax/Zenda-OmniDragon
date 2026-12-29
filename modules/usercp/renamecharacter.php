<?php
/**
 * Rename Character - redirects to unified Character Services panel.
 */
if(!isLoggedIn()){redirect(1,'login');return;}
redirect(1,'usercp/character/?service=rename');
