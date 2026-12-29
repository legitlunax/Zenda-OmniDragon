<?php
declare(strict_types=1);

namespace WebEngine\Backend\Commerce\Admin;

use WebEngine\Backend\Commerce\Config\WebshopSettings;

/**
 * Webshop administration owned by Commerce Core.
 *
 * The AdminCP page used to carry its own permission handling, validation and
 * action dispatch inline. Everything that decides *what happens* now lives here,
 * next to the services it drives, so it is unit-testable without a browser and
 * cannot drift from the domain rules. The page only renders what view() returns.
 *
 * @author Gonzalo Ciocca <gonzalo.ciocca@hotmail.com>
 */
final class WebshopWorkspace
{
    // The rule for an irreversible action is declared once, so every screen
    // that deletes something asks for the same confirmation.
    use \WebEngine\Backend\Commerce\Maintenance\ConfirmsIrreversibleActions;

    private const TABS = ['overview', 'categories', 'items', 'maker', 'packages', 'orders', 'settings'];

    /** @var object Commerce Core bootstrap facade. */
    private $core;

    public function __construct($core)
    {
        $this->core = $core;
    }

    public static function tab($value): string
    {
        $value = is_string($value) ? $value : '';
        return in_array($value, self::TABS, true) ? $value : 'overview';
    }

    /** Install root for the Webshop module configuration. */
    private function coreRoot(): string
    {
        if (is_object($this->core) && method_exists($this->core, 'root')) {
            return rtrim((string)$this->core->root(), '/\\');
        }
        throw new \DomainException('Commerce Core install root is unavailable.');
    }

    public static function integer($value, string $label, int $minimum = 1, int $maximum = PHP_INT_MAX): int
    {
        if (is_string($value)) {
            $value = trim($value);
        }
        if ((!is_int($value) && !is_string($value) && !is_float($value)) || $value === ''
            || !preg_match('/^(?:0|[1-9][0-9]{0,18})$/D', (string)$value)) {
            throw new \DomainException($label . ' must be a whole number.');
        }
        $text = (string)$value;
        $ceiling = (string)$maximum;
        // Compare before casting: an overflowing integer string can saturate
        // at PHP_INT_MAX and otherwise pass the maximum check.
        if ($maximum < 0 || strlen($text) > strlen($ceiling)
            || (strlen($text) === strlen($ceiling) && strcmp($text, $ceiling) > 0)
            || (int)$text < $minimum) {
            throw new \DomainException($label . ' must be between ' . $minimum . ' and ' . $maximum . '.');
        }
        return (int)$text;
    }

    public static function boolean($value, string $label): bool
    {
        $normalized = is_string($value) ? trim($value) : $value;
        if ($normalized === true || $normalized === 1 || $normalized === '1') {
            return true;
        }
        if ($normalized === false || $normalized === 0 || $normalized === '0' || $normalized === null || $normalized === '') {
            return false;
        }
        throw new \DomainException($label . ' must be enabled or disabled.');
    }

    public static function text($value, string $label, int $maximum, bool $required = false): string
    {
        if (!is_string($value) || preg_match('/[\x00-\x1f\x7f]/', $value)) {
            throw new \DomainException('Invalid ' . $label . '.');
        }
        $text = trim($value);
        if ($required && $text === '') {
            throw new \DomainException($label . ' is required.');
        }
        if (strlen($text) > $maximum) {
            throw new \DomainException($label . ' must be ' . $maximum . ' characters or fewer.');
        }
        return $text;
    }

    /**
     * Stored settings merged over defaults. Currencies stay empty unless saved,
     * so an unsaved store resolves them from the backend instead of a literal.
     *
     * @return array<string,string>
     */
    public function settings(): array
    {
        return WebshopSettings::read($this->settingsPath());
    }

    /** Absolute path of the Webshop module configuration file. */
    private function settingsPath(): string
    {
        return WebshopSettings::path($this->coreRoot());
    }

    /**
     * Persist settings, keeping every known key and preserving the existing XML
     * format so installed modules keep reading it unchanged.
     *
     * @param array<string,mixed> $data
     */
    public function saveSettings(array $data): void
    {
        $current = $this->settings();
        foreach ($current as $key => $previous) {
            if (!array_key_exists($key, $data)) {
                continue;
            }
            $value = $data[$key];
            if (isset(WebshopSettings::NUMERIC[$key])) {
                $bounds = WebshopSettings::NUMERIC[$key];
                $current[$key] = (string)self::integer($value, ucfirst(str_replace('_', ' ', $key)), $bounds['min'], $bounds['max']);
                continue;
            }
            if (in_array($key, WebshopSettings::BOOLEAN, true)) {
                $current[$key] = self::boolean($value, ucfirst(str_replace('_', ' ', $key))) ? '1' : '0';
                continue;
            }
            $current[$key] = (string)$value;
        }

        WebshopSettings::write($this->settingsPath(), $current);
    }

