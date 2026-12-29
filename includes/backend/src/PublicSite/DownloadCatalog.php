<?php
declare(strict_types=1);
namespace WebEngine\Backend\PublicSite;

/** Stable download types stored in the existing download_type column. */
final class DownloadCatalog
{
    public static function types(): array
    {
        return [1 => 'PC game client', 2 => 'Client patch', 3 => 'Game tools', 4 => 'Android APK'];
    }

    public static function platform(array $download): string
    {
        $path = (string)parse_url((string)($download['download_link'] ?? ''), PHP_URL_PATH);
        return (int)($download['download_type'] ?? 0) === 4 || strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'apk' ? 'Android APK' : 'PC / Windows';
    }
}