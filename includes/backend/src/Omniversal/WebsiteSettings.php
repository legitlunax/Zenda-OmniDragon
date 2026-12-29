<?php
declare(strict_types=1);

namespace WebEngine\Backend\Omniversal;

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Support\Logger;

/**
 * File-backed general website configuration service.
 * Enforces single write ownership, optimistic concurrency locking, OWASP credential minimization, and audit logging.
 */
final class WebsiteSettings implements WebsiteSettingsInterface
{
    private Repository $config;
    private Logger $logger;

    public function __construct(Repository $config, Logger $logger)
    {
        $this->config = $config;
        $this->logger = $logger;
    }

    public function snapshot(): array
    {
        $this->config->forget('webengine');
        $stored = $this->config->json('webengine');
        $legacy = $this->config->legacy();

        return [
            'system_active' => (bool)($legacy['system_active'] ?? true),
            'website_template' => (string)($legacy['website_template'] ?? 'default'),
            'language_default' => (string)($legacy['language_default'] ?? 'en'),
            'language_auto_detect' => (bool)($legacy['language_auto_detect'] ?? true),
            'language_switch_active' => (bool)($legacy['language_switch_active'] ?? true),
            'maintenance_page' => (string)($legacy['maintenance_page'] ?? ''),
            'server_name' => (string)($legacy['server_name'] ?? ''),
            'website_logo_url' => (string)($legacy['website_logo_url'] ?? ''),
            'website_title' => (string)($legacy['website_title'] ?? ''),
            'website_meta_description' => (string)($legacy['website_meta_description'] ?? ''),
            'website_meta_keywords' => (string)($legacy['website_meta_keywords'] ?? ''),
            'website_public_url' => (string)($legacy['website_public_url'] ?? ''),
            'website_social_image' => (string)($legacy['website_social_image'] ?? ''),
            'website_forum_link' => (string)($legacy['website_forum_link'] ?? ''),
            'social_link_facebook' => (string)($legacy['social_link_facebook'] ?? ''),
            'social_link_instagram' => (string)($legacy['social_link_instagram'] ?? ''),
            'social_link_discord' => (string)($legacy['social_link_discord'] ?? ''),
            'community_chat_enabled' => (bool)($legacy['community_chat_enabled'] ?? false),
            'community_chat_server' => (string)($legacy['community_chat_server'] ?? ''),
            'community_chat_channel' => (string)($legacy['community_chat_channel'] ?? ''),
            'server_info_season' => (string)($legacy['server_info_season'] ?? ''),
            'server_info_exp' => (string)($legacy['server_info_exp'] ?? ''),
            'server_info_masterexp' => (string)($legacy['server_info_masterexp'] ?? ''),
            'server_info_drop' => (string)($legacy['server_info_drop'] ?? ''),
            'maximum_online' => isset($legacy['maximum_online']) && $legacy['maximum_online'] !== '' ? (int)$legacy['maximum_online'] : null,
            'template_color_scheme' => (string)($legacy['template_color_scheme'] ?? 'blue'),
            'ip_game_server' => (string)($legacy['ip_game_server'] ?? '127.0.0.1'),
            'port_game_server' => (int)($legacy['port_game_server'] ?? 55901),
            'username_min_len' => (int)($legacy['username_min_len'] ?? 4),
            'username_max_len' => (int)($legacy['username_max_len'] ?? 10),
            'password_min_len' => (int)($legacy['password_min_len'] ?? 4),
            'password_max_len' => (int)($legacy['password_max_len'] ?? 10),
            'player_profiles' => (bool)($legacy['player_profiles'] ?? true),
            'guild_profiles' => (bool)($legacy['guild_profiles'] ?? true),
            'plugins_system_enable' => (bool)($legacy['plugins_system_enable'] ?? true),
            'ip_block_system_enable' => (bool)($legacy['ip_block_system_enable'] ?? true),
            'cron_api' => (bool)($legacy['cron_api'] ?? false),
            'cron_api_key_configured' => !empty($legacy['cron_api_key']),
            'error_reporting' => (bool)($legacy['error_reporting'] ?? false),
            'language_debug' => (bool)($legacy['language_debug'] ?? false),
            'revision' => Repository::revisionOf($stored),
        ];
    }