    /**
     * Validate and normalize the general settings form.
     *
     * @param array<string,mixed> $input
     * @return array<string,string>
     */
    public function extractSettings(array $input): array
    {
        $vaultMode = is_string($input['delivery_vault_mode'] ?? null) ? $input['delivery_vault_mode'] : '';
        if (!in_array($vaultMode, ['smart_auto', 'active_only'], true)) {
            throw new \DomainException('Choose an available vault delivery strategy.');
        }

        return [
            'active' => self::boolean($input['active'] ?? '0', 'Webshop active') ? '1' : '0',
            'usercp_active' => self::boolean($input['usercp_active'] ?? '0', 'UserCP active') ? '1' : '0',
            'shop_title' => self::text($input['shop_title'] ?? '', 'Shop title', 120),
            'shop_banner_text' => self::text($input['shop_banner_text'] ?? '', 'Shop banner text', 500),
            'enable_packages' => self::boolean($input['enable_packages'] ?? '0', 'Enable packages') ? '1' : '0',
            'enable_catalog' => self::boolean($input['enable_catalog'] ?? '1', 'Enable item catalog') ? '1' : '0',
            'enable_custom_maker' => self::boolean($input['enable_custom_maker'] ?? '0', 'Enable custom maker') ? '1' : '0',
            'delivery_vault_mode' => $vaultMode,
            'require_offline' => self::boolean($input['require_offline'] ?? '0', 'Require offline') ? '1' : '0',
            'highlight_featured' => self::boolean($input['highlight_featured'] ?? '0', 'Highlight featured') ? '1' : '0',
            'discount_announcement' => self::text($input['discount_announcement'] ?? '', 'Discount announcement', 300),
            'items_per_page' => (string)self::integer($input['items_per_page'] ?? 24, 'Items per page', 6, 100),
            'disconnect_grace_seconds' => (string)self::integer($input['disconnect_grace_seconds'] ?? 60, 'Disconnect grace seconds', 0, 3600),
            'max_orders_per_hour' => (string)self::integer($input['max_orders_per_hour'] ?? 30, 'Max orders per hour', 1, 1000),
            'idempotency_ttl_minutes' => (string)self::integer($input['idempotency_ttl_minutes'] ?? 15, 'Idempotency TTL minutes', 1, 1440),
            'global_discount_percent' => (string)self::integer($input['global_discount_percent'] ?? 0, 'Global discount percent', 0, 90),
            'maker_max_level' => (string)self::integer($input['maker_max_level'] ?? 15, 'Maker max level', 0, 15),
            'maker_max_additional' => (string)self::integer($input['maker_max_additional'] ?? 28, 'Maker max additional', 0, 28),
            'maker_allow_skill' => self::boolean($input['maker_allow_skill'] ?? '0', 'Maker allow skill') ? '1' : '0',
            'maker_allow_luck' => self::boolean($input['maker_allow_luck'] ?? '0', 'Maker allow luck') ? '1' : '0',
            'maker_max_exc' => (string)self::integer($input['maker_max_exc'] ?? 6, 'Maker max exc options', 0, 6),
            'maker_allow_ancient' => self::boolean($input['maker_allow_ancient'] ?? '0', 'Maker allow ancient') ? '1' : '0',
            'maker_allow_harmony' => self::boolean($input['maker_allow_harmony'] ?? '0', 'Maker allow harmony') ? '1' : '0',
            'maker_allow_option380' => self::boolean($input['maker_allow_option380'] ?? '0', 'Maker allow option 380') ? '1' : '0',
            'maker_max_sockets' => (string)self::integer($input['maker_max_sockets'] ?? 5, 'Maker max sockets', 0, 5),
            'maker_pricing_level' => (string)self::integer($input['maker_pricing_level'] ?? 15, 'Pricing level weight', 0, 1000000),
            'maker_pricing_additional' => (string)self::integer($input['maker_pricing_additional'] ?? 20, 'Pricing additional weight', 0, 1000000),
            'maker_pricing_skill' => (string)self::integer($input['maker_pricing_skill'] ?? 50, 'Pricing skill weight', 0, 1000000),
            'maker_pricing_luck' => (string)self::integer($input['maker_pricing_luck'] ?? 75, 'Pricing luck weight', 0, 1000000),
            'maker_pricing_exc' => (string)self::integer($input['maker_pricing_exc'] ?? 100, 'Pricing excellent weight', 0, 1000000),
            'maker_pricing_ancient_tier1' => (string)self::integer($input['maker_pricing_ancient_tier1'] ?? 200, 'Pricing ancient tier 1 weight', 0, 1000000),
            'maker_pricing_ancient_tier2' => (string)self::integer($input['maker_pricing_ancient_tier2'] ?? 350, 'Pricing ancient tier 2 weight', 0, 1000000),
            'maker_pricing_harmony' => (string)self::integer($input['maker_pricing_harmony'] ?? 150, 'Pricing harmony weight', 0, 1000000),
            'maker_pricing_option380' => (string)self::integer($input['maker_pricing_option380'] ?? 180, 'Pricing option 380 weight', 0, 1000000),
            'maker_pricing_socket' => (string)self::integer($input['maker_pricing_socket'] ?? 120, 'Pricing socket weight', 0, 1000000),
        ];
    }

