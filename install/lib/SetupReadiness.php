<?php
/** Deployment warnings; never silently changes connection or HTTPS policy. */
final class SetupReadiness
{
    public static function warnings(array $server, array $ini, bool $sessionActive, bool $gd): array
    {
        $warnings = [];
        if (empty($server['HTTPS']) || strtolower((string)$server['HTTPS']) === 'off') $warnings[] = 'HTTPS is not detected. Use TLS before entering production credentials. Behind a trusted reverse proxy, configure HTTPS at the server; do not trust arbitrary forwarded headers.';
        if (!$sessionActive) $warnings[] = 'The setup session is not active. Configure a private, writable PHP session directory and allow the setup cookie.';
        if (!$gd) $warnings[] = 'GD is unavailable. Branding uploads require the GD extension.';
        foreach (['upload_max_filesize'=>1048576, 'post_max_size'=>1179648] as $name=>$minimum) {
            $raw = trim((string)($ini[$name] ?? '0'));
            $suffix = strtolower(substr($raw, -1));
            $bytes = (float)$raw * (['k'=>1024, 'm'=>1048576, 'g'=>1073741824][$suffix] ?? 1);
            if ($bytes > 0 && $bytes < $minimum) $warnings[] = $name.' is too small for a 1 MiB brand image plus form overhead. Increase this PHP limit and restart the web server.';
        }
        $warnings[] = 'SQL encryption and certificate behavior depend on the installed PDO driver. Setup does not downgrade encryption or enable certificate trust bypass. Verify encrypted SQL transport before production.';
        $warnings[] = 'Grant schema deployment privileges only for reviewed CMS objects. Runtime needs only account/game permissions required by enabled features; do not use sysadmin or blanket db_owner privileges.';
        $warnings[] = 'Back up configuration, private credentials and CMS databases before upgrades. Use reconfiguration, not fresh installation, for installed websites. Optional game-schema changes require separate review.';
        return $warnings;
    }
}