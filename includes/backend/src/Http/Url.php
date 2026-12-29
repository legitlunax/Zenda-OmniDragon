<?php
declare(strict_types=1);
namespace WebEngine\Backend\Http;

/** Public URL construction is independent of licensed-domain policy. */
final class Url
{
    private string $base;
    public function __construct(string $base)
    {
        $parts = parse_url($base);
        if (!$parts || !in_array($parts['scheme'] ?? '', ['http','https'], true) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || preg_match('/[\x00-\x20\x7f\\\\]/', $base)) throw new \InvalidArgumentException('Invalid website URL.');
        $this->base = rtrim($base, '/').'/';
    }
    public static function fromServer(array $server, string $root): self
    {
        $host = $server['HTTP_HOST'] ?? 'localhost';
        if (!is_string($host) || !preg_match('/^(?:[a-zA-Z0-9.-]+|\[[0-9a-fA-F:]+\])(?::[0-9]{1,5})?$/D', $host)) throw new \InvalidArgumentException('Invalid HTTP host.');
        $scheme = (!empty($server['HTTPS']) && strtolower((string)$server['HTTPS']) === 'on') ? 'https' : 'http';
        $script = str_replace('\\', '/', (string)($server['SCRIPT_FILENAME'] ?? ''));
        $prefix = rtrim(str_replace('\\', '/', $root), '/').'/';
        $name = str_replace('\\', '/', (string)($server['SCRIPT_NAME'] ?? '/index.php')); $path = '/';
        if (strncasecmp($script, $prefix, strlen($prefix)) === 0) {
            $relative = substr($script, strlen($prefix));
            if ($relative !== '' && substr($name, -strlen($relative)) === $relative) $path = substr($name, 0, -strlen($relative));
        }
        return new self($scheme.'://'.$host.'/'.trim($path, '/'));
    }
    public function base(): string { return $this->base; }
    /** Validate a complete website destination without adding the local base URL. */
    public static function external(string $url): string
    {
        $parts = parse_url($url);
        if (!$parts || !in_array(strtolower($parts['scheme'] ?? ''), ['http','https'], true) || empty($parts['host']) || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) throw new \InvalidArgumentException('Invalid external website URL.');
        return $url;
    }
    public function path(string $path = '', array $query = []): string
    {
        if (preg_match('/[\x00-\x1f\x7f\\\\]/', $path) || preg_match('~(^|/)\.\.?(/|$)~', $path) || preg_match('~^[a-z][a-z0-9+.-]*:~i', $path) || substr($path, 0, 2) === '//') throw new \InvalidArgumentException('Invalid internal URL path.');
        $result = $this->base.ltrim($path, '/');
        if ($query) $result .= (strpos($result, '?') === false ? '?' : '&').http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        return $result;
    }
    public function module(string $page, string $subpage = '', array $query = [], bool $legacy = false): string
    {
        foreach ([$page,$subpage] as $part) if ($part !== '' && !preg_match('/^[a-zA-Z0-9_-]+$/D', $part)) throw new \InvalidArgumentException('Invalid module name.');
        if ($legacy) return $this->path('index.php', array_merge($query, ['page'=>$page] + ($subpage === '' ? [] : ['subpage'=>$subpage])));
        return $this->path($page.'/'.($subpage === '' ? '' : $subpage.'/'), $query);
    }
    public function admin(string $module = '', array $query = []): string { return $this->path('admincp/', ($module === '' ? [] : ['module'=>$module]) + $query); }
    public function api(string $path = '', array $query = []): string { return $this->path('api/'.ltrim($path, '/'), $query); }
    public function asset(string $path): string { return $this->path($path); }
}