    /**
     * Apply one webshop administration action.
     *
     * @param array<string,mixed> $input
     * @return array{action:string,message:string,id?:int}
     */
    public function dispatch(array $input, string $actor, string $ip): array
    {
        $action = (string)($input['webshop_action'] ?? '');
        // Compatibility POSTs must not resurrect the former definition owner.
        if (in_array($action, ['save_item', 'save_package', 'seed_defaults'], true)) {
            throw new \DomainException('Manage product and package definitions in the global Commerce Core catalog. Webshop manages listings only.');
        }
        $catalog = $this->core->webshopCatalog();
        $packages = $this->core->itemPackages();

        switch ($action) {
            case 'save_status':
                $this->saveSettings(['active' => self::boolean($input['active'] ?? '0', 'Webshop status') ? '1' : '0']);
                return ['action' => $action, 'message' => 'Webshop status updated.'];

            case 'save_settings':
                $this->saveSettings($this->extractSettings($input));
                return ['action' => $action, 'message' => 'Webshop general settings, vault policies, and custom maker limits saved successfully.'];

            case 'toggle_package':
                $id = self::integer($input['package_id'] ?? null, 'Package ID');
                $packages->setPackageEnabled($id, self::boolean($input['enabled'] ?? '0', 'Package status'));
                return ['action' => $action, 'id' => $id, 'message' => 'Package #' . $id . ' ' . (self::boolean($input['enabled'] ?? '0', 'Package status') ? 'enabled' : 'disabled') . '.'];

            case 'delete_package':
                $this->requireConfirmation($input, 'Confirm permanent deletion of the package.');
                $id = self::integer($input['package_id'] ?? null, 'Package ID');
                $packages->deletePackage($id);
                return ['action' => $action, 'id' => $id, 'message' => 'Package #' . $id . ' removed.'];

            case 'save_category':
                $id = $catalog->saveCategory($input);
                return ['action' => $action, 'id' => $id, 'message' => 'Webshop category #' . $id . ' saved successfully.'];

            case 'toggle_category':
                $id = self::integer($input['category_id'] ?? null, 'Category ID');
                $enabled = self::boolean($input['enabled'] ?? '0', 'Category status');
                $catalog->toggleCategory($id, $enabled);
                return ['action' => $action, 'id' => $id, 'message' => 'Category #' . $id . ' ' . ($enabled ? 'enabled' : 'disabled') . '.'];

            case 'delete_category':
                $this->requireConfirmation($input, 'Confirm permanent deletion of the category.');
                $id = self::integer($input['category_id'] ?? null, 'Category ID');
                $catalog->deleteCategory($id);
                return ['action' => $action, 'id' => $id, 'message' => 'Category #' . $id . 'deleted.'];

            case 'toggle_item':
                $id = self::integer($input['item_id'] ?? null, 'Item ID');
                $enabled = self::boolean($input['enabled'] ?? '0', 'Item status');
                $catalog->toggleItem($id, $enabled);
                return ['action' => $action, 'id' => $id, 'message' => 'Item #' . $id . ' ' . ($enabled ? 'enabled' : 'disabled') . '.'];

            case 'delete_item':
                $this->requireConfirmation($input, 'Confirm removal of the item from the Webshop catalog.');
                $id = self::integer($input['item_id'] ?? null, 'Item ID');
                $catalog->deleteItem($id);
                return ['action' => $action, 'id' => $id, 'message' => 'Item #' . $id . ' removed from Webshop catalog.'];
        }

        throw new \DomainException('That Webshop action is not recognised.');
    }

    /**
     * Data every Webshop admin tab renders from.
     *
     * @return array<string,mixed>
     */
    public function view(string $tab, array $query = []): array
    {
        $catalog = $this->core->webshopCatalog();
        $settings = $this->settings();
        return [
            'tab' => $tab,
            'settings' => $settings,
            // Currencies belong to Commerce Core. The Webshop only reads the
            // registry the Currencies page maintains.
            'currencies' => $catalog->availableCurrencies(),
            'default_currency' => $catalog->defaultCurrencyCode(),
            'categories' => $catalog->categories(false),
            'stats' => $catalog->stats(),
            'is_active' => in_array($settings['active'] ?? '0', ['1', 1, true], true),
        ];
    }
}
