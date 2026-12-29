<?php
/**
 * Products & packages: the global catalogue every channel sells from.
 *
 * A channel never owns an item definition. It lists one of these and sets a
 * price. This screen owns the definitions: the products, the packages that
 * combine them, and what each channel does with them.
 *
 * The screen renders what the workspace resolved. It reads no table, changes
 * no record and computes no price: every action is a form that posts back
 * into this Commerce Core request, and every preview is answered by the
 * server from the same rules the save uses.
 */
if (!defined('access') || access !== 'admincp') return;

$catalogCapabilities = (array)($featureView['capabilities'] ?? []);
$catalogSupported = \WebEngine\Backend\Commerce\Admin\GlobalCatalogWorkspace::supportedOptions($catalogCapabilities);
$catalogMaxLevel = max(0, min(255, (int)($catalogCapabilities['max_item_level'] ?? 15)));
$catalogMaxIndex = max(0, min(511, (int)($catalogCapabilities['max_item_index'] ?? 511)));
$catalogChoices = (array)($featureView['item_choices'] ?? []);
$catalogActionKey = (string)$featureActionKey;
$catalogBase = admincp_base('modules_manager');
$catalogPreviewUrl = $featureUrl((string)$featureTab) . '&catalog_preview=1';

// A control that carries one value, with the hint that says what it means.
$catalogField = static function (string $name, string $label, string $value, string $type = 'text', string $hint = '', string $id = '', array $attributes = []): void {
    $controlId = $id !== '' ? $id : ('cf_' . preg_replace('/[^A-Za-z0-9_]/', '_', $name));
    $extra = '';
    foreach ($attributes as $key => $attribute) {
        $extra .= ' ' . admincfg_escape((string)$key) . '="' . admincfg_escape((string)$attribute) . '"';
    }
    echo '<div class="commerce-catalog-field">'
        . '<label for="' . admincfg_escape($controlId) . '">' . admincfg_escape($label) . '</label>'
        . '<input class="form-control" id="' . admincfg_escape($controlId) . '" name="' . admincfg_escape($name)
        . '" type="' . admincfg_escape($type) . '" value="' . admincfg_escape($value) . '"' . $extra . '>';
    if ($hint !== '') echo '<p class="commerce-catalog-hint">' . admincfg_escape($hint) . '</p>';
    echo '</div>';
};

// A control that chooses one of a fixed set of values.
$catalogSelect = static function (string $name, string $label, array $choices, string $current, string $hint = '', string $id = '', array $attributes = []): void {
    $controlId = $id !== '' ? $id : ('cf_' . preg_replace('/[^A-Za-z0-9_]/', '_', $name));
    $extra = '';
    foreach ($attributes as $key => $attribute) {
        $extra .= ' ' . admincfg_escape((string)$key) . '="' . admincfg_escape((string)$attribute) . '"';
    }
    echo '<div class="commerce-catalog-field">'
        . '<label for="' . admincfg_escape($controlId) . '">' . admincfg_escape($label) . '</label>'
        . '<select class="form-select" id="' . admincfg_escape($controlId) . '" name="' . admincfg_escape($name) . '"' . $extra . '>';
    foreach ($choices as $value => $text) {
        $selected = ((string)$value === $current) ? ' selected' : '';
        echo '<option value="' . admincfg_escape((string)$value) . '"' . $selected . '>' . admincfg_escape((string)$text) . '</option>';
    }
    echo '</select>';
    if ($hint !== '') echo '<p class="commerce-catalog-hint">' . admincfg_escape($hint) . '</p>';
    echo '</div>';
};

// A switch with an explicit value, never a checkbox that means "maybe".
$catalogSwitch = static function (string $name, string $label, bool $current, string $hint = '', string $id = ''): void {
    $controlId = $id !== '' ? $id : ('cf_' . preg_replace('/[^A-Za-z0-9_]/', '_', $name));
    echo '<div class="commerce-catalog-field">'
        . '<label for="' . admincfg_escape($controlId) . '">' . admincfg_escape($label) . '</label>'
        . '<select class="form-select" id="' . admincfg_escape($controlId) . '" name="' . admincfg_escape($name) . '">'
        . '<option value="1"' . ($current ? ' selected' : '') . '>Enabled</option>'
        . '<option value="0"' . ($current ? '' : ' selected') . '>Disabled</option>'
        . '</select>';
    if ($hint !== '') echo '<p class="commerce-catalog-hint">' . admincfg_escape($hint) . '</p>';
    echo '</div>';
};

$catalogBadge = static function (string $text, string $tone = 'neutral'): string {
    $classes = ['ok' => 'is-ok', 'off' => 'is-off', 'warn' => 'is-warn'];
    return '<span class="commerce-catalog-badge ' . ($classes[$tone] ?? '') . '">' . admincfg_escape($text) . '</span>';
};

$catalogThumb = static function (string $url, string $alt, array $asset = []): string {
    if (trim($url) === '') {
        return '<span class="commerce-catalog-thumb is-empty" aria-hidden="true"><i class="fas fa-image"></i></span>';
    }
    return '<span class="commerce-catalog-thumb"><img src="' . admincfg_escape($url) . '" alt="' . admincfg_escape($alt) . '" loading="lazy"' . \WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver::attributes($asset) . '></span>';
};

// The pages a filtered list offers.
$catalogPager = static function (array $pagination, string $base, array $query): void {
    $pages = (int)($pagination['pages'] ?? 0);
    if ($pages < 2) return;
    $page = (int)($pagination['page'] ?? 1);
    echo '<nav class="commerce-catalog-pager" aria-label="Catalogue pages"><ul class="pagination pagination-sm">';
    for ($index = 1; $index <= $pages; $index++) {
        $query['page'] = $index;
        $url = $base . (strpos($base, '?') === false ? '?' : '&') . http_build_query($query);
        echo '<li class="' . ($index === $page ? 'active' : '') . '"><a href="' . admincfg_escape($url) . '">' . $index . '</a></li>';
    }
    echo '</ul></nav>';
};

// A read-only value of the editor, from the stored record or the kept draft.
$catalogDraftValue = static function (array $source, string $name, $default = ''): string {
    if (!array_key_exists($name, $source)) return is_bool($default) ? ($default ? '1' : '0') : (string)$default;
    $value = $source[$name];
    if (is_bool($value)) return $value ? '1' : '0';
    if (!is_scalar($value)) return (string)$default;
    return (string)$value;
};

$catalogStatus = static function (bool $enabled) use ($catalogBadge): string {
    return $enabled ? $catalogBadge('Enabled', 'ok') : $catalogBadge('Disabled', 'off');
};

// A number the editor can submit, brought into the range its control allows.
// A stored value the item format cannot hold is shown as the nearest one it
// can, so the form stays submittable and the operator sees a real value.
$catalogBoundedNumber = static function (string $value, int $min, int $max, int $default): string {
    $text = trim($value);
    $number = is_numeric($text) ? (int)$text : $default;
    return (string)max($min, min($max, $number));
};

// The excellent options a buyer may choose: the ticks of a refused save, or
// the bits of the mask the product stores.
$catalogExcBits = static function (array $source): array {
    if (isset($source['allowed_exc_bits']) && is_array($source['allowed_exc_bits'])) {
        return array_map('intval', $source['allowed_exc_bits']);
    }
    $mask = (int)($source['allowed_exc_mask'] ?? 63);
    $bits = [];
    foreach ([1, 2, 4, 8, 16, 32] as $bit) {
        if (($mask & $bit) === $bit) $bits[] = $bit;
    }
    return $bits;
};

// The excellent options an item can carry, named as the WebShop catalogue
// names them, so an operator reads the same list in both editors.
$catalogExcOptions = [
    1 => 'Option 1 (Bit 1): Mana Recovery +Mana/8 / Increase Zen +40%',
    2 => 'Option 2 (Bit 2): Life Recovery +Life/8 / Defense Success Rate +10%',
    4 => 'Option 3 (Bit 4): Attacking Speed +7 / Reflect Damage +5%',
    8 => 'Option 4 (Bit 8): Increase Damage +2% / Damage Decrease +4%',
    16 => 'Option 5 (Bit 16): Increase Damage +level/20 / Increase Mana +4%',
    32 => 'Option 6 (Bit 32): Excellent Damage Rate +10% / Increase HP +4%',
];

