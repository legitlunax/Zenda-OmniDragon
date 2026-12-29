<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Admin;

use WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver;
use WebEngine\Backend\Commerce\Domain\Items\AncientType;
use WebEngine\Backend\Commerce\Domain\Catalog\PackageMemberPayload;
use WebEngine\Backend\Commerce\Config\WebshopSettings;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\GlobalCatalogSchema as Schema;

/**
 * The global item catalog and packages, administered from inside Commerce Core.
 *
 * This tab owns every sellable item definition on the server. The webshop, the
 * VIP store, community rewards, gift codes and the lottery do not have their
 * own catalog: they list what lives here and set a price.
 *
 * A product is a reusable item configuration. A package combines product
 * references and items of its own. A listing is one channel offering one of
 * them at one price. Nothing here owns a price, and nothing here copies a
 * definition into a second catalogue.
 */
final class GlobalCatalogWorkspace extends FeatureWorkspace
{
    private const TABS = ['products' => 'Products', 'packages' => 'Packages', 'listings' => 'Channel listings'];

    /** The rows one product page holds. */
    private const PAGE_SIZE = 20;

    /**
     * Every column a product stores, and the longest text each one accepts.
     *
     * The editor exposes all of them, because a product save writes all of
     * them: a field the form did not show would be cleared by the save.
     *
     * @var array<string,int>
     */
    private const PRODUCT_FIELDS = [
        'sku' => 64,
        'title' => 120,
        'description' => 500,
        'item_group' => 0,
        'item_index' => 0,
        'item_level' => 0,
        'item_additional' => 0,
        'item_skill' => 0,
        'item_luck' => 0,
        'item_excellent' => 0,
        'item_ancient' => 0,
        'item_harmony' => 0,
        'item_option380' => 0,
        'item_sockets' => 100,
        'item_durability' => 0,
        'class_mask' => 0,
        'min_level' => 0,
        'max_level' => 0,
        'max_additional' => 0,
        'stack_sizes' => 255,
    'min_exc_options' => 0,
    'max_exc_options' => 0,
    'allowed_exc_mask' => 0,
        'is_stackable' => 0,
        'image_key' => 190,
        'allow_skill' => 0,
        'allow_luck' => 0,
        'allow_ancient' => 0,
        'allow_harmony' => 0,
        'allow_option380' => 0,
        'max_sockets' => 0,
        'is_enabled' => 0,
    ];

    /** The item options a deployment may or may not carry. */
    private const ITEM_OPTIONS = ['skill', 'luck', 'excellent', 'additional', 'ancient', 'harmony', 'option380', 'sockets'];

    public static function tabs(): array { return self::TABS; }
    public static function actionKey(): string { return 'catalog_action'; }

    /** Saved maker/profile allowances seed new products, never existing records. */
    public static function productDefaults(array $settings, array $capabilities): array
    {
        $settings += WebshopSettings::defaults();
        $supported = self::supportedOptions($capabilities);
        $defaults = [
            'max_level' => max(0, min(15, (int)$settings['maker_max_level'], (int)($capabilities['max_item_level'] ?? $capabilities['max_level'] ?? 15))),
            // Maker settings use displayed +4 units; catalog products store steps.
            'max_additional' => in_array('additional', $supported, true) ? max(0, min(7, intdiv((int)$settings['maker_max_additional'], 4))) : 0,
            'max_exc_options' => in_array('excellent', $supported, true) ? max(0, min(6, (int)$settings['maker_max_exc'])) : 0,
            'max_sockets' => in_array('sockets', $supported, true) ? max(0, min(5, (int)$settings['maker_max_sockets'])) : 0,
        ];
        foreach (['skill', 'luck', 'ancient', 'harmony', 'option380'] as $option) {
            $defaults['allow_' . $option] = (string)$settings['maker_allow_' . $option] === '1'
                && in_array($option, $supported, true);
        }
        return $defaults;
    }

    /**
     * A whole number from a form.
     *
     * The Commerce Core section owns one rule for identifiers, so a product
     * identifier, a package identifier and a listing identifier are read the
     * same way.
     */
    public static function integer($value, string $label, int $minimum = 1, int $maximum = PHP_INT_MAX): int
    {
        return Workspace::integer($value, $label, $minimum, $maximum);
    }

