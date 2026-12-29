<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Support\Logger;

/** File-backed API policy only; never resolves a connection or exposes deployment secrets. */
final class ApiPolicy implements ApiPolicyInterface
{
    private Repository $config;
    private Logger $logger;
    public function __construct(Repository $config, Logger $logger) { $this->config = $config; $this->logger = $logger; }
    public function snapshot(): array
    {
        $this->config->forget('backend');
        return $this->describe($this->config->json('backend', []));
    }
    public function replace(bool $enabled, int $maxBodyBytes, int $requestsPerMinute, bool $sharedConnections, array $trustedProxies, string $revision, string $actor): array
    {
        if ($maxBodyBytes < 1024 || $maxBodyBytes > 10485760) throw new \DomainException('Maximum API request size must be between 1024 and 10485760 bytes.');
        if ($requestsPerMinute < 1 || $requestsPerMinute > 100000) throw new \DomainException('API requests per minute must be between 1 and 100000.');
        if (count($trustedProxies) > 100) throw new \DomainException('Configure up to 100 trusted proxies.');
        foreach ($trustedProxies as $ip) {
            if (!is_string($ip) || !filter_var($ip, FILTER_VALIDATE_IP)) throw new \DomainException('Enter valid proxy IP addresses.');
        }
        $proxies = array_values(array_unique($trustedProxies));
        $stored = $this->config->update('backend', function(array $cfg) use ($enabled, $maxBodyBytes, $requestsPerMinute, $sharedConnections, $proxies, $revision): array {
            Repository::assertRevision($cfg, $revision);
            $cfg['api'] = array_replace($cfg['api'] ?? [], ['enabled'=>$enabled, 'max_body_bytes'=>$maxBodyBytes, 'requests_per_minute'=>$requestsPerMinute]);
            $cfg['database']['shared_connections'] = $sharedConnections;
            $cfg['security']['trusted_proxies'] = $proxies;
            return $cfg;
        }, []);
        // Preserve the existing save-then-audit failure contract; do not claim atomic log/config writes.
        $this->logger->audit('backend.settings', $actor, 'backend');
        return $this->describe($stored);
    }
    private function describe(array $stored): array
    {
        $defaults = require dirname(__DIR__, 2).'/defaults.php';
        $effective = array_replace_recursive($defaults, $stored);
        return [
            'api'=>['enabled'=>$effective['api']['enabled'], 'max_body_bytes'=>$effective['api']['max_body_bytes'], 'requests_per_minute'=>$effective['api']['requests_per_minute']],
            'database'=>['shared_connections'=>$effective['database']['shared_connections']],
            // A stored empty list must replace, not recursively merge, any defaults.
            'security'=>['trusted_proxies'=>$stored['security']['trusted_proxies'] ?? $defaults['security']['trusted_proxies']],
            'revision'=>Repository::revisionOf($stored),
            'applies'=>'next request',
        ];
    }
}