?>
<section class="server-mode-panel mb-3" aria-labelledby="catalog-clear-heading">
    <h3 id="catalog-clear-heading">Delete all configured catalog content</h3>
    <p>Permanently deletes every channel listing, configured product, package and package member, across all pages and filters. This affects Webshop, VIP Store, Rewards, Gifts and Lottery item offers. Orders, reward history, player items, Player Market escrow and server item definitions are not deleted.</p>
    <form method="post" action="<?php echo admincfg_escape($featureUrl((string)$featureTab)); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="commerce_complete" value="1">
        <input type="hidden" name="commerce_action" value="bulk_clear">
        <input type="hidden" name="bulk_module" value="products">
        <input type="hidden" name="bulk_kind" value="catalog">
        <label class="commerce-check"><input type="checkbox" name="confirm" value="1" required> I understand this permanently deletes all configured listings, products and packages and cannot be undone here.</label>
        <button type="submit" class="btn btn-danger"><i class="fas fa-trash" aria-hidden="true"></i> Delete all listings, products &amp; packages</button>
    </form>
</section>
<?php
// ---------------------------------------------------------------- products --

if ($featureTab === 'products') {
    $catalogProducts = (array)($featureView['products'] ?? []);
    $catalogPagination = (array)($featureView['pagination'] ?? []);
    $catalogFilters = (array)($featureView['filters'] ?? []);
    $catalogGroups = (array)($featureView['groups'] ?? []);
    $catalogDraft = (array)($featureView['draft'] ?? []);
    $catalogStored = (array)($featureView['edit'] ?? []);
    $catalogEdit = $catalogDraft !== [] ? $catalogDraft : $catalogStored;
    if ($catalogEdit === []) {
        $catalogEdit = (array)($featureView['product_defaults'] ?? []);
    }
    $catalogEditId = (int)($catalogEdit['id'] ?? 0);
    $catalogCopySource = (int)($featureView['copy_source'] ?? 0);
    $catalogListUrl = $featureUrl('products');
    ?>
    <div class="commerce-catalog" id="commerce-catalog-products">

        <div class="commerce-catalog-toolbar">
            <form class="commerce-catalog-filters" method="get" action="<?php echo admincfg_escape($catalogBase); ?>">
                <input type="hidden" name="module" value="modules_manager">
                <input type="hidden" name="config" value="commerce_core">
                <input type="hidden" name="tab" value="products">
                <input type="hidden" name="products_tab" value="products">
                <label class="sr-only" for="catalog-product-search">Search products</label>
                <input class="form-control" type="search" id="catalog-product-search" name="q"
                    value="<?php echo admincfg_escape((string)($catalogFilters['q'] ?? '')); ?>"
                    placeholder="Search title or SKU...">
                <label class="sr-only" for="catalog-product-status">Status</label>
                <select class="form-select" id="catalog-product-status" name="status">
                    <option value="">All statuses</option>
                    <option value="enabled"<?php echo (string)($catalogFilters['status'] ?? '') === 'enabled' ? ' selected' : ''; ?>>Enabled</option>
                    <option value="disabled"<?php echo (string)($catalogFilters['status'] ?? '') === 'disabled' ? ' selected' : ''; ?>>Disabled</option>
                </select>
                <label class="sr-only" for="catalog-product-group">Item group</label>
                <select class="form-select" id="catalog-product-group" name="group">
                    <option value="">All item groups</option>
                    <?php foreach ($catalogGroups as $group): ?>
                        <option value="<?php echo (int)$group; ?>"<?php echo (int)($catalogFilters['group'] ?? -1) === (int)$group ? ' selected' : ''; ?>>
                            Group <?php echo (int)$group; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-default" type="submit"><i class="fas fa-filter" aria-hidden="true"></i> Filter</button>
                <a class="btn btn-default" href="<?php echo admincfg_escape($featureUrl('products')); ?>">Clear</a>
            </form>
            <a class="btn btn-primary" href="<?php echo admincfg_escape($featureUrl('products')); ?>">
                <i class="fas fa-plus-circle" aria-hidden="true"></i> New product
            </a>
        </div>

        <?php if (!$catalogProducts): ?>
            <div class="commerce-catalog-empty">
                <i class="fas fa-box-open" aria-hidden="true"></i>
                <p>
                    <?php if ((int)($catalogPagination['total'] ?? 0) > 0): ?>
                        No product matches this filter.
                        <a href="<?php echo admincfg_escape($featureUrl('products')); ?>">Clear the filter</a> to see the whole catalogue.
                    <?php else: ?>
                        The global catalogue has no products yet. Create the first one below.
                    <?php endif; ?>
                </p>
            </div>
        <?php else: ?>
            <div class="commerce-catalog-table-scroll">
                <table class="table table-hover commerce-catalog-table">
                    <thead>
                        <tr>
                            <th scope="col">Product</th>
                            <th scope="col">Item</th>
                            <th scope="col">Fixed options</th>
                            <th scope="col">Allowances</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="commerce-catalog-actions">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($catalogProducts as $catalogProduct): ?>
                            <tr<?php echo empty($catalogProduct['is_enabled']) ? ' class="is-disabled"' : ''; ?>>
                                <td>
                                    <div class="commerce-catalog-identity">
                                        <?php echo $catalogThumb((string)($catalogProduct['image'] ?? ''), (string)($catalogProduct['title'] ?? ''), (array)($catalogProduct['image_asset'] ?? [])); ?>
                                        <div>
                                            <strong><?php echo admincfg_escape((string)($catalogProduct['title'] ?? '')); ?></strong>
                                            <code class="commerce-catalog-sku"><?php echo admincfg_escape((string)($catalogProduct['sku'] ?? '')); ?></code>
                                        </div>
                                    </div>
                                </td>
                                <td class="commerce-catalog-mono">(<?php echo (int)($catalogProduct['item_group'] ?? 0); ?>, <?php echo (int)($catalogProduct['item_index'] ?? 0); ?>)</td>
                                <td><?php echo admincfg_escape((string)($catalogProduct['options_text'] ?? '')); ?></td>
                                <td class="commerce-catalog-muted"><?php echo admincfg_escape((string)($catalogProduct['limits_text'] ?? '')); ?></td>
                                <td><?php echo $catalogStatus(!empty($catalogProduct['is_enabled'])); ?></td>
                                <td class="commerce-catalog-actions">
                                    <a class="btn btn-xs btn-primary" href="<?php echo admincfg_escape($featureUrl('products') . '&edit=' . (int)($catalogProduct['id'] ?? 0)); ?>">
                                        <i class="fas fa-edit" aria-hidden="true"></i> Edit
                                    </a>
                                    <a class="btn btn-xs btn-default" href="<?php echo admincfg_escape($featureUrl('products') . '&edit=' . (int)($catalogProduct['id'] ?? 0)) . '#commerce-catalog-product-preview'; ?>">
                                        <i class="fas fa-eye" aria-hidden="true"></i> Preview
                                    </a>
                                    <a class="btn btn-xs btn-default" href="<?php echo admincfg_escape($featureUrl('products') . '&copy=' . (int)($catalogProduct['id'] ?? 0)) . '#commerce-catalog-product-editor'; ?>">
                                        <i class="fas fa-copy" aria-hidden="true"></i> Create copy
                                    </a>


            <form method="post" action="<?php echo admincfg_escape($featureUrl('products')); ?>" class="commerce-catalog-inline-form">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="commerce_complete" value="1">
                                        <input type="hidden" name="<?php echo admincfg_escape($catalogActionKey); ?>" value="product_status">
                                        <input type="hidden" name="product_id" value="<?php echo (int)($catalogProduct['id'] ?? 0); ?>">
                                        <input type="hidden" name="enabled" value="<?php echo empty($catalogProduct['is_enabled']) ? '1' : '0'; ?>">
                                        <button class="btn btn-xs btn-default" type="submit">
                                            <?php echo empty($catalogProduct['is_enabled']) ? 'Enable' : 'Disable'; ?>
                                        </button>
                                    </form>
                                    <form method="post" action="<?php echo admincfg_escape($featureUrl('products')); ?>" class="commerce-catalog-inline-form">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="commerce_complete" value="1">
                                        <input type="hidden" name="<?php echo admincfg_escape($catalogActionKey); ?>" value="delete_product">
                                        <input type="hidden" name="product_id" value="<?php echo (int)($catalogProduct['id'] ?? 0); ?>">
                                        <button class="btn btn-xs btn-danger" type="submit" title="Permanently delete this unused product. Products used by packages or channel listings cannot be deleted."><i class="fas fa-trash" aria-hidden="true"></i> Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php
            $catalogPager(
                $catalogPagination,
                $featureUrl('products'),
                [
                    'q' => (string)($catalogFilters['q'] ?? ''),
                    'status' => (string)($catalogFilters['status'] ?? ''),
                    'group' => (string)($catalogFilters['group'] ?? ''),
                ]
            );
            ?>
        <?php endif; ?>

        <section class="commerce-catalog-editor" id="commerce-catalog-product-editor">
            <header class="commerce-catalog-editor-head">
                <div>
                    <h3>
                        <i class="fas <?php echo $catalogEditId > 0 ? 'fa-edit' : 'fa-plus-circle'; ?>" aria-hidden="true"></i>
                        <?php echo $catalogEditId > 0 ? ('Edit product #' . $catalogEditId) : ($catalogCopySource > 0 ? ('New product - copy of #' . $catalogCopySource) : 'New product'); ?>
                    </h3>
                    <p class="commerce-catalog-intro">
                        A product is a reusable item configuration. It has no price and no channel:
                        a channel lists it and sets its own price.
                    </p>
                </div>
                <?php if ($catalogEditId > 0 || $catalogCopySource > 0): ?>
                    <a class="btn btn-default" href="<?php echo admincfg_escape($featureUrl('products')); ?>">
                        <i class="fas fa-times" aria-hidden="true"></i> Cancel
                    </a>
                <?php endif; ?>
            </header>

            <?php if ($catalogCopySource > 0): ?>
                <p class="alert alert-info">Copied settings from product #<?php echo $catalogCopySource; ?>. Change the item index and save to create a separate product. A new SKU is generated; a blank title uses the new item's imported name. The original product and its channel listings are unchanged.</p>
            <?php endif; ?>

            <form method="post" action="<?php echo admincfg_escape($featureUrl('products')); ?>"
                class="commerce-catalog-form" id="commerce-catalog-product-form"
                data-catalog-preview="<?php echo admincfg_escape($catalogPreviewUrl); ?>"
                data-catalog-preview-kind="product">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="commerce_complete" value="1">
                <input type="hidden" name="<?php echo admincfg_escape($catalogActionKey); ?>" value="save_product">
                <input type="hidden" name="id" value="<?php echo $catalogEditId > 0 ? $catalogEditId : ''; ?>">

                <div class="commerce-catalog-columns">
                    <div class="commerce-catalog-config">
                        <fieldset class="commerce-catalog-group">
                            <legend><i class="fas fa-id-card" aria-hidden="true"></i> Identity</legend>
                            <div class="commerce-catalog-grid">
                                <?php
                                $catalogField('sku', 'SKU', $catalogDraftValue($catalogEdit, 'sku'), 'text',
                                    'Letters, numbers, dots, dashes and underscores. The catalogue keeps it unique.');
                                $catalogField('title', 'Title (optional)', $catalogDraftValue($catalogEdit, 'title'), 'text',
                                    'Leave blank to use the selected item name from the active Item.txt/XML catalog. Enter a title to override it.');
                                $catalogField('description', 'Description', $catalogDraftValue($catalogEdit, 'description'), 'text',
                                    'Optional. Up to 500 characters.');
                                $catalogSwitch('is_enabled', 'Availability', $catalogDraftValue($catalogEdit, 'is_enabled', '1') === '1',
                                    'A disabled product stays in the catalogue but no channel may sell it.');
                                ?>
                            </div>
                        </fieldset>

                        <fieldset class="commerce-catalog-group">
                            <legend><i class="fas fa-cube" aria-hidden="true"></i> Base item</legend>
                            <?php if ($catalogChoices): ?>
                                <div class="commerce-catalog-picker">
                                    <label for="cf_item_picker">Item</label>
                                    <input class="form-control" type="search" id="catalog-item-search"
                                        placeholder="Filter the item list..." autocomplete="off">
                                    <select class="form-select" id="cf_item_picker" data-catalog-item-picker="1">
                                        <option value="">Choose an item...</option>
                                        <?php foreach ($catalogChoices as $choice): ?>
                                            <option value="<?php echo (int)$choice['group'] . ':' . (int)$choice['index']; ?>"
                                                data-name="<?php echo admincfg_escape(strtolower((string)$choice['name'])); ?>">
                                                <?php echo admincfg_escape((string)$choice['name'] . ' (' . (int)$choice['group'] . ', ' . (int)$choice['index'] . ')'); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <p class="commerce-catalog-hint">
                                        Choosing an item fills the group and index below. Those two fields stay
                                        editable for an item the catalogue does not list.
                                    </p>
                                </div>
                            <?php endif; ?>
                            <div class="commerce-catalog-grid">
                                <?php
                                $catalogField('item_group', 'Item group', $catalogDraftValue($catalogEdit, 'item_group', '0'), 'number',
                                    'The game section the item belongs to.', 'cf_item_group', ['min' => 0, 'max' => 31]);
                                $catalogField('item_index', 'Item index', $catalogDraftValue($catalogEdit, 'item_index', '0'), 'number',
                                    'The item inside its group.', 'cf_item_index', ['min' => 0, 'max' => $catalogMaxIndex]);
                                ?>
                            </div>
                        </fieldset>

                        <fieldset class="commerce-catalog-group">
                            <legend><i class="fas fa-sliders-h" aria-hidden="true"></i> Fixed item options</legend>
                            <p class="commerce-catalog-intro">
                                These are the options the product itself carries. They are not the limits a
                                buyer may cross; those are in the allowances below.
                            </p>
                            <div class="commerce-catalog-grid">
                                <?php
                                $catalogSelect('sale_preset', 'Sale preset', ['customizable'=>'Use the allowances below', 'plain_fixed'=>'Plain item / fixed level (no Excellent options)', 'consumable'=>'Jewel / box / miscellaneous (fixed level, no enhancements)', 'non_excellent'=>'Non-Excellent equipment (retain other allowances)', 'wings'=>'Wings / cape (level, Additional and Luck only)'],
                                    $catalogDraftValue($catalogEdit, 'sale_preset', 'customizable'),
                                    'Jewels / boxes / misc locks the raw Item level and removes enhancements. For Box of Kundun +5 use the level encoded by your server Item.txt, not a guessed display tier. Non-Excellent retains other allowances. Wings is a conservative preset: enable any generation-specific options manually using allowances. Stack rules and prices are retained; only enable stacks your server supports.', 'cf_sale_preset');
                                $catalogField('item_level', 'Item level', $catalogDraftValue($catalogEdit, 'item_level', '0'), 'number',
                                    'The upgrade level this product carries (0 to ' . $catalogMaxLevel . ').', 'cf_item_level', ['min' => 0, 'max' => $catalogMaxLevel]);
                                $catalogField('item_additional', 'Additional option', $catalogDraftValue($catalogEdit, 'item_additional', '0'), 'number',
                                    'The additional option byte (0 to 7).', 'cf_item_additional', ['min' => 0, 'max' => 7]);
                                $catalogSwitch('item_skill', 'Weapon skill', $catalogDraftValue($catalogEdit, 'item_skill') === '1',
                                    in_array('skill', $catalogSupported, true) ? '' : 'This deployment does not support the skill option.');
                                $catalogSwitch('item_luck', 'Luck', $catalogDraftValue($catalogEdit, 'item_luck') === '1',
                                    in_array('luck', $catalogSupported, true) ? '' : 'This deployment does not support the luck option.');
                                $catalogField('item_excellent', 'Excellent options', $catalogDraftValue($catalogEdit, 'item_excellent', '0'), 'number',
                                    'The excellent option mask (0 to 63).', 'cf_item_excellent', ['min' => 0, 'max' => 63]);
                                $catalogSelect('item_ancient', 'Ancient type',
                                    \WebEngine\Backend\Commerce\Domain\Items\AncientType::choicesFor($catalogDraftValue($catalogEdit, 'item_ancient', '0')),
                                    (string)$catalogDraftValue($catalogEdit, 'item_ancient', '0'),
                                    in_array('ancient', $catalogSupported, true)
                                        ? 'The ancient option is a type. An ancient item carries type 5 or type 6.'
                                        : 'This deployment does not support the ancient option.');
                                $catalogField('item_harmony', 'Harmony option', $catalogDraftValue($catalogEdit, 'item_harmony', '0'), 'number',
                                    'The harmony byte (0 to 255).', 'cf_item_harmony', ['min' => 0, 'max' => 255]);
                                $catalogSwitch('item_option380', '380 option', $catalogDraftValue($catalogEdit, 'item_option380') === '1',
                                    in_array('option380', $catalogSupported, true) ? '' : 'This deployment does not support the 380 option.');
                                $catalogField('item_sockets', 'Sockets', $catalogDraftValue($catalogEdit, 'item_sockets'), 'text',
                                    'Comma separated socket option numbers. Leave empty for no sockets.', 'cf_item_sockets', ['maxlength' => 100]);
                                $catalogField('item_durability', 'Durability', $catalogDraftValue($catalogEdit, 'item_durability'), 'number',
                                    'Leave empty to use the durability the item already has.', 'cf_item_durability', ['min' => 0, 'max' => 255]);
                                $catalogField('class_mask', 'Class mask', $catalogDraftValue($catalogEdit, 'class_mask', '0'), 'number',
                                    'Bitmask of the classes allowed to buy this product. 0 means every class.', 'cf_class_mask', ['min' => 0]);
                                $catalogSwitch('is_stackable', 'Stackable', $catalogDraftValue($catalogEdit, 'is_stackable') === '1',
                                    'Marks the product as a stackable item.');
                                $catalogField('image_key', 'Image key', $catalogDraftValue($catalogEdit, 'image_key'), 'text',
                                    'Stored image reference. The current renderer resolves artwork from the item group and index.', 'cf_image_key', ['maxlength' => 190]);
                                ?>
                            </div>
                        </fieldset>

                        <fieldset class="commerce-catalog-group">
                            <legend><i class="fas fa-lock" aria-hidden="true"></i> Configuration constraints</legend>
                            <p class="commerce-catalog-intro">
                                What a buyer is allowed to change, and the item level bounds the product
                                applies. These are limits, not the options the product carries.
                            </p>
                            <div class="commerce-catalog-grid">
                                <?php
                                $catalogField('min_level', 'Minimum item level', $catalogBoundedNumber($catalogDraftValue($catalogEdit, 'min_level', '0'), 0, 15, 0), 'number',
                                    'The lowest item upgrade level this product may be sold at (+0 to +15).', 'cf_min_level', ['min' => 0, 'max' => 15]);
                                $catalogField('max_level', 'Maximum item level', $catalogBoundedNumber($catalogDraftValue($catalogEdit, 'max_level', '15'), 0, 15, 15), 'number',
                                    'The highest item upgrade level this product may be sold at (+0 to +15).', 'cf_max_level', ['min' => 0, 'max' => 15]);
                                $catalogField('max_additional', 'Maximum additional steps', $catalogDraftValue($catalogEdit, 'max_additional', 7), 'number', '0-7 steps (each step is +4).', 'cf_max_additional', ['min' => 0, 'max' => 7]);
                                $catalogField('stack_sizes', 'Stack sizes (JSON)', $catalogDraftValue($catalogEdit, 'stack_sizes', '[1]'), 'text', 'Example: [1,10,20,30].', 'cf_stack_sizes');
                                $catalogField('min_exc_options', 'Minimum excellent options', $catalogDraftValue($catalogEdit, 'min_exc_options', '0'), 'number',
                                    'How many excellent options a buyer must choose (0 to 6).', 'cf_min_exc_options', ['min' => 0, 'max' => 6]);
                                $catalogField('max_exc_options', 'Maximum excellent options', $catalogDraftValue($catalogEdit, 'max_exc_options', '6'), 'number',
                                    'How many excellent options a buyer may choose (0 to 6).', 'cf_max_exc_options', ['min' => 0, 'max' => 6]);
                                $catalogSwitch('allow_skill', 'Allow weapon skill', $catalogDraftValue($catalogEdit, 'allow_skill') === '1',
                                    'A buyer may add the skill option to this product.');
                                $catalogSwitch('allow_luck', 'Allow luck', $catalogDraftValue($catalogEdit, 'allow_luck') === '1',
                                    'A buyer may add the luck option to this product.');
                                $catalogSwitch('allow_ancient', 'Allow ancient set', $catalogDraftValue($catalogEdit, 'allow_ancient') === '1',
                                    in_array('ancient', $catalogSupported, true) ? '' : 'This deployment does not support the ancient option.');
                                $catalogSwitch('allow_harmony', 'Allow harmony', $catalogDraftValue($catalogEdit, 'allow_harmony') === '1',
                                    in_array('harmony', $catalogSupported, true) ? '' : 'This deployment does not support the harmony option.');
                                $catalogSwitch('allow_option380', 'Allow 380 option', $catalogDraftValue($catalogEdit, 'allow_option380') === '1',
                                    in_array('option380', $catalogSupported, true) ? '' : 'This deployment does not support the 380 option.');
                                $catalogField('max_sockets', 'Maximum sockets', $catalogDraftValue($catalogEdit, 'max_sockets', '0'), 'number',
                                    'How many sockets a buyer may add. The item format carries five socket bytes.', 'cf_max_sockets', ['min' => 0, 'max' => 5]);
                                ?>
                            </div>
                            <div class="commerce-catalog-exc-options">
                                <p class="commerce-catalog-field-label">Allowed excellent options</p>
                                <p class="commerce-catalog-hint">The excellent options a buyer may choose. The catalogue stores them as one mask.</p>
                                <?php
                                $catalogCheckedExcBits = $catalogExcBits($catalogEdit);
                                ?>
                                <input type="hidden" name="allowed_exc_bits[]" value="0">
                                <?php foreach ($catalogExcOptions as $catalogExcBit => $catalogExcLabel): ?>
                                <label class="commerce-catalog-check">
                                    <input type="checkbox" name="allowed_exc_bits[]" value="<?php echo (int)$catalogExcBit; ?>"
                                        <?php echo in_array((int)$catalogExcBit, $catalogCheckedExcBits, true) ? 'checked' : ''; ?>>
                                    <?php echo admincfg_escape($catalogExcLabel); ?>
                                </label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>

                        <div class="commerce-catalog-save-bar">
                            <button class="btn btn-primary" type="submit">
                                <i class="fas fa-save" aria-hidden="true"></i>
                                <?php echo $catalogEditId > 0 ? 'Save product' : 'Create product'; ?>
                            </button>
                            <a class="btn btn-default" href="<?php echo admincfg_escape($featureUrl('products')); ?>">Cancel</a>
                            <p class="commerce-catalog-hint">A product has no price. A channel sets the price when it lists the product.</p>
                        </div>
                    </div>

                    <aside class="commerce-catalog-preview" id="commerce-catalog-product-preview" aria-live="polite">
                        <h4><i class="fas fa-eye" aria-hidden="true"></i> Live preview</h4>
                        <p class="commerce-catalog-hint">
                            What this draft would look like to a buyer. The preview reads the draft with the
                            rules the save uses and never writes, allocates a serial or delivers anything.
                        </p>
                        <div class="commerce-catalog-preview-image">
                            <img id="commerce-catalog-preview-image" alt="" src="">
                        </div>
                        <div id="commerce-catalog-preview-tooltip" class="commerce-catalog-preview-tooltip">
                            <p class="commerce-catalog-hint">Start filling the form to see the item.</p>
                        </div>
                        <div class="commerce-catalog-preview-facts">
                            <div><span>Name</span><strong id="commerce-catalog-preview-name">-</strong></div>
                            <div><span>Item</span><strong id="commerce-catalog-preview-item">-</strong></div>
                            <div><span>Options</span><strong id="commerce-catalog-preview-options">-</strong></div>
                            <div><span>Size</span><strong id="commerce-catalog-preview-size">-</strong></div>
                        </div>
                        <div id="commerce-catalog-preview-state" class="commerce-catalog-preview-state">
                            <span class="commerce-catalog-badge">Waiting</span>
                        </div>
                        <ul id="commerce-catalog-preview-errors" class="commerce-catalog-errors" hidden></ul>
                    </aside>
                </div>
            </form>
        </section>
    </div>
    <?php
    return;
}