    public function view(string $tab, array $query = [], array $input = []): array
    {
        // The gateway is resolved behind the same error boundary as every read
        // below it. A catalog that cannot be reached must report the reason,
        // not take the whole AdminCP page down with it.
        $gateway = $this->safely(function () { return $this->api()->catalog(); }, null);
        if (!is_object($gateway)) {
            return [
                'tab' => $tab,
                'tabs' => self::TABS,
                'channels' => [],
                'installed' => false,
                'unavailable' => $this->unavailableMessage(),
            ];
        }
        $data = ['tab' => $tab, 'tabs' => self::TABS, 'channels' => $gateway->channels()];
        $data['installed'] = $this->safely(static function () use ($gateway) { return $gateway->installed(); }, false);
        if (!$data['installed']) {
            $data['unavailable'] = 'The global item catalog is not installed. Apply the Commerce Core migrations on the Setup tab.';
            return $data;
        }
        $data['capabilities'] = $this->capabilities();
        $data['item_choices'] = $this->itemChoices();
        if ($tab === 'products') {
            return $data + $this->productView($gateway, $query, $input);
        }
        if ($tab === 'packages') {
            return $data + $this->packageView($gateway, $query, $input);
        }
        return $data + $this->listingView($gateway, $query);
    }

    public function dispatch(array $input, string $actor, string $ip): array
    {
        $gateway = $this->api()->catalog();
        $action = (string)($input[self::actionKey()] ?? '');
        switch ($action) {
            case 'delete_product':
                $gateway->deleteProduct(self::integer($input['product_id'] ?? null, 'product ID', 1, 2147483647));
                return ['message' => 'Product permanently deleted from the global catalog.'];
            case 'delete_package':
                if (($input['confirm_delete'] ?? '') !== '1') {
                    throw new \DomainException('Confirm permanent deletion before continuing.');
                }
                $gateway->deletePackage(self::integer($input['package_id'] ?? null, 'package ID', 1, 2147483647));
                return ['message' => 'Package permanently deleted. Its underlying products were kept.'];
            case 'save_product':
                $id = isset($input['id']) && $input['id'] !== ''
                    ? self::integer($input['id'], 'product ID', 1, 2147483647) : null;
                $saved = $gateway->saveProduct($this->productInput($input), $id);
                return ['message' => 'Product saved in the global catalog.', 'result' => ['edit' => $saved]];
            case 'product_status':
                $gateway->setProductEnabled(
                    self::integer($input['product_id'] ?? null, 'product ID', 1, 2147483647),
                    $this->enabledFlag($input['enabled'] ?? null, true)
                );
                return ['message' => 'Product availability updated.'];
            case 'save_package':
                // A package form that was cut short by the input limit would
                // save a package with fewer members than the operator wrote,
                // and would save it without saying so. It is refused before
                // anything is read, so nothing is written.
                PackageMemberPayload::assertComplete($input);
                $members = $this->memberInput($input);
                $members = $this->applyMemberAction($members, (string)($input['member_action'] ?? ''));
                $id = isset($input['id']) && $input['id'] !== ''
                    ? self::integer($input['id'], 'package ID', 1, 2147483647) : null;
                $saved = $gateway->savePackage([
                    'code' => $this->text($input['code'] ?? '', 'package code', 64),
                    'name' => $this->text($input['name'] ?? '', 'package name', 120),
                    'description' => $this->optionalText($input['description'] ?? null, 'package description', 500),
                    'is_enabled' => $this->enabledFlag($input['is_enabled'] ?? null, true),
                ], $members, $id);
                return ['message' => 'Package saved in the global catalog.', 'result' => ['edit' => $saved]];
            case 'package_status':
                $gateway->setPackageEnabled(
                    self::integer($input['package_id'] ?? null, 'package ID', 1, 2147483647),
                    $this->enabledFlag($input['enabled'] ?? null, true)
                );
                return ['message' => 'Package availability updated.'];
            case 'save_listing':
                // The form offers one selector; the catalog wants two facts.
                $kind = (string)($input['target_kind'] ?? '');
                $target = (string)($input['target_id'] ?? '');
                if (strpos($target, ':') !== false) {
                    [$kind, $target] = explode(':', $target, 2);
                }
                $gateway->list(
                    (string)($input['channel'] ?? ''),
                    $kind,
                    self::integer($target, 'listing target', 1, 2147483647),
                    (string)($input['currency_code'] ?? ''),
                    (int)($input['price'] ?? 0),
                    [
                        'label' => $this->optionalText($input['label'] ?? null, 'listing label', 120),
                        'description' => $this->optionalText($input['description'] ?? null, 'listing description', 500),
                        'min_tier' => $input['min_tier'] ?? 0,
                        'stock_limit' => $input['stock_limit'] ?? null,
                        'sort_order' => $input['sort_order'] ?? 0,
                        'category_id' => $input['category_id'] ?? null,
                        'pricing_rules' => $input['pricing_rules'] ?? '{}',
                        'is_featured' => $this->enabledFlag($input['is_featured'] ?? null, false),
                        'is_enabled' => $this->enabledFlag($input['is_enabled'] ?? null, true),
                    ]
                );
                return ['message' => 'Listing saved. The item definition stays in the global catalog.'];
            case 'listing_status':
                $gateway->setListingEnabled(
                    self::integer($input['listing_id'] ?? null, 'listing ID', 1, 2147483647),
                    $this->enabledFlag($input['enabled'] ?? null, true)
                );
                return ['message' => 'Listing availability updated.'];
            case 'delete_webshop_listing':
                $gateway->deleteWebshopListing(self::integer($input['listing_id'] ?? null, 'listing ID', 1, 2147483647));
                return ['message' => 'Webshop listing removed. Its catalog definition and purchase history were kept.'];
        }
        throw new \DomainException('Choose a valid catalog action.');
    }

