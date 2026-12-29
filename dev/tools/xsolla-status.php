<?php
declare(strict_types=1);
/** Read-only deployment probe. Prints no credentials, paths, accounts or payloads. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__,2).'/includes/backend/bootstrap.php';
try {
    \WebEngine\Backend\Payments\Runtime::boot(false);
    $records=backend()->services()->get('payments.shop')->xsolla()->inspect(1);
    $settings=\WebEngine\Backend\Payments\Xsolla\Settings::load(backend()->root());
    echo json_encode(['schema_query_ok'=>true,'checkout_ready'=>$settings->ready(),'sandbox'=>$settings->sandbox(),
        'visible_orders'=>count($records['orders']),'visible_events'=>count($records['events'])],JSON_THROW_ON_ERROR).PHP_EOL;
} catch(Throwable $error) {
    echo json_encode(['schema_query_ok'=>false,'exception'=>get_class($error)]).PHP_EOL;
    exit(1);
}
