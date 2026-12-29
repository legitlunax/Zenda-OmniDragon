<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Config;

/**
 * Webshop module configuration: one vocabulary, one file, one reader.
 *
 * The Webshop used to keep its own copy of the settings list in the AdminCP
 * workspace and a second copy in the runtime service, and the runtime copy
 * pointed at a path that does not exist. Every reader now resolves the same
 * file through this class, so a value saved in AdminCP is the value the store
 * actually uses.
 *
 * Currency definitions belong to Commerce Core. The maker may select an
 * enabled registry currency for its own default pricing, never define one.
 */
final class WebshopSettings
{
    /** @var array<string,string> */
    public const DEFAULTS = [
        'active' => '1',
        'usercp_active' => '1',
        'shop_title' => 'Webshop',
        'shop_banner_text' => 'Welcome to the Webshop! Customize your gear with genuine Season options and fast vault delivery.',
        'items_per_page' => '24',
        'enable_catalog' => '1',
        'enable_packages' => '1',
        'enable_custom_maker' => '1',
        'delivery_vault_mode' => 'smart_auto',
        'require_offline' => '0',
        'disconnect_grace_seconds' => '60',
        'max_orders_per_hour' => '30',
        'idempotency_ttl_minutes' => '15',
        'global_discount_percent' => '0',
        'discount_announcement' => '',
        'highlight_featured' => '1',
        'maker_max_level' => '15',
        'maker_base_price' => '100',
        'maker_currency_code' => '',
        'maker_max_additional' => '28',
        'maker_allow_skill' => '1',
        'maker_allow_luck' => '1',
        'maker_max_exc' => '6',
        'maker_allow_ancient' => '1',
        'maker_allow_harmony' => '1',
        'maker_allow_option380' => '1',
        'maker_max_sockets' => '5',
        'maker_pricing_level' => '15',
        'maker_pricing_additional' => '20',
        'maker_pricing_skill' => '50',
        'maker_pricing_luck' => '75',
        'maker_pricing_exc' => '100',
        'maker_pricing_ancient_tier1' => '200',
        'maker_pricing_ancient_tier2' => '350',
        'maker_pricing_harmony' => '150',
        'maker_pricing_option380' => '180',
        'maker_pricing_socket' => '120',
    ];

    /** @var array<string,array{min:int,max:int}> Numeric settings bounded on save. */
    public const NUMERIC = [
        'items_per_page' => ['min' => 6, 'max' => 100],
        'disconnect_grace_seconds' => ['min' => 0, 'max' => 3600],
        'max_orders_per_hour' => ['min' => 1, 'max' => 1000],
        'idempotency_ttl_minutes' => ['min' => 1, 'max' => 1440],
        'global_discount_percent' => ['min' => 0, 'max' => 90],
        'maker_max_level' => ['min' => 0, 'max' => 15],
        'maker_base_price' => ['min' => 1, 'max' => 2000000000],
        'maker_max_additional' => ['min' => 0, 'max' => 28],
        'maker_max_exc' => ['min' => 0, 'max' => 6],
        'maker_max_sockets' => ['min' => 0, 'max' => 5],
        'maker_pricing_level' => ['min' => 0, 'max' => 1000000],
        'maker_pricing_additional' => ['min' => 0, 'max' => 1000000],
        'maker_pricing_skill' => ['min' => 0, 'max' => 1000000],
        'maker_pricing_luck' => ['min' => 0, 'max' => 1000000],
        'maker_pricing_exc' => ['min' => 0, 'max' => 1000000],
        'maker_pricing_ancient_tier1' => ['min' => 0, 'max' => 1000000],
        'maker_pricing_ancient_tier2' => ['min' => 0, 'max' => 1000000],
        'maker_pricing_harmony' => ['min' => 0, 'max' => 1000000],
        'maker_pricing_option380' => ['min' => 0, 'max' => 1000000],
        'maker_pricing_socket' => ['min' => 0, 'max' => 1000000],
    ];

    /** @var list<string> Settings stored as an on/off switch. */
    public const BOOLEAN = [
        'active', 'usercp_active', 'enable_catalog', 'enable_packages', 'enable_custom_maker', 'highlight_featured',
        'require_offline', 'maker_allow_skill', 'maker_allow_luck', 'maker_allow_ancient',
        'maker_allow_harmony', 'maker_allow_option380',
    ];

    /** @return array<string,string> */
    public static function defaults(): array
    {
        return self::DEFAULTS;
    }

    /**
     * Absolute path of the Webshop module configuration file.
     *
 * The file lives with the other module configuration inside the install's
     * `includes` tree; the runtime previously looked one level too high and
 * therefore never read the saved values.
     */
    public static function path(string $root = ''): string
    {
        $root = rtrim($root, '/\\');
        if ($root === '') {
            // The SDK configuration lives in <install>/includes/backend/src/Commerce/Config, so the
            // install root is five levels above this directory.
            $root = dirname(__DIR__, 5);
        }
        return $root . '/includes/config/modules/webshop.xml';
    }

    /**
     * Stored settings merged over the defaults.
     *
     * Unknown XML nodes are ignored, so a configuration file written by an
     * older release (or carrying values the Webshop no longer owns, such as
     * the retired currency selector) cannot reintroduce obsolete settings.
     *
     * @return array<string,string>
     */
    public static function read(string $path): array
    {
        $settings = self::DEFAULTS;
        if (!is_file($path)) {
            return $settings;
        }
        $xml = @simplexml_load_file($path);
        if ($xml === false) {
            return $settings;
        }
        foreach ($settings as $key => $default) {
            if (isset($xml->{$key})) {
                $settings[$key] = (string)$xml->{$key};
            }
        }
        return $settings;
    }

    /**
     * Persist settings, keeping the existing XML format so installed modules
     * keep reading it unchanged.
     *
     * @param array<string,string> $settings
     */
    public static function write(string $path, array $settings): void
    {
        $xml = "<?xml version=\"1.0\" encoding=\"utf-8\"?>\n<settings>\n";
        foreach ($settings as $key => $value) {
            $xml .= "\t<" . $key . ">" . htmlspecialchars((string)$value, ENT_XML1, 'UTF-8') . "</" . $key . ">\n";
        }
        $xml .= "</settings>\n";
        if (file_put_contents($path, $xml, LOCK_EX) === false) {
            throw new \DomainException('The Webshop configuration could not be saved.');
        }
    }
}
