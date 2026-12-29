<?php
/** Public payment adapter; implementation is private and shared by both URL layouts. */
require_once dirname(__DIR__, 2).'/includes/backend/bootstrap.php';
\WebEngine\Backend\Payments\Endpoint::dispatch('mercadopago');