    /**
     * The read-only preview of an unsaved catalogue draft.
     *
     * The editor asks for this while an operator is still typing. It reads
     * the draft with the rules the save uses and renders it with the tooltip
     * service the player sees. It writes nothing, allocates no serial, moves
     * no inventory and charges nobody.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function previewDraft(array $input): array
    {
        $gateway = $this->api()->catalog();
        // The preview answers what the draft would save. A draft that lost
        // members on the way here would preview as fewer members than the
        // operator wrote, so it is refused rather than shown.
        if (strtolower(trim((string)($input['kind'] ?? 'product'))) === 'package') {
            PackageMemberPayload::assertComplete($input);
        }
        return $gateway->previewDraft($this->draftInput($input));
    }

    // ------------------------------------------------------------------ views

    /**
     * The products list and the product editor.
     *
     * @param array<string,mixed> $query
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    private function productView($gateway, array $query, array $input): array
    {
        $filters = $this->productFilters($query);
        $page = $this->safely(
            static function () use ($gateway, $filters): array {
                return $gateway->productPage($filters['filter'], (int)$filters['state']['page'], self::PAGE_SIZE);
            },
            ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => self::PAGE_SIZE, 'pages' => 0]
        );
        $edit = null;
        if (isset($query['edit']) && $query['edit'] !== '') {
            $edit = $this->safely(static function () use ($gateway, $query) {
                return $gateway->product(self::integer($query['edit'], 'product ID', 1, 2147483647));
            }, null);
        }
        $draft = $this->productDraft($input);
        $copySource = null;
        if ($edit === null && isset($query['copy']) && $query['copy'] !== '') {
            $source = $this->safely(static function () use ($gateway, $query) {
                return $gateway->product(self::integer($query['copy'], 'product ID', 1, 2147483647));
            }, null);
            if (is_array($source)) {
                $copySource = (int)$source['id'];
                if ($draft === null) {
                    $draft = array_intersect_key($source, self::PRODUCT_FIELDS);
                    $draft['id'] = '';
                    $draft['sku'] = substr((string)$source['sku'], 0, 49) . '-COPY-' . strtoupper(bin2hex(random_bytes(4)));
                    $draft['title'] = '';
                    $draft['image_key'] = '';
                }
            }
        }
        return [
            'products' => $this->decorateProducts((array)($page['items'] ?? [])),
            'pagination' => [
                'total' => (int)($page['total'] ?? 0),
                'page' => (int)($page['page'] ?? 1),
                'pages' => (int)($page['pages'] ?? 0),
                'per_page' => (int)($page['per_page'] ?? self::PAGE_SIZE),
            ],
            'filters' => $filters['state'],
            'groups' => $this->safely(static function () use ($gateway): array { return $gateway->productGroups(); }, []),
            'edit' => is_array($edit) ? $this->decorateProducts([$edit])[0] : null,
            'draft' => $draft,
            'copy_source' => $copySource,
            'product_defaults' => $this->safely(function (): array {
                return self::productDefaults((new WebshopWorkspace($this->core))->settings(), $this->capabilities());
            }, []),
        ];
    }

    /**
     * The packages list and the package editor.
     *
     * @param array<string,mixed> $query
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    private function packageView($gateway, array $query, array $input): array
    {
        $filters = $this->packageFilters($query);
        $page = $this->safely(
            static function () use ($gateway, $filters): array {
                return $gateway->packagePage($filters['filter'], (int)$filters['state']['page'], self::PAGE_SIZE);
            },
            ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => self::PAGE_SIZE, 'pages' => 0]
        );
        $edit = null;
        if (isset($query['edit']) && $query['edit'] !== '') {
            $edit = $this->safely(static function () use ($gateway, $query) {
                return $gateway->package(self::integer($query['edit'], 'package ID', 1, 2147483647));
            }, null);
        }
        return [
            'packages' => (array)($page['items'] ?? []),
            'pagination' => [
                'total' => (int)($page['total'] ?? 0),
                'page' => (int)($page['page'] ?? 1),
                'pages' => (int)($page['pages'] ?? 0),
                'per_page' => (int)($page['per_page'] ?? self::PAGE_SIZE),
            ],
            'filters' => $filters['state'],
            'edit' => is_array($edit) ? $this->decorateMembers($edit) : null,
            'draft' => $this->packageDraft($input),
            // The editor shows what this server can carry in one save, so an
            // operator learns the limit before building a package the
            // request could never deliver.
            'member_limits' => [
                'ceiling' => PackageMemberPayload::ceiling(),
                'max_input_vars' => PackageMemberPayload::maxInputVars(),
                'fields_per_member' => PackageMemberPayload::FIELDS_PER_MEMBER,
                'package_limit' => PackageMemberPayload::MEMBER_LIMIT,
            ],
            // A package member either points at a product or carries an item
            // of its own, so the editor needs the products it may point at.
            'products' => $this->safely(static function () use ($gateway): array { return $gateway->products([], 500); }, []),
        ];
    }

    /**
     * The channel listings of one channel.
     *
     * @param array<string,mixed> $query
     * @return array<string,mixed>
     */
    private function listingView($gateway, array $query): array
    {
        $channel = isset($query['channel']) && is_string($query['channel']) ? $query['channel'] : 'webshop';
        try {
            $channel = Schema::channel($channel);
        } catch (\DomainException $error) {
            $channel = 'webshop';
        }
        $listings = $this->safely(static function () use ($gateway, $channel): array { return $gateway->listings($channel); }, []);
        $edit = null;
        if (isset($query['listing']) && $query['listing'] !== '') {
            $id = self::integer($query['listing'], 'listing ID', 1, 2147483647);
            foreach ($listings as $listing) {
                if ((int)($listing['id'] ?? 0) === $id) {
                    $edit = $listing;
                    break;
                }
            }
        }
        return [
            'channel' => $channel,
            'listings' => $listings,
            'edit' => $edit,
            // Everything a channel could list, so an operator can add one in place.
            'candidates' => array_merge(
                array_map(static function (array $p): array {
                    return ['kind' => 'product', 'id' => (int)$p['id'], 'label' => (string)$p['sku'] . ' - ' . (string)$p['title']];
                }, $this->safely(static function () use ($gateway): array { return $gateway->products([], 500); }, [])),
                array_map(static function (array $p): array {
                    return ['kind' => 'package', 'id' => (int)$p['id'], 'label' => (string)$p['code'] . ' - ' . (string)$p['name']];
                }, $this->safely(static function () use ($gateway): array { return $gateway->packages(); }, []))
            ),
            'currencies' => array_keys($this->api()->currencies()->catalog()),
        ];
    }

