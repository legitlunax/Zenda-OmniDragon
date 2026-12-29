<?php
declare(strict_types=1);

namespace WebEngine\Backend\Omniversal;

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Config\FileUpdate;
use WebEngine\Backend\Support\Logger;

/**
 * File-backed email delivery configuration service.
 * Enforces single write ownership, optimistic concurrency locking, credential protection, and audit logging.
 */
final class EmailSettings implements EmailSettingsInterface
{
    private const DEFAULTS = [
        'active' => '0',
        'send_from' => '',
        'send_name' => '',
        'smtp_active' => '0',
        'smtp_host' => '',
        'smtp_port' => '587',
        'smtp_user' => '',
        'smtp_pass' => '',
    ];

    private Repository $config;
    private Logger $logger;
    private string $xmlPath;

    public function __construct(Repository $config, Logger $logger, ?string $xmlPath = null)
    {
        $this->config = $config;
        $this->logger = $logger;
        $this->xmlPath = $xmlPath ?? (dirname(__DIR__, 4) . '/includes/config/email.xml');
    }

    public function snapshot(): array
    {
        $this->config->forget('email');
        $raw = $this->readRaw();
        return $this->describe($raw);
    }

    public function replace(
        bool $active,
        string $sendFrom,
        string $sendName,
        bool $smtpActive,
        string $smtpHost,
        int $smtpPort,
        string $smtpUser,
        ?string $smtpPass,
        bool $clearPass,
        string $revision,
        string $actor
    ): array {
        if ($smtpPort < 1 || $smtpPort > 65535) {
            throw new \DomainException('SMTP port must be an integer between 1 and 65535.');
        }

        $sendFrom = trim($sendFrom);
        if ($sendFrom !== '' && !filter_var($sendFrom, FILTER_VALIDATE_EMAIL)) {
            throw new \DomainException('Sender email must be a valid email address.');
        }

        $file = new FileUpdate($this->xmlPath);
        return $file->withinLock(function (FileUpdate $file) use ($active, $sendFrom, $sendName, $smtpActive, $smtpHost, $smtpPort, $smtpUser, $smtpPass, $clearPass, $revision, $actor) {
            $current = $this->readRaw();
            Repository::assertRevision($current, $revision);

            $finalPass = $current['smtp_pass'] ?? '';
            if ($clearPass) {
                $finalPass = '';
            } elseif ($smtpPass !== null && $smtpPass !== '') {
                $finalPass = $smtpPass;
            }

            $newStored = [
                'active' => $active ? '1' : '0',
                'send_from' => $sendFrom,
                'send_name' => trim($sendName),
                'smtp_active' => $smtpActive ? '1' : '0',
                'smtp_host' => trim($smtpHost),
                'smtp_port' => (string)$smtpPort,
                'smtp_user' => trim($smtpUser),
                'smtp_pass' => $finalPass,
            ];

            $this->writeRaw($newStored, $file);
            $this->config->forget('email');
            $this->logger->audit('email.settings', $actor, 'email', [
                'active' => $active,
                'send_from' => $sendFrom,
                'send_name' => trim($sendName),
                'smtp_active' => $smtpActive,
                'smtp_host' => trim($smtpHost),
                'smtp_port' => $smtpPort,
                'smtp_pass_updated' => ($clearPass || ($smtpPass !== null && $smtpPass !== '')),
            ]);

            return $this->describe($newStored);
        }, 'Could not lock email configuration file.', 'Cannot create configuration directory.');
    }

    private function describe(array $stored): array
    {
        return [
            'active' => (($stored['active'] ?? '0') === '1'),
            'send_from' => (string)($stored['send_from'] ?? ''),
            'send_name' => (string)($stored['send_name'] ?? ''),
            'smtp_active' => (($stored['smtp_active'] ?? '0') === '1'),
            'smtp_host' => (string)($stored['smtp_host'] ?? ''),
            'smtp_port' => (int)($stored['smtp_port'] ?? 587),
            'smtp_user' => (string)($stored['smtp_user'] ?? ''),
            'smtp_pass_configured' => !empty($stored['smtp_pass']),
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
            foreach (array_keys(self::DEFAULTS) as $key) {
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
        $existingXml = null;
        if (is_file($this->xmlPath)) {
            $raw = file_get_contents($this->xmlPath);
            if ($raw !== false && stripos($raw, '<!DOCTYPE') === false && stripos($raw, '<!ENTITY') === false) {
                $before = libxml_use_internal_errors(true);
                try {
                    $parsed = simplexml_load_string($raw, 'SimpleXMLElement', LIBXML_NONET);
                    if ($parsed !== false) {
                        $existingXml = $parsed;
                    }
                } finally {
                    libxml_clear_errors();
                    libxml_use_internal_errors($before);
                }
            }
        }

        if ($existingXml === null) {
            $existingXml = new \SimpleXMLElement("<?xml version=\"1.0\" encoding=\"ISO-8859-1\"?>\n<settings>\n</settings>\n");
        }

        // Update top-level setting nodes
        foreach ($data as $key => $val) {
            unset($existingXml->$key);
            $existingXml->addChild($key, htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8'));
        }

        $contents = $existingXml->asXML();
        if ($contents === false) {
            throw new \RuntimeException('Could not format email configuration XML.');
        }

        $file->replace($contents, '.email-config-', 'Could not write temporary email configuration.', 'Could not replace email configuration file.', true);
    }
}
