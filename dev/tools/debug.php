<?php
/** Optional CLI debugging helper. Never loaded by the website. */
if(PHP_SAPI !== 'cli') { http_response_code(404); exit; }
function debug($value): void { print_r($value); echo PHP_EOL; }