    // ----------------------------------------------------------------- filters

    /**
     * The product filter the operator asked for.
     *
     * @param array<string,mixed> $query
     * @return array{filter:array<string,mixed>,state:array<string,mixed>}
     */
    private function productFilters(array $query): array
    {
        $search = isset($query['q']) && is_string($query['q']) ? trim($query['q']) : '';
        $status = isset($query['status']) && is_string($query['status']) ? $query['status'] : '';
        $group = isset($query['group']) && $query['group'] !== '' ? $query['group'] : '';
        $filter = [];
        if ($search !== '') $filter['search'] = $search;
        if ($status === 'enabled') $filter['enabled'] = true;
        if ($status === 'disabled') $filter['enabled'] = false;
        if ($group !== '' && preg_match('/\A[0-9]{1,2}\z/D', (string)$group)) $filter['group'] = (int)$group;
        return [
            'filter' => $filter,
            'state' => [
                'q' => $search,
                'status' => in_array($status, ['enabled', 'disabled'], true) ? $status : '',
                'group' => $filter['group'] ?? '',
                'page' => $this->pageNumber($query['page'] ?? 1),
            ],
        ];
    }

    /**
     * The package filter the operator asked for.
     *
     * @param array<string,mixed> $query
     * @return array{filter:array<string,mixed>,state:array<string,mixed>}
     */
    private function packageFilters(array $query): array
    {
        $search = isset($query['q']) && is_string($query['q']) ? trim($query['q']) : '';
        $status = isset($query['status']) && is_string($query['status']) ? $query['status'] : '';
        $filter = [];
        if ($search !== '') $filter['search'] = $search;
        if ($status === 'enabled') $filter['enabled'] = true;
        if ($status === 'disabled') $filter['enabled'] = false;
        return [
            'filter' => $filter,
            'state' => [
                'q' => $search,
                'status' => in_array($status, ['enabled', 'disabled'], true) ? $status : '',
                'page' => $this->pageNumber($query['page'] ?? 1),
            ],
        ];
    }