    public function replace(array $values, string $revision, string $actor): array
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/D', $revision)) {
            throw new \DomainException('Invalid configuration revision token.');
        }

        $currentLegacy = $this->config->legacy();

        // System availability & maintenance
        $systemActive = isset($values['system_active']) ? (bool)$values['system_active'] : (bool)($currentLegacy['system_active'] ?? true);
        $maintenancePage = $this->validateUrl((string)($values['maintenance_page'] ?? $currentLegacy['maintenance_page'] ?? ''), 'Maintenance URL', true);

        // Appearance & language
        $websiteTemplate = $this->validateString((string)($values['website_template'] ?? $currentLegacy['website_template'] ?? 'default'), 'Installed template', 100, true);
        $languageDefault = $this->validateString((string)($values['language_default'] ?? $currentLegacy['language_default'] ?? 'en'), 'Configured language', 50, true);
        $languageAutoDetect = isset($values['language_auto_detect']) ? (bool)$values['language_auto_detect'] : (bool)($currentLegacy['language_auto_detect'] ?? true);
        $languageSwitchActive = isset($values['language_switch_active']) ? (bool)$values['language_switch_active'] : (bool)($currentLegacy['language_switch_active'] ?? true);
        $templateColorScheme = $this->validateString((string)($values['template_color_scheme'] ?? $currentLegacy['template_color_scheme'] ?? 'blue'), 'Default color scheme', 50, true);

        // Identity & sharing
        $serverName = $this->validateString((string)($values['server_name'] ?? $currentLegacy['server_name'] ?? ''), 'Server name', 100, true);
        $websiteLogoUrl = $this->validateUrl((string)($values['website_logo_url'] ?? $currentLegacy['website_logo_url'] ?? ''), 'Website logo URL', false);
        $websiteTitle = $this->validateString((string)($values['website_title'] ?? $currentLegacy['website_title'] ?? ''), 'Browser page title', 200, true);
        $websiteMetaDesc = $this->validateString((string)($values['website_meta_description'] ?? $currentLegacy['website_meta_description'] ?? ''), 'Search description', 1000, false);
        $websiteMetaKeywords = $this->validateString((string)($values['website_meta_keywords'] ?? $currentLegacy['website_meta_keywords'] ?? ''), 'Legacy search keywords', 1000, false);
        $websitePublicUrl = $this->validateUrl((string)($values['website_public_url'] ?? $currentLegacy['website_public_url'] ?? ''), 'Public website URL', false);
        $websiteSocialImage = $this->validateUrl((string)($values['website_social_image'] ?? $currentLegacy['website_social_image'] ?? ''), 'Sharing preview image', false);
        $websiteForumLink = $this->validateUrl((string)($values['website_forum_link'] ?? $currentLegacy['website_forum_link'] ?? ''), 'Forum or community URL', false);

        // Community & chat
        $socialFacebook = $this->validateUrl((string)($values['social_link_facebook'] ?? $currentLegacy['social_link_facebook'] ?? ''), 'Facebook page', false);
        $socialInstagram = $this->validateUrl((string)($values['social_link_instagram'] ?? $currentLegacy['social_link_instagram'] ?? ''), 'Instagram profile', false);
        $socialDiscord = $this->validateUrl((string)($values['social_link_discord'] ?? $currentLegacy['social_link_discord'] ?? ''), 'Discord invitation', false);
        $communityChatEnabled = isset($values['community_chat_enabled']) ? (bool)$values['community_chat_enabled'] : (bool)($currentLegacy['community_chat_enabled'] ?? false);
        $communityChatServer = trim((string)($values['community_chat_server'] ?? $currentLegacy['community_chat_server'] ?? ''));
        $communityChatChannel = trim((string)($values['community_chat_channel'] ?? $currentLegacy['community_chat_channel'] ?? ''));

        if ($communityChatServer !== '' && !preg_match('/^[0-9]{15,22}$/D', $communityChatServer)) {
            throw new \DomainException('Discord IDs must contain 15-22 digits.');
        }
        if ($communityChatChannel !== '' && !preg_match('/^[0-9]{15,22}$/D', $communityChatChannel)) {
            throw new \DomainException('Discord IDs must contain 15-22 digits.');
        }
        if ($communityChatEnabled && ($communityChatServer === '' || $communityChatChannel === '')) {
            throw new \DomainException('Community chat needs a server and channel ID.');
        }

        // Server info & rates
        $season = $this->validateString((string)($values['server_info_season'] ?? $currentLegacy['server_info_season'] ?? ''), 'Season label', 100, false);
        $exp = $this->validateString((string)($values['server_info_exp'] ?? $currentLegacy['server_info_exp'] ?? ''), 'Experience rate', 100, false);
        $masterExp = $this->validateString((string)($values['server_info_masterexp'] ?? $currentLegacy['server_info_masterexp'] ?? ''), 'Master experience rate', 100, false);
        $drop = $this->validateString((string)($values['server_info_drop'] ?? $currentLegacy['server_info_drop'] ?? ''), 'Drop rate', 100, false);

        $maximumOnline = null;
        $rawMaxOnline = array_key_exists('maximum_online', $values) ? $values['maximum_online'] : ($currentLegacy['maximum_online'] ?? null);
        if ($rawMaxOnline !== '' && $rawMaxOnline !== null) {
            $val = (int)$rawMaxOnline;
            if ($val < 1 || $val > 2100000000) {
                throw new \DomainException('Maximum online players must be a number between 1 and 2100000000.');
            }
            $maximumOnline = $val;
        }

        // Game server connection
        $ipGameServer = trim((string)($values['ip_game_server'] ?? $currentLegacy['ip_game_server'] ?? '127.0.0.1'));
        if (!filter_var($ipGameServer, FILTER_VALIDATE_IP) && !filter_var($ipGameServer, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            throw new \DomainException('Game server host must be an IP address or hostname.');
        }
        $portGameServer = (int)($values['port_game_server'] ?? $currentLegacy['port_game_server'] ?? 55901);
        if ($portGameServer < 1 || $portGameServer > 65535) {
            throw new \DomainException('Game server port must be between 1 and 65535.');
        }

        // Account limits
        $userMinLen = (int)($values['username_min_len'] ?? $currentLegacy['username_min_len'] ?? 4);
        $userMaxLen = (int)($values['username_max_len'] ?? $currentLegacy['username_max_len'] ?? 10);
        if ($userMinLen < 1 || $userMinLen > 10 || $userMaxLen < 1 || $userMaxLen > 10) {
            throw new \DomainException('Username lengths must be between 1 and 10 characters.');
        }
        if ($userMinLen > $userMaxLen) {
            throw new \DomainException('Minimum account lengths cannot exceed their maximums.');
        }

        $passMinLen = (int)($values['password_min_len'] ?? $currentLegacy['password_min_len'] ?? 4);
        $passMaxLen = (int)($values['password_max_len'] ?? $currentLegacy['password_max_len'] ?? 10);
        if ($passMinLen < 1 || $passMinLen > 32 || $passMaxLen < 1 || $passMaxLen > 32) {
            throw new \DomainException('Password lengths must be between 1 and 32 characters.');
        }
        if ($passMinLen > $passMaxLen) {
            throw new \DomainException('Minimum account lengths cannot exceed their maximums.');
        }

        // Profiles & subsystems
        $playerProfiles = isset($values['player_profiles']) ? (bool)$values['player_profiles'] : (bool)($currentLegacy['player_profiles'] ?? true);
        $guildProfiles = isset($values['guild_profiles']) ? (bool)$values['guild_profiles'] : (bool)($currentLegacy['guild_profiles'] ?? true);
        $pluginsEnable = isset($values['plugins_system_enable']) ? (bool)$values['plugins_system_enable'] : (bool)($currentLegacy['plugins_system_enable'] ?? true);
        $ipBlockEnable = isset($values['ip_block_system_enable']) ? (bool)$values['ip_block_system_enable'] : (bool)($currentLegacy['ip_block_system_enable'] ?? true);

        // Cron & secrets
        $cronApi = isset($values['cron_api']) ? (bool)$values['cron_api'] : (bool)($currentLegacy['cron_api'] ?? false);
        $clearCronKey = !empty($values['cron_api_key_clear']);
        $newCronKey = isset($values['cron_api_key']) && is_string($values['cron_api_key']) ? trim($values['cron_api_key']) : '';
        if (strlen($newCronKey) > 128) {
            throw new \DomainException('Cron API key cannot exceed 128 characters.');
        }

        $keyWasUpdated = false;
        $cronKeyToSet = null;
        if ($clearCronKey) {
            $cronKeyToSet = '';
            $keyWasUpdated = true;
        } elseif ($newCronKey !== '') {
            $cronKeyToSet = $newCronKey;
            $keyWasUpdated = true;
        }

        $effectiveCronKey = $cronKeyToSet ?? ($currentLegacy['cron_api_key'] ?? '');
        if ($cronApi && $effectiveCronKey === '') {
            throw new \DomainException('An enabled cron endpoint requires an API key.');
        }

        // Diagnostics
        $errorReporting = isset($values['error_reporting']) ? (bool)$values['error_reporting'] : (bool)($currentLegacy['error_reporting'] ?? false);
        $languageDebug = isset($values['language_debug']) ? (bool)$values['language_debug'] : (bool)($currentLegacy['language_debug'] ?? false);

        $changes = [
            'system_active' => $systemActive,
            'maintenance_page' => $maintenancePage,
            'website_template' => $websiteTemplate,
            'language_default' => $languageDefault,
            'language_auto_detect' => $languageAutoDetect,
            'language_switch_active' => $languageSwitchActive,
            'template_color_scheme' => $templateColorScheme,
            'server_name' => $serverName,
            'website_logo_url' => $websiteLogoUrl,
            'website_title' => $websiteTitle,
            'website_meta_description' => $websiteMetaDesc,
            'website_meta_keywords' => $websiteMetaKeywords,
            'website_public_url' => $websitePublicUrl,
            'website_social_image' => $websiteSocialImage,
            'website_forum_link' => $websiteForumLink,
            'social_link_facebook' => $socialFacebook,
            'social_link_instagram' => $socialInstagram,
            'social_link_discord' => $socialDiscord,
            'community_chat_enabled' => $communityChatEnabled,
            'community_chat_server' => $communityChatServer,
            'community_chat_channel' => $communityChatChannel,
            'server_info_season' => $season,
            'server_info_exp' => $exp,
            'server_info_masterexp' => $masterExp,
            'server_info_drop' => $drop,
            'maximum_online' => $maximumOnline,
            'ip_game_server' => $ipGameServer,
            'port_game_server' => $portGameServer,
            'username_min_len' => $userMinLen,
            'username_max_len' => $userMaxLen,
            'password_min_len' => $passMinLen,
            'password_max_len' => $passMaxLen,
            'player_profiles' => $playerProfiles,
            'guild_profiles' => $guildProfiles,
            'plugins_system_enable' => $pluginsEnable,
            'ip_block_system_enable' => $ipBlockEnable,
            'cron_api' => $cronApi,
            'error_reporting' => $errorReporting,
            'language_debug' => $languageDebug,
        ];

        if ($cronKeyToSet !== null) {
            $changes['cron_api_key'] = $cronKeyToSet;
        }

        $this->config->patchLegacy($changes, $revision);

        $auditPayload = $changes;
        unset($auditPayload['cron_api_key']);
        $auditPayload['cron_api_key_updated'] = $keyWasUpdated;

        $this->logger->audit('website.settings', $actor, 'website', $auditPayload);

        return $this->snapshot();
    }

    private function validateString(string $val, string $label, int $max, bool $required): string
    {
        $val = trim($val);
        if ($required && $val === '') {
            throw new \DomainException($label . ' is required.');
        }
        if (strlen($val) > $max) {
            throw new \DomainException($label . ' cannot exceed ' . $max . ' characters.');
        }
        return $val;
    }

    private function validateUrl(string $url, string $label, bool $required): string
    {
        $url = trim($url);
        if ($url === '') {
            if ($required) {
                throw new \DomainException($label . ' is required.');
            }
            return '';
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new \DomainException($label . ' must be a complete HTTP or HTTPS URL without login details.');
        }

        $parts = parse_url($url);
        if (!is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new \DomainException($label . ' must be a complete HTTP or HTTPS URL without login details.');
        }

        if (preg_match('/[\x00-\x20\x7f]/', $url)) {
            throw new \DomainException($label . ' contains invalid characters.');
        }

        return $url;
    }
}
