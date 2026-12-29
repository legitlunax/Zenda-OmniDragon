<?php
// One automatic task owns all active Rankings snapshots.
// Scheduled runs honor each cache interval; Run now forces a complete rebuild.
$rankings = new NewRankings();
$tasks = backend()->services()->get('tasks');
return $rankings->refreshCaches($tasks->isForced());