    private function pageNumber($value): int
    {
        if (!is_scalar($value)) return 1;
        $text = trim((string)$value);
        if ($text === '' || !preg_match('/\A[0-9]{1,6}\z/D', $text)) return 1;
        return max(1, (int)$text);
    }

    // ------------------------------------------------------------------ drafts

    /**
     * The posted product draft, bounded, when a save was refused.
     *
     * A refused save must not clear the form. The draft is bounded before it
     * is handed back, so a large or hostile payload cannot be rendered back
     * into the page.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>|null
     */
    private function productDraft(array $input): ?array
    {
        if ((string)($input[self::actionKey()] ?? '') !== 'save_product') return null;
        $draft = [];
        foreach (self::PRODUCT_FIELDS as $field => $limit) {
            if (!array_key_exists($field, $input)) continue;
            $value = $input[$field];
            if (is_bool($value)) {
                $draft[$field] = $value;
                continue;
            }
            if (!is_scalar($value)) continue;
            $text = (string)$value;
            $draft[$field] = $limit > 0 ? substr($text, 0, $limit) : substr($text, 0, 64);
        }
        // The allowed excellent options are chosen one by one, and a refused
        // save hands the operator back exactly what they ticked.
        if (array_key_exists('allowed_exc_bits', $input) && is_array($input['allowed_exc_bits'])) {
            $draft['allowed_exc_bits'] = array_values(array_map(
                static function ($bit): string { return (string)(int)$bit; },
                array_slice($input['allowed_exc_bits'], 0, 7)
            ));
        }
        $draft['sale_preset'] = in_array($input['sale_preset'] ?? null, ['plain_fixed','consumable','non_excellent','wings'], true) ? $input['sale_preset'] : 'customizable';
        $draft['id'] = isset($input['id']) && is_scalar($input['id']) ? substr((string)$input['id'], 0, 12) : '';
        return $draft;
    }

    /**
     * The posted package draft, bounded, when a save was refused.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>|null
     */
    private function packageDraft(array $input): ?array
    {
        if ((string)($input[self::actionKey()] ?? '') !== 'save_package') return null;
        $draft = [
            'code' => $this->text($input['code'] ?? '', 'package code', 64),
            'name' => $this->text($input['name'] ?? '', 'package name', 120),
            'description' => $this->optionalText($input['description'] ?? null, 'package description', 500),
            'is_enabled' => $this->enabledFlag($input['is_enabled'] ?? null, true),
            'id' => isset($input['id']) && is_scalar($input['id']) ? substr((string)$input['id'], 0, 12) : '',
        ];
        $members = [];
        foreach ((array)($input['members'] ?? []) as $key => $member) {
            if (!is_array($member)) continue;
            $bounded = [];
            foreach ($member as $name => $value) {
                if (is_bool($value)) {
                    $bounded[$name] = $value;
                    continue;
                }
                if (!is_scalar($value)) continue;
                $bounded[$name] = substr((string)$value, 0, 190);
            }
            $members[(string)$key] = $bounded;
            if (count($members) > 101) break;
        }
        $draft['members'] = $members;
        return $draft;
    }

