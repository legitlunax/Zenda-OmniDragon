<?php
declare(strict_types=1);
/** External schema evidence selector. No discovery, installed settings or network access. */
return static function (): string {
    $configured=getenv('OMNIDRAGON_SCHEMA_REVIEW');
    $path=$configured!==false && $configured!=='' ? $configured : dirname(__DIR__).'/artifacts/server-mode-schema-review.json';
    if (!is_file($path) || !is_readable($path)) {
        throw new RuntimeException('External schema review is required. Set OMNIDRAGON_SCHEMA_REVIEW to an authorized schema-only JSON snapshot; see docs/OMNIDRAGON_FIRST_DELIVERY.md.');
    }
    return $path;
};
