<?php
declare(strict_types=1);

namespace WebEngine\Backend\Omniversal;

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Config\FileUpdate;
use WebEngine\Backend\Support\Logger;

/**
 * File-backed news publishing configuration service.
 * Enforces single write ownership, optimistic concurrency locking, and audit logging.
 */
final class NewsSettings implements NewsSettingsInterface
{
    private const DEFAULTS = [
        'active' => '1',
        'news_expanded' => '5',
        'news_list_limit' => '20',
        'news_short' => '0',
        'news_short_char_limit' => '100',
    ];

    private Repository $config;
    private Logger $logger;
    private string $xmlPath;

    public function __construct(Repository $config, Logger $logger, ?string $xmlPath = null)
    {
        $this->config = $config;
        $this->logger = $logger;
        $this->xmlPath = $xmlPath ?? (dirname(__DIR__, 4) . '/includes/config/modules/news.xml');
    }

    public function snapshot(): array
    {
        $this->config->forget('news');
        $raw = $this->readRaw();
        return $this->describe($raw);
    }

    public function replace(
        bool $active,
        int $newsExpanded,
        int $newsListLimit,
        bool $newsShort,
        int $newsShortCharLimit,
        string $revision,
        string $actor
    ): array {
        if ($newsExpanded < 0 || $newsExpanded > 100) {
            throw new \DomainException('Expanded news count must be between 0 and 100.');
        }
        if ($newsListLimit < 1 || $newsListLimit > 100) {
            throw new \DomainException('Shown news limit must be between 1 and 100.');
        }
        if ($newsShortCharLimit < 10 || $newsShortCharLimit > 2000) {
            throw new \DomainException('Short news character limit must be between 10 and 2000.');
        }

        $file = new FileUpdate($this->xmlPath);
        return $file->withinLock(function (FileUpdate $file) use ($active, $newsExpanded, $newsListLimit, $newsShort, $newsShortCharLimit, $revision, $actor) {
            $current = $this->readRaw();
            Repository::assertRevision($current, $revision);

            $new = [
                'active' => $active ? '1' : '0',
                'news_expanded' => (string)$newsExpanded,
                'news_list_limit' => (string)$newsListLimit,
                'news_short' => $newsShort ? '1' : '0',
                'news_short_char_limit' => (string)$newsShortCharLimit,
            ];

            $this->writeRaw($new, $file);
            $this->config->forget('news');
            $this->logger->audit('news.settings', $actor, 'news', ['active' => $active]);

            return $this->describe($new);
        }, 'Could not lock news configuration file.');
    }

    private function describe(array $stored): array
    {
        return [
            'active' => (($stored['active'] ?? '1') === '1'),
            'news_expanded' => (int)($stored['news_expanded'] ?? 5),
            'news_list_limit' => (int)($stored['news_list_limit'] ?? 20),
            'news_short' => (($stored['news_short'] ?? '0') === '1'),
            'news_short_char_limit' => (int)($stored['news_short_char_limit'] ?? 100),
            'revision' => Repository::revisionOf($stored),
        ];
    }

    private function readRaw(): array
    {
        if (!is_file($this->xmlPath)) {
            return self::DEFAULTS;
        }

        $raw = file_get_contents($this->xmlPath);
        if ($raw === false || stripos($raw, '<!DOCTYPE') !== false || stripos($raw, '<!ENTITY') !== false) {
            return self::DEFAULTS;
        }

        $before = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($raw, 'SimpleXMLElement', LIBXML_NONET);
            if ($xml === false) {
                return self::DEFAULTS;
            }

            $result = self::DEFAULTS;
            foreach (['active', 'news_expanded', 'news_list_limit', 'news_short', 'news_short_char_limit'] as $key) {
                if (isset($xml->$key)) {
                    $result[$key] = (string)$xml->$key;
                }
            }
            return $result;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($before);
        }
    }

    private function writeRaw(array $data, FileUpdate $file): void
    {
        $xml = "<?xml version=\"1.0\" encoding=\"ISO-8859-1\"?>\n"
             . "<settings>\n"
             . "\t<active>" . htmlspecialchars($data['active'], ENT_QUOTES, 'UTF-8') . "</active>\n"
             . "\t<news_expanded>" . htmlspecialchars($data['news_expanded'], ENT_QUOTES, 'UTF-8') . "</news_expanded>\n"
             . "\t<news_list_limit>" . htmlspecialchars($data['news_list_limit'], ENT_QUOTES, 'UTF-8') . "</news_list_limit>\n"
             . "\t<news_short>" . htmlspecialchars($data['news_short'], ENT_QUOTES, 'UTF-8') . "</news_short>\n"
             . "\t<news_short_char_limit>" . htmlspecialchars($data['news_short_char_limit'], ENT_QUOTES, 'UTF-8') . "</news_short_char_limit>\n"
             . "</settings>\n";

        $file->replace($xml, '.news-config-', 'Could not write temporary news configuration.', 'Could not replace news configuration file.', true);
    }
}