    /**
     * The draft the preview endpoint renders.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    private function draftInput(array $input): array
    {
        $kind = strtolower(trim((string)($input['kind'] ?? 'product')));
        if ($kind === 'package') {
            return [
                'kind' => 'package',
                'code' => $this->text($input['code'] ?? '', 'package code', 64),
                'name' => $this->text($input['name'] ?? '', 'package name', 120),
                'members' => $this->memberInput($input),
            ];
        }
        $draft = $this->productInput($input);
        $draft['kind'] = 'product';
        return $draft;
    }

    // ------------------------------------------------------------------- input

    /** The posted product form, translated into catalog input. */
    private function productInput(array $input): array
    {
        $values = [];
        foreach (self::PRODUCT_FIELDS as $field => $limit) {
            if (!array_key_exists($field, $input)) continue;
            $value = $input[$field];
            if (is_bool($value)) {
                $values[$field] = $value;
                continue;
            }
            $values[$field] = is_scalar($value) ? (string)$value : '';
        }
        // The flags the catalogue stores as bits.
        foreach (['item_skill', 'item_luck', 'item_option380', 'is_stackable',
                  'allow_skill', 'allow_luck', 'allow_ancient', 'allow_harmony', 'allow_option380'] as $flag) {
            $values[$flag] = $this->enabledFlag($input[$flag] ?? null, false);
        }
        // The ancient option is a type, not a switch. The operator names the
        // type the item carries, and a value the platform does not know is
        // refused rather than stored as a byte nobody can explain.
        $values['item_ancient'] = AncientType::normalize($input['item_ancient'] ?? null);
        // The allowed excellent options arrive one by one. The catalogue
        // assembles the mask, so the editor needs no JavaScript to save them.
        if (array_key_exists('allowed_exc_bits', $input)) {
            $values['allowed_exc_bits'] = is_array($input['allowed_exc_bits']) ? $input['allowed_exc_bits'] : [];
        }
        $saleMode = $input['sale_preset'] ?? 'customizable';
        if (!is_string($saleMode) || !in_array($saleMode, ['customizable','plain_fixed','consumable','non_excellent','wings'], true)) throw new \DomainException('Choose a valid product sale preset.');
        $values = \WebEngine\Backend\Commerce\Domain\Webshop\SaleConfiguration::preset($values, $saleMode);
        // An absent switch keeps the historical meaning: the definition is
        // available. A present switch is always explicit.
        $values['is_enabled'] = array_key_exists('is_enabled', $input)
            ? $this->enabledFlag($input['is_enabled'], true)
            : true;
        return $values;
    }

    /**
     * The posted package members, translated into catalog input.
     *
     * A member either points at a product or carries an item of its own. The
     * choice is explicit, and a reference is never quietly turned into a
     * copy of the product it points at.
     *
     * @param array<string,mixed> $input
     * @return array<int,array<string,mixed>>
     */
    private function memberInput(array $input): array
    {
        $members = [];
        foreach ((array)($input['members'] ?? []) as $key => $member) {
            if (!is_array($member)) continue;
            if ((string)($member['skip'] ?? '0') === '1') continue;
            // A row the operator did not include is not a member. A form
            // that carries no inclusion flag at all keeps the historical
            // meaning: every row it posts is a member.
            if (array_key_exists('include', $member) && (string)$member['include'] !== '1') {
                continue;
            }
            $source = strtolower(trim((string)($member['source'] ?? '')));
            $productId = (int)($member['product_id'] ?? 0);
            if ($source === 'product' || ($source === '' && $productId > 0)) {
                $members[] = [
                    'product_id' => $productId > 0 ? $productId : null,
                    'group' => 0,
                    'index' => 0,
                    'level' => 0,
                    'quantity' => $member['quantity'] ?? 1,
                ];
                continue;
            }
            $members[] = [
                'product_id' => null,
                'group' => $member['group'] ?? 0,
                'index' => $member['index'] ?? 0,
                'level' => $member['level'] ?? 0,
                'additional' => $member['additional'] ?? 0,
                'skill' => $this->enabledFlag($member['skill'] ?? null, false),
                'luck' => $this->enabledFlag($member['luck'] ?? null, false),
                'excellent' => $member['excellent'] ?? 0,
                'ancient' => AncientType::normalize($member['ancient'] ?? null),
                'harmony' => $member['harmony'] ?? 0,
                'option380' => $this->enabledFlag($member['option380'] ?? null, false),
                'sockets' => $member['sockets'] ?? '',
                'durability' => $member['durability'] ?? null,
                'quantity' => $member['quantity'] ?? 1,
            ];
        }
        return $members;
    }

