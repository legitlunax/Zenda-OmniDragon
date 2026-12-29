<?php
declare(strict_types=1);
namespace WebEngine\Backend\PublicSite;

/** Prepare the legacy shell count and route flag without changing unavailable-count semantics. */
final class Shell
{
    private $onlineReader;
    public function __construct(callable $onlineReader) { $this->onlineReader = $onlineReader; }

    public function read(string $requestUri, string $baseUrl): array
    {
        $online = (int) ($this->onlineReader)();
        $requestPath = trim((string) parse_url($requestUri, PHP_URL_PATH), '/');
        $basePath = trim((string) parse_url($baseUrl, PHP_URL_PATH), '/');
        return ['online_players' => $online, 'is_homepage' => $requestPath === $basePath];
    }
}
