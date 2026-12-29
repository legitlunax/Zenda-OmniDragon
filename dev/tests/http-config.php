<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}

/** Shared, explicitly local target for live regression checks. */
function webengineTestBaseUrl(?string $override=null):string {
    $base=rtrim($override ?? (getenv('WEBENGINE_TEST_BASE_URL') ?: 'http://localhost'),'/');
    if(!preg_match('~^https?://(?:localhost|127\.0\.0\.1|\[::1\])(?::\d+)?(?:/[A-Za-z0-9_-]+)*$~D',$base)) {
        throw new RuntimeException('HTTP tests require a local WEBENGINE_TEST_BASE_URL.');
    }
    return $base.'/';
}