// --------------------------------------------------------------- packages --

if ($featureTab === 'packages') {
    $catalogPackages = (array)($featureView['packages'] ?? []);
    $catalogPagination = (array)($featureView['pagination'] ?? []);
    $catalogFilters = (array)($featureView['filters'] ?? []);
    $catalogDraft = (array)($featureView['draft'] ?? []);
    $catalogStored = (array)($featureView['edit'] ?? []);
    $catalogEdit = $catalogDraft !== [] ? $catalogDraft : $catalogStored;
    $catalogEditId = (int)($catalogEdit['id'] ?? 0);
    $catalogProducts = (array)($featureView['products'] ?? []);
    $catalogMembers = (array)($catalogEdit['items'] ?? []);
    $catalogMemberLimits = (array)($featureView['member_limits'] ?? []);
    // The rows this editor renders. The count is computed before the form is
    // written, because the form has to say how many rows it carries before
    // it carries them: PHP stops reading a request body at its input limit,
    // and a form that lost its tail on the way in has to be refused rather
    // than saved with fewer members than the operator wrote.
    $catalogMemberRows = [];
    foreach ($catalogMembers as $catalogSavedIndex => $catalogSavedMember) {
        $catalogMemberRows[] = [
            'key' => (string)(int)$catalogSavedIndex,
            'member' => (array)$catalogSavedMember,
            'new' => false,
            'label' => 'Member ' . ((int)$catalogSavedIndex + 1),
        ];
    }
    for ($catalogNewIndex = 0; $catalogNewIndex < 3; $catalogNewIndex++) {
        $catalogMemberRows[] = [
            'key' => '__new' . $catalogNewIndex . '__',
            'member' => [],
            'new' => true,
            'label' => 'New member',
        ];
    }
    $catalogMemberCeiling = max(0, (int)($catalogMemberLimits['ceiling'] ?? 0));
    $catalogMaxInputVars = (int)($catalogMemberLimits['max_input_vars'] ?? 0);
    ?>
    <div class="commerce-catalog" id="commerce-catalog-packages">

        <div class="commerce-catalog-toolbar">
            <form class="commerce-catalog-filters" method="get" action="<?php echo admincfg_escape($catalogBase); ?>">
                <input type="hidden" name="module" value="modules_manager">
                <input type="hidden" name="config" value="commerce_core">
                <input type="hidden" name="tab" value="products">
                <input type="hidden" name="products_tab" value="packages">
                <label class="sr-only" for="catalog-package-search">Search packages</label>
                <input class="form-control" type="search" id="catalog-package-search" name="q"
                    value="<?php echo admincfg_escape((string)($catalogFilters['q'] ?? '')); ?>"
                    placeholder="Search name or code...">
                <label class="sr-only" for="catalog-package-status">Status</label>
                <select class="form-select" id="catalog-package-status" name="status">
                    <option value="">All statuses</option>
                    <option value="enabled"<?php echo (string)($catalogFilters['status'] ?? '') === 'enabled' ? ' selected' : ''; ?>>Enabled</option>
                    <option value="disabled"<?php echo (string)($catalogFilters['status'] ?? '') === 'disabled' ? ' selected' : ''; ?>>Disabled</option>
                </select>
                <button class="btn btn-default" type="submit"><i class="fas fa-filter" aria-hidden="true"></i> Filter</button>
                <a class="btn btn-default" href="<?php echo admincfg_escape($featureUrl('packages')); ?>">Clear</a>
            </form>
            <a class="btn btn-primary" href="<?php echo admincfg_escape($featureUrl('packages')); ?>">
                <i class="fas fa-plus-circle" aria-hidden="true"></i> New package
            </a>
        </div>

        <?php if (!$catalogPackages): ?>
            <div class="commerce-catalog-empty">
                <i class="fas fa-boxes-packing" aria-hidden="true"></i>
                <p>
                    <?php if ((int)($catalogPagination['total'] ?? 0) > 0): ?>
                        No package matches this filter.
                        <a href="<?php echo admincfg_escape($featureUrl('packages')); ?>">Clear the filter</a> to see every package.
                    <?php else: ?>
                        No package has been created yet. Create the first one below.
                    <?php endif; ?>
                </p>
            </div>
        <?php else: ?>
            <div class="commerce-catalog-table-scroll">
                <table class="table table-hover commerce-catalog-table">
                    <thead>
                        <tr>
                            <th scope="col">Package</th>
                            <th scope="col">Members</th>
                            <th scope="col">Delivers</th>
                            <th scope="col">Contents</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="commerce-catalog-actions">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($catalogPackages as $catalogPackage): ?>
                            <tr<?php echo empty($catalogPackage['is_enabled']) ? ' class="is-disabled"' : ''; ?>>
                                <td>
                                    <div class="commerce-catalog-identity">
                                        <?php echo $catalogThumb('', (string)($catalogPackage['name'] ?? '')); ?>
                                        <div>
                                            <strong><?php echo admincfg_escape((string)($catalogPackage['name'] ?? '')); ?></strong>
                                            <code class="commerce-catalog-sku"><?php echo admincfg_escape((string)($catalogPackage['code'] ?? '')); ?></code>
                                        </div>
                                    </div>
                                </td>
                                <td><?php echo (int)($catalogPackage['item_count'] ?? 0); ?> member<?php echo (int)($catalogPackage['item_count'] ?? 0) === 1 ? '' : 's'; ?></td>
                                <td><?php echo (int)($catalogPackage['total_quantity'] ?? 0); ?> item<?php echo (int)($catalogPackage['total_quantity'] ?? 0) === 1 ? '' : 's'; ?></td>
                                <td class="commerce-catalog-muted">
                                    <?php
                                    $catalogPreview = [];
                                    foreach ((array)($catalogPackage['items'] ?? []) as $catalogMember) {
                                        if (!is_array($catalogMember)) continue;
                                        $catalogPreview[] = ($catalogMember['product_id'] ?? null)
                                            ? ('product ' . (int)$catalogMember['product_id'])
                                            : ('(' . (int)($catalogMember['group'] ?? 0) . ',' . (int)($catalogMember['index'] ?? 0) . ')+' . (int)($catalogMember['level'] ?? 0));
                                        $catalogPreview[] = 'x' . (int)($catalogMember['quantity'] ?? 1);
                                    }
                                    echo admincfg_escape($catalogPreview === [] ? 'Empty' : implode(' ', $catalogPreview));
                                    ?>
                                </td>
                                <td><?php echo $catalogStatus(!empty($catalogPackage['is_enabled'])); ?></td>
                                <td class="commerce-catalog-actions">
                                    <a class="btn btn-xs btn-primary" href="<?php echo admincfg_escape($featureUrl('packages') . '&edit=' . (int)($catalogPackage['id'] ?? 0)); ?>">
                                        <i class="fas fa-edit" aria-hidden="true"></i> Edit
                                    </a>
                                    <a class="btn btn-xs btn-default" href="<?php echo admincfg_escape($featureUrl('packages') . '&edit=' . (int)($catalogPackage['id'] ?? 0)) . '#commerce-catalog-package-preview'; ?>">
                                        <i class="fas fa-eye" aria-hidden="true"></i> Preview
                                    </a>
                                    <form method="post" action="<?php echo admincfg_escape($featureUrl('packages')); ?>" class="commerce-catalog-inline-form">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="commerce_complete" value="1">
                                        <input type="hidden" name="<?php echo admincfg_escape($catalogActionKey); ?>" value="package_status">
                                        <input type="hidden" name="package_id" value="<?php echo (int)($catalogPackage['id'] ?? 0); ?>">
                                        <input type="hidden" name="enabled" value="<?php echo empty($catalogPackage['is_enabled']) ? '1' : '0'; ?>">
                                        <button class="btn btn-xs btn-default" type="submit">
                                            <?php echo empty($catalogPackage['is_enabled']) ? 'Enable' : 'Disable'; ?>
                                        </button>
                                    </form>
                                    <form method="post" action="<?php echo admincfg_escape($featureUrl('packages')); ?>" class="commerce-catalog-inline-form">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="commerce_complete" value="1">
                                        <input type="hidden" name="<?php echo admincfg_escape($catalogActionKey); ?>" value="delete_package">
                                        <input type="hidden" name="package_id" value="<?php echo (int)($catalogPackage['id'] ?? 0); ?>">
                                        <label title="Permanent deletion removes package members but keeps underlying products. Packages with channel listings cannot be deleted."><input type="checkbox" name="confirm_delete" value="1" required> Confirm permanent deletion</label>
                                        <button class="btn btn-xs btn-danger" type="submit"><i class="fas fa-trash" aria-hidden="true"></i> Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php
            $catalogPager(
                $catalogPagination,
                $featureUrl('packages'),
                [
                    'q' => (string)($catalogFilters['q'] ?? ''),
                    'status' => (string)($catalogFilters['status'] ?? ''),
                ]
            );
            ?>
        <?php endif; ?>

        <section class="commerce-catalog-editor" id="commerce-catalog-package-editor">
            <header class="commerce-catalog-editor-head">
                <div>
                    <h3>
                        <i class="fas <?php echo $catalogEditId > 0 ? 'fa-edit' : 'fa-plus-circle'; ?>" aria-hidden="true"></i>
                        <?php echo $catalogEditId > 0 ? ('Edit package #' . $catalogEditId) : 'New package'; ?>
                    </h3>
                    <p class="commerce-catalog-intro">
                        A package combines product references and items of its own. A member that points at
                        a product follows that product wherever it changes; a member with its own item does not.
                    </p>
                </div>
                <?php if ($catalogEditId > 0): ?>
                    <a class="btn btn-default" href="<?php echo admincfg_escape($featureUrl('packages')); ?>">
                        <i class="fas fa-times" aria-hidden="true"></i> Cancel
                    </a>
                <?php endif; ?>
            </header>

            <form method="post" action="<?php echo admincfg_escape($featureUrl('packages')); ?>"
                class="commerce-catalog-form" id="commerce-catalog-package-form"
                data-catalog-preview="<?php echo admincfg_escape($catalogPreviewUrl); ?>"
                data-catalog-preview-kind="package">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="commerce_complete" value="1">
                <input type="hidden" name="<?php echo admincfg_escape($catalogActionKey); ?>" value="save_package">
                <input type="hidden" name="id" value="<?php echo $catalogEditId > 0 ? $catalogEditId : ''; ?>">
                <?php // The member rows this form carries. The count travels before the rows, so a request that PHP cuts short still says what it was carrying. ?>
                <input type="hidden" name="member_count" value="<?php echo count($catalogMemberRows); ?>"
                    data-catalog-member-rows>

                <div class="commerce-catalog-columns">
                    <div class="commerce-catalog-config">
                        <fieldset class="commerce-catalog-group">
                            <legend><i class="fas fa-id-card" aria-hidden="true"></i> Identity</legend>
                            <div class="commerce-catalog-grid">
                                <?php
                                $catalogField('code', 'Code', $catalogDraftValue($catalogEdit, 'code'), 'text',
                                    'A short, unique code for this package.', 'cf_package_code', ['maxlength' => 64]);
                                $catalogField('name', 'Name', $catalogDraftValue($catalogEdit, 'name'), 'text',
                                    'The name a channel shows for this package.', 'cf_package_name', ['maxlength' => 120]);
                                $catalogField('description', 'Description', $catalogDraftValue($catalogEdit, 'description'), 'text',
                                    'Optional. Up to 500 characters.', 'cf_package_description', ['maxlength' => 500]);
                                $catalogSwitch('is_enabled', 'Availability', $catalogDraftValue($catalogEdit, 'is_enabled', '1') === '1',
                                    'A disabled package stays in the catalogue but no channel may sell it.');
                                ?>
                            </div>
                        </fieldset>

                        <fieldset class="commerce-catalog-group">
                            <legend><i class="fas fa-list-ol" aria-hidden="true"></i> Members</legend>
                            <p class="commerce-catalog-intro">
                                A package holds up to
                                <?php echo (int)(\WebEngine\Backend\Commerce\Domain\Catalog\PackageMemberPayload::MEMBER_LIMIT); ?>
                                members. Three members with quantities 2, 3 and 1 are three members and six delivered items.
                            </p>
                            <?php if ($catalogMemberCeiling > 0 && $catalogMemberCeiling < (int)($catalogMemberLimits['package_limit'] ?? 100)): ?>
                                <p class="commerce-catalog-hint">
                                    This server reads <?php echo (int)$catalogMaxInputVars; ?> input variables per request and a
                                    member row uses about <?php echo (int)($catalogMemberLimits['fields_per_member'] ?? 18); ?> of them, so one
                                    save carries roughly <?php echo (int)$catalogMemberCeiling; ?> members. A larger package needs a
                                    higher max_input_vars in the PHP settings.
                                </p>
                            <?php endif; ?>
                            <div class="commerce-catalog-member-toolbar">
                                <button class="btn btn-default btn-sm" type="button" data-catalog-add="product">
                                    <i class="fas fa-box" aria-hidden="true"></i> Add product
                                </button>
                                <button class="btn btn-default btn-sm" type="button" data-catalog-add="custom">
                                    <i class="fas fa-cube" aria-hidden="true"></i> Add custom item
                                </button>
                                <span class="commerce-catalog-counter" data-catalog-member-count>0 members, 0 items</span>
                            </div>
                            <div class="commerce-catalog-members" data-catalog-members
                                data-catalog-ancient-choices="<?php echo admincfg_escape((string)json_encode(\WebEngine\Backend\Commerce\Domain\Items\AncientType::choices())); ?>">
                                <?php foreach ($catalogMemberRows as $catalogRowIndex => $catalogRow): ?>
                                    <?php
                                    $catalogKey = (string)$catalogRow['key'];
                                    $catalogIndex = (int)$catalogRowIndex;
                                    $catalogMember = (array)$catalogRow['member'];
                                    $catalogIsNew = (bool)$catalogRow['new'];
                                    $catalogLabel = (string)$catalogRow['label'];
                                    $catalogMemberId = (int)($catalogMember['product_id'] ?? 0);
                                    $catalogSource = $catalogMemberId > 0 ? 'product' : 'custom';
                                    ?>
                                    <fieldset class="commerce-catalog-member" data-catalog-member>
                                        <legend><?php echo admincfg_escape($catalogLabel); ?></legend>
                                        <input type="hidden" name="members[<?php echo $catalogKey; ?>][skip]" value="0">
                                        <?php if ($catalogIsNew): ?>
                                            <label class="commerce-catalog-check">
                                                <input type="hidden" name="members[<?php echo $catalogKey; ?>][include]" value="0">
                                                <input type="checkbox" name="members[<?php echo $catalogKey; ?>][include]" value="1">
                                                Add this member to the package
                                            </label>
                                        <?php else: ?>
                                            <input type="hidden" name="members[<?php echo $catalogKey; ?>][include]" value="1">
                                        <?php endif; ?>
                                        <div class="commerce-catalog-member-head">
                                            <?php
                                            $catalogSelect(
                                                'members[' . $catalogKey . '][source]',
                                                'Source',
                                                ['product' => 'Product reference', 'custom' => 'Custom item'],
                                                $catalogSource,
                                                '',
                                                'cf_member_source_' . $catalogKey,
                                                ['data-catalog-member-source' => '1']
                                            );
                                            ?>
                                            <?php
                                            $catalogSelect(
                                                'members[' . $catalogKey . '][product_id]',
                                                'Product',
                                                ['0' => 'Choose a product...'] + array_column(
                                                    array_map(static function (array $product): array {
                                                        return ['id' => (int)$product['id'], 'label' => (string)$product['sku'] . ' - ' . (string)$product['title']];
                                                    }, $catalogProducts),
                                                    'label',
                                                    'id'
                                                ),
                                                (string)$catalogMemberId,
                                                'A reference follows the product wherever it changes. The item fields below are ignored while it is selected.',
                                                'cf_member_product_' . $catalogKey,
                                                ['data-catalog-member-product' => '1']
                                            );
                                            ?>
                                            <?php
                                            $catalogField(
                                                'members[' . $catalogKey . '][quantity]',
                                                'Quantity',
                                                $catalogDraftValue($catalogMember, 'quantity', '1'),
                                                'number',
                                                '',
                                                'cf_member_quantity_' . $catalogKey,
                                                ['min' => 1, 'max' => 1000, 'data-catalog-member-quantity' => '1']
                                            );
                                            ?>
                                            <div class="commerce-catalog-member-actions">
                                                <?php if (!$catalogIsNew): ?>
                                                    <button class="btn btn-xs btn-default" type="submit" name="member_action" value="up:<?php echo (int)$catalogIndex; ?>" title="Move this member up">
                                                        <i class="fas fa-arrow-up" aria-hidden="true"></i><span class="sr-only">Move <?php echo admincfg_escape($catalogLabel); ?> up</span>
                                                    </button>
                                                    <button class="btn btn-xs btn-default" type="submit" name="member_action" value="down:<?php echo (int)$catalogIndex; ?>" title="Move this member down">
                                                        <i class="fas fa-arrow-down" aria-hidden="true"></i><span class="sr-only">Move <?php echo admincfg_escape($catalogLabel); ?> down</span>
                                                    </button>
                                                    <button class="btn btn-xs btn-danger" type="submit" name="member_action" value="remove:<?php echo (int)$catalogIndex; ?>" title="Remove this member">
                                                        <i class="fas fa-trash" aria-hidden="true"></i><span class="sr-only">Remove <?php echo admincfg_escape($catalogLabel); ?></span>
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="commerce-catalog-grid commerce-catalog-member-item" data-catalog-member-item>
                                            <?php
                                            $catalogField('members[' . $catalogKey . '][group]', 'Group', $catalogDraftValue($catalogMember, 'group', '0'), 'number', '', 'cf_member_group_' . $catalogKey, ['min' => 0, 'max' => 31]);
                                            $catalogField('members[' . $catalogKey . '][index]', 'Index', $catalogDraftValue($catalogMember, 'index', '0'), 'number', '', 'cf_member_index_' . $catalogKey, ['min' => 0, 'max' => $catalogMaxIndex]);
                                            $catalogField('members[' . $catalogKey . '][level]', 'Level', $catalogDraftValue($catalogMember, 'level', '0'), 'number', '', 'cf_member_level_' . $catalogKey, ['min' => 0, 'max' => $catalogMaxLevel]);
                                            $catalogField('members[' . $catalogKey . '][additional]', 'Additional', $catalogDraftValue($catalogMember, 'additional', '0'), 'number', '', 'cf_member_additional_' . $catalogKey, ['min' => 0, 'max' => 7]);
                                            $catalogField('members[' . $catalogKey . '][excellent]', 'Excellent', $catalogDraftValue($catalogMember, 'excellent', '0'), 'number', '', 'cf_member_excellent_' . $catalogKey, ['min' => 0, 'max' => 63]);
                                            $catalogField('members[' . $catalogKey . '][harmony]', 'Harmony', $catalogDraftValue($catalogMember, 'harmony', '0'), 'number', '', 'cf_member_harmony_' . $catalogKey, ['min' => 0, 'max' => 255]);
                                            $catalogField('members[' . $catalogKey . '][sockets]', 'Sockets', $catalogDraftValue($catalogMember, 'sockets'), 'text', '', 'cf_member_sockets_' . $catalogKey, ['maxlength' => 100]);
                                            $catalogField('members[' . $catalogKey . '][durability]', 'Durability', $catalogDraftValue($catalogMember, 'durability'), 'number', '', 'cf_member_durability_' . $catalogKey, ['min' => 0, 'max' => 255]);
                                            $catalogSwitch('members[' . $catalogKey . '][skill]', 'Skill', $catalogDraftValue($catalogMember, 'skill') === '1', '', 'cf_member_skill_' . $catalogKey);
                                            $catalogSwitch('members[' . $catalogKey . '][luck]', 'Luck', $catalogDraftValue($catalogMember, 'luck') === '1', '', 'cf_member_luck_' . $catalogKey);
                                            $catalogSelect('members[' . $catalogKey . '][ancient]', 'Ancient type',
                                                \WebEngine\Backend\Commerce\Domain\Items\AncientType::choicesFor($catalogDraftValue($catalogMember, 'ancient', '0')),
                                                (string)$catalogDraftValue($catalogMember, 'ancient', '0'),
                                                '', 'cf_member_ancient_' . $catalogKey);
                                            $catalogSwitch('members[' . $catalogKey . '][option380]', '380 option', $catalogDraftValue($catalogMember, 'option380') === '1', '', 'cf_member_option380_' . $catalogKey);
                                            ?>
                                        </div>
                                    </fieldset>
                                <?php endforeach; ?>
                            </div>
                            <p class="commerce-catalog-hint">
                                Without JavaScript the editor still saves. Use the member controls to reorder or
                                remove a member, and the add buttons above to extend the list.
                            </p>
                        </fieldset>

                        <div class="commerce-catalog-save-bar">
                            <button class="btn btn-primary" type="submit">
                                <i class="fas fa-save" aria-hidden="true"></i>
                                <?php echo $catalogEditId > 0 ? 'Save package' : 'Create package'; ?>
                            </button>
                            <a class="btn btn-default" href="<?php echo admincfg_escape($featureUrl('packages')); ?>">Cancel</a>
                        </div>
                    </div>

                    <aside class="commerce-catalog-preview" id="commerce-catalog-package-preview" aria-live="polite">
                        <h4><i class="fas fa-eye" aria-hidden="true"></i> Package preview</h4>
                        <p class="commerce-catalog-hint">
                            The members this draft would deliver, and how many items they add up to. The
                            arrangement is not a warehouse fit guarantee.
                        </p>
                        <div id="commerce-catalog-package-summary" class="commerce-catalog-package-summary">
                            <span class="commerce-catalog-badge">Waiting</span>
                        </div>
                        <div id="commerce-catalog-package-members" class="commerce-catalog-package-members"></div>
                        <ul id="commerce-catalog-package-errors" class="commerce-catalog-errors" hidden></ul>
                    </aside>
                </div>
            </form>
        </section>
    </div>
    <?php
    return;
}