    /**
     * The member action the operator asked for.
     *
     * Moving or removing a member is a change to the package, so it is
     * applied to the posted members and then saved with them. The editor
     * offers the same actions without JavaScript, and the browser may do
     * them itself.
     *
     * @param array<int,array<string,mixed>> $members
     * @return array<int,array<string,mixed>>
     */
    private function applyMemberAction(array $members, string $action): array
    {
        if ($action === '' || strpos($action, ':') === false) return $members;
        [$verb, $index] = explode(':', $action, 2);
        $index = (int)$index;
        if (!isset($members[$index])) return $members;
        if ($verb === 'remove') {
            array_splice($members, $index, 1);
            return $members;
        }
        if ($verb === 'up' && $index > 0) {
            [$members[$index - 1], $members[$index]] = [$members[$index], $members[$index - 1]];
            return $members;
        }
        if ($verb === 'down' && $index < count($members) - 1) {
            [$members[$index + 1], $members[$index]] = [$members[$index], $members[$index + 1]];
        }
        return $members;
    }

    /**
     * An explicit enabled value.
     *
     * The form always sends one, so a switch is never ambiguous. A request
     * that carries none keeps the historical default.
     */
    private function enabledFlag($value, bool $default): bool
    {
        if ($value === null) return $default;
        if (is_bool($value)) return $value;
        if (is_int($value)) return $value === 1;
        if (!is_string($value)) return $default;
        $text = strtolower(trim($value));
        if ($text === '') return $default;
        if (in_array($text, ['1', 'true', 'yes', 'on'], true)) return true;
        if (in_array($text, ['0', 'false', 'no', 'off'], true)) return false;
        return $default;
    }

    private function text($value, string $label, int $maximum): string
    {
        if (!is_scalar($value)) return '';
        $text = trim((string)$value);
        if (strlen($text) > $maximum) $text = substr($text, 0, $maximum);
        return $text;
    }

    private function optionalText($value, string $label, int $maximum): ?string
    {
        $text = $this->text($value, $label, $maximum);
        return $text === '' ? null : $text;
    }

    // ------------------------------------------------------------ capabilities

    /**
     * The item format capabilities of this deployment, when it reports any.
     *
     * A deployment that cannot answer is not asked to guess: the editor then
     * shows every option and lets the server refuse the ones the format
     * cannot carry.
     *
     * @return array<string,mixed>
     */
    private function capabilities(): array
    {
        $core = $this->core;
        if (!is_object($core) || !method_exists($core, 'adapter')) return [];
        try {
            $capabilities = $core->adapter()->capabilities();
        } catch (\Throwable $error) {
            return [];
        }
        return is_array($capabilities) ? $capabilities : [];
    }

    /**
     * The item options this deployment reports as supported.
     *
     * @param array<string,mixed> $capabilities
     * @return array<int,string>
     */
    public static function supportedOptions(array $capabilities): array
    {
        $supported = $capabilities['supported_options'] ?? null;
        if (!is_array($supported)) return self::ITEM_OPTIONS;
        return array_values(array_filter($supported, static function ($option): bool {
            return is_string($option) && in_array($option, self::ITEM_OPTIONS, true);
        }));
    }

    /**
     * The catalogue items an operator may pick from, with their pictures.
     *
     * The item catalogue is optional. A deployment without one still has the
     * group and index fields, which is the advanced fallback.
     *
     * @return array<int,array<string,mixed>>
     */
    private function itemChoices(): array
    {
        $core = $this->core;
        if (!is_object($core) || !method_exists($core, 'catalog')) return [];
        try {
            $catalog = $core->catalog();
            $active = $catalog->active();
            if (!is_array($active) || (int)($active['id'] ?? 0) < 1) return [];
            $items = $catalog->items((int)$active['id'], 500);
        } catch (\Throwable $error) {
            return [];
        }
        $images = ItemImageResolver::deploymentDefault();
        $choices = [];
        foreach ((array)$items as $item) {
            if (!is_array($item)) continue;
            $group = (int)($item['item_group'] ?? 0);
            $index = (int)($item['item_index'] ?? 0);
            $choices[] = [
                'group' => $group,
                'index' => $index,
                'name' => (string)($item['name'] ?? ('Item (' . $group . ', ' . $index . ')')),
                'image' => $images->resolve($group, $index),
                'image_asset' => $images->asset($group, $index),
            ];
        }
        return $choices;
    }

