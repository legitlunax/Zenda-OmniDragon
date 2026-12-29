<?php
/** Canonical public Tebex webhook; legacy URLs are internal Apache aliases. */
require_once dirname(__DIR__, 2).'/includes/backend/bootstrap.php';
\WebEngine\Backend\Payments\Endpoint::dispatch('tebex', true);
