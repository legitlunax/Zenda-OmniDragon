<?php
/** Hosted Stripe checkout adapter. */
require_once dirname(__DIR__, 2).'/includes/backend/bootstrap.php';
\WebEngine\Backend\Payments\Endpoint::dispatch('stripe');