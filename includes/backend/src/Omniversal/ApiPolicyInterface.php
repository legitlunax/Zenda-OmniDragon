<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Internal typed configuration operation. Transport authorization belongs to the caller. */
interface ApiPolicyInterface
{
    public function snapshot(): array;
    public function replace(bool $enabled, int $maxBodyBytes, int $requestsPerMinute, bool $sharedConnections, array $trustedProxies, string $revision, string $actor): array;
}