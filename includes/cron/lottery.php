<?php
/** Runs through the existing locked scheduler; draws also catch up on account/admin reads. */
if(!defined('access'))exit;
backend()->services()->get('account.lottery')->endDue(100);
return updateCronLastRun('lottery.php')===true;
