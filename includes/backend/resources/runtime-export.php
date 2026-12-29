<?php
declare(strict_types=1);
// Isolated, CLI-only evaluation of a deployment-trusted adapter. Never boot the CMS.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
try {
    $input = json_decode(stream_get_contents(STDIN), true, 64, JSON_THROW_ON_ERROR);
    $file = $input['file'];
    if (!is_string($file) || !is_file($file)) throw new RuntimeException('Missing deployed adapter.');
    require_once dirname(__DIR__).'/autoload.php';
    foreach ($input['overrides'] as $key=>$value) define($key, $value);
    $custom = [];
    ob_start();
    require $file;
    $output = ob_get_clean();
    if ($output !== '') throw new RuntimeException('Adapter emitted output.');
    $mapping = [];
    foreach (get_defined_constants() as $key=>$value) if (preg_match('/^_(?:TBL|CLMN)_[A-Z0-9_]+_$/D', $key)) $mapping[$key] = $value;
    ksort($mapping);
    echo json_encode(['mappings'=>$mapping, 'content'=>$custom,
        'capabilities'=>\WebEngine\Backend\Game\PublishedAuthority::capabilities(),
        'limits'=>\WebEngine\Backend\Game\PublishedAuthority::limits(),
        'gens_rank_mode'=>defined('_GENS_RANK_MODE_') ? _GENS_RANK_MODE_ : 'ordinal'], JSON_THROW_ON_ERROR);
} catch (Throwable $error) { fwrite(STDERR, 'Runtime export failed.'); exit(1); }
