<?php
/** Stripe callbacks never initialize a player session. */
require_once dirname(__DIR__, 2).'/includes/backend/bootstrap.php';
\WebEngine\Backend\Payments\Endpoint::dispatch('stripe', true);