<?php
/** Filesystem maintenance gate: independent of configuration, sessions and SQL. */
final class SetupMaintenance
{
    public static function path($root): string
    {
        return rtrim($root, '/\\').'/includes/config/setup-maintenance.lock';
    }
    public static function enable($root): void
    {
        $path = self::path($root);
        if (@file_put_contents($path, "Website locked by setup cleanup. Complete setup to reopen.\n", LOCK_EX) === false) throw new RuntimeException('Cannot enable the website maintenance lock. No sensitive configuration was cleared.');
        @chmod($path, 0600);
    }
    public static function disable($root): void
    {
        $path = self::path($root);
        if (file_exists($path) && !@unlink($path)) throw new RuntimeException('Configuration saved, but the website maintenance lock could not be removed. Check permissions and retry setup.');
    }
    public static function enforce($root): void
    {
        if (!file_exists(self::path($root))) return;
        http_response_code(503);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store, private, max-age=0');
        header('Retry-After: 3600');
        header('X-Content-Type-Options: nosniff');
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Website under maintenance</title></head><body><main><h1>Website under maintenance</h1><p>The website is temporarily offline while its configuration is being prepared. Please try again later.</p></main></body></html>';
        exit;
    }
}