<?php
declare(strict_types=1);

namespace WebEngine\Backend\Omniversal;

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Config\FileUpdate;
use WebEngine\Backend\Support\Logger;

/**
 * File-backed rankings configuration service.
 * Enforces single write ownership, optimistic concurrency locking, preservation of custom XML nodes, and audit logging.
 */
final class RankingSettings implements RankingSettingsInterface
{
    private const DEFAULTS = [
        'active' => '1',
        'default_ranking' => '',
    ];

    private Repository $config;
    private Logger $logger;
    private string $xmlPath;

    public function __construct(Repository $config, Logger $logger, ?string $xmlPath = null)
    {
        $this->config = $config;
        $this->logger = $logger;
        $this->xmlPath = $xmlPath ?? (dirname(__DIR__, 4) . '/includes/config/modules/newrankings.xml');
    }

    public function snapshot(): array
    {
        $this->config->forget('newrankings');
        $raw = $this->readRaw();
        return $this->describe($raw);
    }

    public function replace(
        bool $active,
        string $defaultRanking,
        string $revision,
        string $actor,
        array $allowedChoices = []
    ): array {
        if (!preg_match('/\A[a-f0-9]{64}\z/', $revision)) {
            throw new \DomainException('Reload Rankings Settings before saving.');
        }

        if (!empty($allowedChoices) && !array_key_exists($defaultRanking, $allowedChoices)) {
            throw new \DomainException('That ranking is no longer available. Reload and choose an available page or Overview.');
        }

        if ($defaultRanking !== '' && !preg_match('/\A[a-zA-Z0-9_-]+\z/', $defaultRanking)) {
            throw new \DomainException('Invalid ranking slug identifier.');
        }

        $file = new FileUpdate($this->xmlPath);
        return $file->withinLock(function (FileUpdate $file) use ($active, $defaultRanking, $revision, $actor) {
            $raw = is_file($this->xmlPath) ? file_get_contents($this->xmlPath) : '';
            if ($raw === false) {
                throw new \RuntimeException('Could not read Rankings Settings.');
            }

            $currentHash = hash('sha256', $raw);
            if (!hash_equals($currentHash, $revision)) {
                throw new \DomainException('Rankings Settings changed in another tab. Reload before saving.');
            }

            $before = libxml_use_internal_errors(true);
            try {
                if (stripos($raw, '<!DOCTYPE') !== false || stripos($raw, '<!ENTITY') !== false) {
                    throw new \RuntimeException('Unsafe Rankings Settings XML.');
                }

                $xml = ($raw !== '') ? simplexml_load_string($raw, 'SimpleXMLElement', LIBXML_NONET) : false;
                if ($xml === false) {
                    $xml = new \SimpleXMLElement("<?xml version=\"1.0\" encoding=\"ISO-8859-1\"?>\n<settings>\n</settings>\n");
                }

                unset($xml->active, $xml->default_ranking);
                $xml->addChild('active', $active ? '1' : '0');
                $xml->addChild('default_ranking', $defaultRanking);

                $contents = $xml->asXML();
                if ($contents === false) {
                    throw new \RuntimeException('Could not encode Rankings Settings.');
                }
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($before);
            }

            $file->replace($contents, '.ranking-settings-', 'Could not write Rankings Settings.', 'Could not replace Rankings Settings. Check configuration directory permissions.', true);

            $this->config->forget('newrankings');
            $this->logger->audit('rankings.settings', $actor, 'newrankings', [
                'active' => $active,
                'default_ranking' => $defaultRanking,
            ]);

            return $this->describe([
                'active' => $active ? '1' : '0',
                'default_ranking' => $defaultRanking,
            ]);
        }, 'Could not lock Rankings Settings.');
    }

    private function describe(array $stored): array
    {
        $revision = is_file($this->xmlPath) ? hash_file('sha256', $this->xmlPath) : hash('sha256', '');
        return [
            'active' => (($stored['active'] ?? '1') === '1'),
            'default_ranking' => is_string($stored['default_ranking'] ?? null) ? trim($stored['default_ranking']) : '',
            'revision' => $revision,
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

            $storedActive = isset($xml->active) ? (string)$xml->active : '1';
            $storedDefault = isset($xml->default_ranking) ? (string)$xml->default_ranking : '';

            return [
                'active' => $storedActive,
                'default_ranking' => $storedDefault,
            ];
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($before);
        }
    }
}