// ---------------------------------------------------------------- listings --

$catalogChannel = (string)($featureView['channel'] ?? 'webshop');
$catalogListings = (array)($featureView['listings'] ?? []);
$catalogCandidates = (array)($featureView['candidates'] ?? []);
$catalogCurrencies = (array)($featureView['currencies'] ?? []);
$catalogListingEdit = (array)($featureView['edit'] ?? []);
$catalogListingTarget = $catalogListingEdit === []
    ? ''
    : ((string)($catalogListingEdit['target_kind'] ?? 'product') . ':' . (int)($catalogListingEdit['target_id'] ?? 0));
?>
<div class="commerce-catalog" id="commerce-catalog-listings">
    <nav class="commerce-tabs nav nav-pills flex-wrap mb-3" aria-label="Channels">
        <?php foreach ((array)($featureView['channels'] ?? []) as $catalogChannelName): ?>
            <a class="nav-link<?php echo $catalogChannelName === $catalogChannel ? ' active' : ''; ?>" href="
                <?php echo admincfg_escape($featureUrl('listings') . '&channel=' . rawurlencode((string)$catalogChannelName)); ?>">
                <?php echo admincfg_escape((string)$catalogChannelName); ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="commerce-catalog-table-scroll">
        <table class="table table-hover commerce-catalog-table">
            <thead>
                <tr>
                    <th scope="col">Listing</th>
                    <th scope="col">Kind</th>
                    <th scope="col">Currency</th>
                    <th scope="col">Price</th>
                    <th scope="col">Sold</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="commerce-catalog-actions">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$catalogListings): ?>
                    <tr><td colspan="7" class="commerce-catalog-muted">This channel has not listed anything yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($catalogListings as $catalogListing): ?>
                    <tr>
                        <td>
                            <strong><?php echo admincfg_escape((string)($catalogListing['title'] ?? '')); ?></strong>
                            <?php if (!empty($catalogListing['target_sku'])): ?>
                                <code class="commerce-catalog-sku"><?php echo admincfg_escape((string)$catalogListing['target_sku']); ?></code>
                            <?php endif; ?>
                        </td>
                        <td><?php echo admincfg_escape((string)($catalogListing['target_kind'] ?? '')); ?></td>
                        <td><?php echo admincfg_escape((string)($catalogListing['currency_code'] ?? '')); ?></td>
                        <td><?php echo number_format((int)($catalogListing['price'] ?? 0)); ?></td>
                        <td><?php echo (int)($catalogListing['sold_count'] ?? 0); ?></td>
                        <td>
                            <?php echo $catalogStatus(!empty($catalogListing['is_enabled'])); ?>
                            <?php if (empty($catalogListing['sellable'])): ?>
                                <?php echo $catalogBadge('Not sellable', 'warn'); ?>
                            <?php endif; ?>
                        </td>
                        <td class="commerce-catalog-actions">
                            <a class="btn btn-xs btn-primary" href="
                                <?php echo admincfg_escape($featureUrl('listings') . '&channel=' . rawurlencode($catalogChannel) . '&listing=' . (int)($catalogListing['id'] ?? 0)); ?>">
                                <i class="fas fa-edit" aria-hidden="true"></i> Edit
                            </a>
                            <form method="post" action="<?php echo admincfg_escape($featureUrl('listings')); ?>" class="commerce-catalog-inline-form">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="commerce_complete" value="1">
                                <input type="hidden" name="<?php echo admincfg_escape($catalogActionKey); ?>" value="listing_status">
                                <input type="hidden" name="listing_id" value="<?php echo (int)($catalogListing['id'] ?? 0); ?>">
                                <input type="hidden" name="enabled" value="<?php echo empty($catalogListing['is_enabled']) ? '1' : '0'; ?>">
                                <button class="btn btn-xs btn-default" type="submit">
                                    <?php echo empty($catalogListing['is_enabled']) ? 'Enable' : 'Disable'; ?>
                                </button>
                            </form>
                            <?php if ($catalogChannel === 'webshop'): ?>
                                <form method="post" action="<?php echo admincfg_escape($featureUrl('listings') . '&channel=webshop'); ?>" class="commerce-catalog-inline-form">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="commerce_complete" value="1">
                                    <input type="hidden" name="<?php echo admincfg_escape($catalogActionKey); ?>" value="delete_webshop_listing">
                                    <input type="hidden" name="listing_id" value="<?php echo (int)($catalogListing['id'] ?? 0); ?>">
                                    <button class="btn btn-xs btn-danger" type="submit" title="Remove this Webshop listing. The catalog definition and purchase history are kept."><i class="fas fa-trash" aria-hidden="true"></i> Remove</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <p class="commerce-catalog-hint">
        A listing is a price. The item definition stays in the global catalogue, so the same product can be
        sold at a different price in every channel. A listing whose definition is disabled is not sellable.
    </p>

    <section class="commerce-catalog-editor">
        <header class="commerce-catalog-editor-head">
            <div>
                <h3><i class="fas fa-plus-circle" aria-hidden="true"></i> <?php echo $catalogListingEdit === [] ? 'List something' : 'Update the listing'; ?></h3>
                <p class="commerce-catalog-intro">
                    Only the price is set here. The item or package itself lives in the global catalogue.
                </p>
            </div>
        </header>
        <form method="post" action="<?php echo admincfg_escape($featureUrl('listings')); ?>" class="commerce-catalog-form">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="commerce_complete" value="1">
            <input type="hidden" name="<?php echo admincfg_escape($catalogActionKey); ?>" value="save_listing">
            <input type="hidden" name="channel" value="<?php echo admincfg_escape($catalogChannel); ?>">
            <div class="commerce-catalog-grid">
                <?php
                $catalogListingChoices = ['' => 'Choose what to list...'];
                foreach ($catalogCandidates as $catalogCandidate) {
                    $catalogListingChoices[(string)$catalogCandidate['kind'] . ':' . (int)$catalogCandidate['id']] = (string)$catalogCandidate['label'];
                }
                $catalogSelect('target_id', 'Item or package', $catalogListingChoices, $catalogListingTarget);
                $catalogSelect('currency_code', 'Currency', array_combine(
                    array_map('strval', $catalogCurrencies),
                    array_map('strval', $catalogCurrencies)
                ), (string)($catalogListingEdit['currency_code'] ?? ''));
                $catalogField('price', 'Price', (string)($catalogListingEdit['price'] ?? '0'), 'number', '', 'cf_listing_price', ['min' => 0, 'max' => 2000000000]);
                $catalogField('stock_limit', 'Stock limit', (string)($catalogListingEdit['stock_limit'] ?? ''), 'number', 'Leave empty for unlimited stock.', 'cf_listing_stock', ['min' => 1]);
                $catalogField('label', 'Label', (string)($catalogListingEdit['label'] ?? ''), 'text', 'An optional name for this listing.', 'cf_listing_label', ['maxlength' => 120]);
                $catalogField('description', 'Description', (string)($catalogListingEdit['description'] ?? ''), 'text', 'An optional description for this listing.', 'cf_listing_description', ['maxlength' => 500]);
                $catalogField('min_tier', 'Minimum tier', (string)($catalogListingEdit['min_tier'] ?? '0'), 'number', '', 'cf_listing_tier', ['min' => 0, 'max' => 255]);
                $catalogField('sort_order', 'Sort order', (string)($catalogListingEdit['sort_order'] ?? '0'), 'number', 'Lower values are listed first.', 'cf_listing_sort', ['min' => 0]);
                $catalogField('category_id', 'Webshop category ID', (string)($catalogListingEdit['category_id'] ?? ''), 'number', 'Optional; category IDs are shown in Webshop categories.', 'cf_listing_category', ['min' => 1]);
                $catalogField('pricing_rules', 'Webshop pricing modifiers (JSON)', (string)($catalogListingEdit['pricing_rules'] ?? '{}'), 'text', 'Option surcharges override the Webshop defaults. Example: {"level_weight":15}.', 'cf_listing_pricing');
                $catalogSwitch('is_featured', 'Featured in Webshop', !empty($catalogListingEdit['is_featured']));
                $catalogSwitch('is_enabled', 'Availability', (string)($catalogListingEdit['is_enabled'] ?? '1') === '1',
                    'A disabled listing is not sold. The catalogue definition keeps its own status.');
                ?>
            </div>
            <div class="commerce-catalog-save-bar">
                <button class="btn btn-primary" type="submit">
                    <i class="fas fa-save" aria-hidden="true"></i>
                    <?php echo $catalogListingEdit === [] ? 'Save listing' : 'Update listing'; ?>
                </button>
                <a class="btn btn-default" href="<?php echo admincfg_escape($featureUrl('listings') . '&channel=' . rawurlencode($catalogChannel)); ?>">Cancel</a>
            </div>
        </form>
    </section>
</div>
