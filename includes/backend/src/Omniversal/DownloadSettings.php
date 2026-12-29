<?php
declare(strict_types=1);

namespace WebEngine\Backend\Omniversal;

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Config\FileUpdate;
use WebEngine\Backend\Support\Logger;

/**
 * File-backed download library configuration service.
 * Enforces single write ownership, optimistic concurrency locking, and audit logging.
 */
final class DownloadSettings implements DownloadSettingsInterface
{
    private const DEFAULTS = [
        'active' => '1',
        'show_client_downloads' => '1',
        'show_patch_downloads' => '0',
        'show_tool_downloads' => '1',
        'show_apk_downloads' => '0',
    ];

    private Repository $config;
    private Logger $logger;
    private string $xmlPath;

    public function __construct(Repository $config, Logger $logger, ?string $xmlPath = null)
    {
        $this->config = $config;
        $this->logger = $logger;
        $this->xmlPath = $xmlPath ?? (dirname(__DIR__, 4) . '/includes/config/modules/downloads.xml');
    }

    public function snapshot(): array
    {
        $this->config->forget('downloads');
        $raw = $this->readRaw();
        return $this->describe($raw);
    }

    public function replace(
        bool $active,
        bool $showClient,
        bool $showPatch,
        bool $showTool,
        bool $showApk,
        string $revision,
        string $actor
    ): array {
        $file = new FileUpdate($this->xmlPath);
        return $file->withinLock(function (FileUpdate $file) use ($active, $showClient, $showPatch, $showTool, $showApk, $revision, $actor) {
            $current = $this->readRaw();
            Repository::assertRevision($current, $revision);

            $new = [
                'active' => $active ? '1' : '0',
                'show_client_downloads' => $showClient ? '1' : '0',
                'show_patch_downloads' => $showPatch ? '1' : '0',
                'show_tool_downloads' => $showTool ? '1' : '0',
                'show_apk_downloads' => $showApk ? '1' : '0',
            ];

            $this->writeRaw($new, $file);
            $this->config->forget('downloads');
            $this->logger->audit('downloads.settings', $actor, 'downloads', [
                'active' => $active,
                'show_client_downloads' => $showClient,
                'show_patch_downloads' => $showPatch,
                'show_tool_downloads' => $showTool,
                'show_apk_downloads' => $showApk,
            ]);

            return $this->describe($new);
        }, 'Could not lock downloads configuration file.');
    }

    private function describe(array $stored): array
    {
        return [
            'active' => (($stored['active'] ?? '1') === '1'),
            'show_client_downloads' => (($stored['show_client_downloads'] ?? '1') === '1'),
            'show_patch_downloads' => (($stored['show_patch_downloads'] ?? '0') === '1'),
            'show_tool_downloads' => (($stored['show_tool_downloads'] ?? '1') === '1'),
            'show_apk_downloads' => (($stored['show_apk_downloads'] ?? '0') === '1'),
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
            foreach (['active', 'show_client_downloads', 'show_patch_downloads', 'show_tool_downloads', 'show_apk_downloads'] as $key) {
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
             . "\t<show_client_downloads>" . htmlspecialchars($data['show_client_downloads'], ENT_QUOTES, 'UTF-8') . "</show_client_downloads>\n"
             . "\t<show_patch_downloads>" . htmlspecialchars($data['show_patch_downloads'], ENT_QUOTES, 'UTF-8') . "</show_patch_downloads>\n"
             . "\t<show_tool_downloads>" . htmlspecialchars($data['show_tool_downloads'], ENT_QUOTES, 'UTF-8') . "</show_tool_downloads>\n"
             . "\t<show_apk_downloads>" . htmlspecialchars($data['show_apk_downloads'], ENT_QUOTES, 'UTF-8') . "</show_apk_downloads>\n"
             . "</settings>\n";

        $file->replace($xml, '.downloads-config-', 'Failed to write temporary download settings.', 'Failed to replace download configuration file.', false);
    }
}
