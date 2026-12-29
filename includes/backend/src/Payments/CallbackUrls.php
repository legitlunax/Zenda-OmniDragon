<?php
declare(strict_types=1);
namespace WebEngine\Backend\Payments;

/** Resolve optional payment destinations without treating documentation examples as settings. */
final class CallbackUrls
{
    public static function example(string $url): bool
    {
        $host = strtolower(rtrim((string)parse_url($url, PHP_URL_HOST), '.'));
        return preg_match('/(?:^|\.)example\.(?:com|org|net)$/D', $host) === 1;
    }

    public static function resolve($configured, string $fallback): string
    {
        $url = is_string($configured) ? trim($configured) : '';
        if ($url === '' || self::example($url)) $url = $fallback;
        $parts = parse_url($url);
        if (!filter_var($url, FILTER_VALIDATE_URL) || !is_array($parts)
            || !in_array(strtolower($parts['scheme'] ?? ''), ['http','https'], true)
            || isset($parts['user']) || isset($parts['pass']) || preg_match('/[\x00-\x20\x7f]/', $url)) {
            throw new \DomainException('Configure a complete HTTP or HTTPS payment URL without login details.');
        }
        return $url;
    }
}