    /**
     * The picture each product shows, and a readable option summary.
     *
     * The picture is resolved by the deployment's own resolver, so the
     * catalogue shows the same artwork the player sees.
     *
     * @param array<int,array<string,mixed>> $products
     * @return array<int,array<string,mixed>>
     */
    private function decorateProducts(array $products): array
    {
        $images = ItemImageResolver::deploymentDefault();
        $decorated = [];
        foreach ($products as $product) {
            if (!is_array($product)) continue;
            $group = (int)($product['item_group'] ?? $product['group'] ?? 0);
            $index = (int)($product['item_index'] ?? $product['index'] ?? 0);
            $product['image'] = $images->resolve($group, $index);
            $product['image_asset'] = $images->asset($group, $index);
            $product['options_text'] = $this->optionSummary($product);
            $product['limits_text'] = $this->limitSummary($product);
            $decorated[] = $product;
        }
        return $decorated;
    }

    /**
     * The picture each package member shows.
     *
     * @param array<string,mixed> $package
     * @return array<string,mixed>
     */
    private function decorateMembers(array $package): array
    {
        $images = ItemImageResolver::deploymentDefault();
        $members = [];
        foreach ((array)($package['items'] ?? []) as $member) {
            if (!is_array($member)) continue;
            $group = (int)($member['group'] ?? 0);
            $index = (int)($member['index'] ?? 0);
            $member['image'] = $images->resolve($group, $index);
            $member['image_asset'] = $images->asset($group, $index);
            $member['options_text'] = $this->optionSummary($member);
            $members[] = $member;
        }
        $package['items'] = $members;
        return $package;
    }

    /**
     * The options one item configuration carries, in readable words.
     *
     * @param array<string,mixed> $item
     * @return string
     */
    private function optionSummary(array $item): string
    {
        $options = [];
        if ((int)($item['level'] ?? $item['item_level'] ?? 0) > 0) {
            $options[] = '+' . (int)($item['level'] ?? $item['item_level'] ?? 0);
        }
        if (!empty($item['skill'] ?? $item['item_skill'] ?? false)) $options[] = 'Skill';
        if (!empty($item['luck'] ?? $item['item_luck'] ?? false)) $options[] = 'Luck';
        if ((int)($item['excellent'] ?? $item['item_excellent'] ?? 0) > 0) {
            $options[] = 'Exc ' . (int)($item['excellent'] ?? $item['item_excellent'] ?? 0);
        }
        $ancient = (int)($item['ancient'] ?? $item['item_ancient'] ?? 0);
        if ($ancient > 0) $options[] = AncientType::summary($ancient);
        if ((int)($item['harmony'] ?? $item['item_harmony'] ?? 0) > 0) {
            $options[] = 'Harmony ' . (int)($item['harmony'] ?? $item['item_harmony'] ?? 0);
        }
        if (!empty($item['option380'] ?? $item['item_option380'] ?? false)) $options[] = '380';
        if ((int)($item['additional'] ?? $item['item_additional'] ?? 0) > 0) {
            $options[] = 'Add ' . (int)($item['additional'] ?? $item['item_additional'] ?? 0);
        }
        if (trim((string)($item['sockets'] ?? $item['item_sockets'] ?? '')) !== '') {
            $options[] = 'Sockets';
        }
        return $options === [] ? 'Plain item' : implode(', ', $options);
    }

    /**
     * The customisation limits one product allows.
     *
     * @param array<string,mixed> $product
     * @return string
     */
    private function limitSummary(array $product): string
    {
        $limits = [];
        if (!empty($product['allow_skill'])) $limits[] = 'Skill';
        if (!empty($product['allow_luck'])) $limits[] = 'Luck';
        if (!empty($product['allow_ancient'])) $limits[] = 'Ancient';
        if (!empty($product['allow_harmony'])) $limits[] = 'Harmony';
        if (!empty($product['allow_option380'])) $limits[] = '380';
        if ((int)($product['max_sockets'] ?? 0) > 0) $limits[] = (int)$product['max_sockets'] . ' socket(s)';
        $levels = '+' . (int)($product['min_level'] ?? 0) . ' to +' . (int)($product['max_level'] ?? 15);
        $excMin = (int)($product['min_exc_options'] ?? 0);
        $excMax = (int)($product['max_exc_options'] ?? 6);
        if ($excMax > 0) {
            $limits[] = $excMin > 0 ? 'Exc ' . $excMin . '-' . $excMax : 'Exc ' . $excMax;
        }
        return $limits === [] ? $levels : $levels . ' - ' . implode(', ', $limits);
    }
}
